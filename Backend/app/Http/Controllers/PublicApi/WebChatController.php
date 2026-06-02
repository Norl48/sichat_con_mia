<?php
declare(strict_types=1);

namespace App\Http\Controllers\PublicApi;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicApi\WebChatHistoryResource;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WebChatVisitor;
use App\Models\WebChatWidgetConfig;
use App\Services\Flow\FlowDispatcher;
use App\Services\Flow\FlowInputInterpreter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Pusher\Pusher;

class WebChatController extends Controller
{
    public function config(Request $request, string $slug): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_config');

        $config = WebChatWidgetConfig::where('company_slug', $slug)
            ->where('is_active', true)
            ->first();

        if ($config === null) {
            return response()->json(['error' => 'config_not_found'], 404);
        }

        return response()->json([
            'data' => [
                'company_slug' => $config->company_slug,
                'display_name' => $config->display_name,
                'primary_color' => $config->primary_color,
                'text_color_on_primary' => $config->text_color_on_primary,
                'position' => $config->position,
                'bubble_icon' => $config->bubble_icon,
                'avatar_url' => $config->avatar_url,
                'welcome_title' => $config->welcome_title,
                'welcome_subtitle' => $config->welcome_subtitle,
                'input_placeholder' => $config->input_placeholder,
                'offline_message' => $config->offline_message,
                'open_on_load' => $config->open_on_load,
                'show_bot_typing_indicator' => $config->show_bot_typing_indicator,
                'enable_sound' => $config->enable_sound,
                'is_active' => $config->is_active,
            ],
        ]);
    }

    public function init(Request $request): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_init');

        if (!config('webchat.enabled', true)) {
            return response()->json(['error' => 'webchat_disabled'], 403);
        }

        $validated = $request->validate([
            'visitor_uuid' => 'nullable|string',
            'origin' => 'nullable|string|max:255',
            'referer' => 'nullable|string|max:500',
            'language' => 'nullable|string|max:10',
            'metadata' => 'nullable|array',
        ]);

        $existingUuid = $validated['visitor_uuid'] ?? null;
        if ($existingUuid !== null && !WebChatVisitor::isValidUuid($existingUuid)) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = DB::transaction(function () use ($existingUuid, $validated, $request) {
            if ($existingUuid !== null) {
                $existing = WebChatVisitor::where('visitor_uuid', $existingUuid)->first();
                if ($existing !== null) {
                    $existing->touchSeen($validated['referer'] ?? null, $validated['origin'] ?? null);
                    return $existing;
                }
            }

            $uuid = $existingUuid ?: (string) Str::uuid();

            // El Contact NO se crea aquí: se crea perezosamente en el primer
            // mensaje real del visitante (resolveContactForVisitor en message()).
            // Así una simple apertura del widget no genera un contacto vacío.
            return WebChatVisitor::create([
                'visitor_uuid' => $uuid,
                'contact_id' => null,
                'origin' => $validated['origin'] ?? null,
                'referer_url' => $validated['referer'] ?? null,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'language' => $validated['language'] ?? null,
                'metadata' => $validated['metadata'] ?? null,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
        });

        return response()->json([
            'visitor_uuid' => $visitor->visitor_uuid,
            'contact_id' => $visitor->contact_id,
            'pusher' => [
                'key' => config('webchat.pusher.key'),
                'cluster' => config('webchat.pusher.cluster'),
                'channel' => 'private-webchat-' . $visitor->visitor_uuid,
                'auth_endpoint' => url('/api/webchat/pusher/auth'),
            ],
        ]);
    }

    public function message(Request $request): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_message');

        $validated = $request->validate([
            'visitor_uuid' => 'required|string',
            'type' => 'required|in:text,interactive,location,image,video,audio,document',
            'text' => 'nullable|string|max:4000',
            'interactive' => 'nullable|array',
            'location' => 'nullable|array',
            'media_url' => 'nullable|string|max:1000',
        ]);

        if (!WebChatVisitor::isValidUuid($validated['visitor_uuid'])) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = WebChatVisitor::where('visitor_uuid', $validated['visitor_uuid'])
            ->with('contact')
            ->first();
        if ($visitor === null) {
            return response()->json(['error' => 'visitor_not_found'], 404);
        }

        // Primer mensaje real del visitante: recién acá se materializa el Contact.
        $contact = $this->resolveContactForVisitor($visitor);

        $rawMessage = $this->buildWebchatRawMessage($validated, $visitor);
        $inMessage = Message::create($this->incomingMessageAttributes($validated, $visitor, $rawMessage['id']));

        $this->touchContactAfterIncomingMessage($contact, $inMessage);
        $visitor->touchSeen();

        // Interceptar botones de carrito admin (cart_accept_ / cart_pay_ / cart_cancel_)
        // antes de pasarlo al FlowDispatcher, igual que en WhatsappWebhookController.
        $btnId = $validated['interactive']['button_reply']['id'] ?? null;
        if ($btnId !== null) {
            $cartPrefixes = ['cart_accept_' => 'accept', 'cart_pay_' => 'pay', 'cart_cancel_' => 'cancel'];
            foreach ($cartPrefixes as $prefix => $accion) {
                if (str_starts_with($btnId, $prefix)) {
                    $cartOrderId = (int) substr($btnId, strlen($prefix));
                    $cartOrder = \App\Models\CartOrder::find($cartOrderId);
                    if ($cartOrder && $cartOrder->contact_id === $contact->id) {
                        try {
                            app(\App\Services\Pedidos\CartOrderCoordinator::class)->procesarRespuesta($cartOrder, $accion);
                        } catch (\Throwable $e) {
                            Log::error('webchat.cart_button_error', ['error' => $e->getMessage(), 'cart_order_id' => $cartOrderId]);
                        }
                    }
                    event(new \App\Events\MessageSent($inMessage));
                    event(new \App\Events\Chatlistchange($contact->id));
                    return response()->json(['received' => true, 'handled_by_cart' => true]);
                }
            }
        }

        $interpreter = app(FlowInputInterpreter::class);
        $dispatcher = app(FlowDispatcher::class);
        $userInput = $interpreter->fromWebchat($rawMessage);
        $dispatch = $dispatcher->handleIncomingMessage($contact, $userInput, 'webchat');

        event(new \App\Events\MessageSent($inMessage));
        event(new \App\Events\Chatlistchange($contact->id));

        return response()->json([
            'received' => true,
            'handled_by_flow' => $dispatch->wasHandled(),
            'dispatch_status' => $dispatch->status,
            'execution_id' => $dispatch->executionId,
            'error' => $dispatch->errorMessage,
            'message_id' => $inMessage->channel_message_id,
        ]);
    }

    public function history(Request $request, string $visitorUuid): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_history');

        if (!WebChatVisitor::isValidUuid($visitorUuid)) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = WebChatVisitor::where('visitor_uuid', $visitorUuid)->first();
        if ($visitor === null) {
            return response()->json(['error' => 'visitor_not_found'], 404);
        }

        $limit = min((int) $request->input('limit', 50), 200);
        $messages = Message::where('webchat_visitor_id', $visitor->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'data' => WebChatHistoryResource::collection($messages),
            'visitor_uuid' => $visitor->visitor_uuid,
        ]);
    }

    public function pusherAuth(Request $request): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_pusher_auth');

        $validated = $request->validate([
            'socket_id' => 'required|string',
            'channel_name' => 'required|string',
            'visitor_uuid' => 'required|string',
        ]);

        if (!WebChatVisitor::isValidUuid($validated['visitor_uuid'])) {
            return response()->json(['error' => 'invalid_uuid'], 400);
        }

        $expectedChannel = 'private-webchat-' . $validated['visitor_uuid'];
        if ($validated['channel_name'] !== $expectedChannel) {
            return response()->json(['error' => 'channel_mismatch'], 403);
        }

        if (!WebChatVisitor::where('visitor_uuid', $validated['visitor_uuid'])->exists()) {
            return response()->json(['error' => 'visitor_not_found'], 404);
        }

        $pusher = new Pusher(
            config('broadcasting.connections.pusher.key'),
            config('broadcasting.connections.pusher.secret'),
            config('broadcasting.connections.pusher.app_id'),
            ['cluster' => config('broadcasting.connections.pusher.options.cluster')]
        );

        $auth = $pusher->authorizeChannel(
            $validated['channel_name'],
            $validated['socket_id']
        );

        return response()->json(json_decode($auth, true));
    }

    /**
     * Devuelve el Contact del visitante, creándolo la primera vez (lazy).
     * Atributos idénticos a los que init() creaba antes; ahora se difiere
     * hasta el primer mensaje real para no generar contactos vacíos.
     */
    private function resolveContactForVisitor(WebChatVisitor $visitor): Contact
    {
        if ($visitor->contact !== null) {
            return $visitor->contact;
        }

        $contact = DB::transaction(function () use ($visitor) {
            $contact = Contact::create([
                'phone' => 'wc_' . substr(str_replace('-', '', $visitor->visitor_uuid), 0, 16),
                'name' => config('webchat.default_name', 'Visitante web'),
                'has_chat' => true,
                'enable_auto_responses' => 0,
                'enable_ai_bot' => 0,
                'last_reply_at' => now(),
                'created_at' => now(),
            ]);
            $visitor->contact_id = $contact->id;
            $visitor->save();

            return $contact;
        });

        $visitor->setRelation('contact', $contact);

        return $contact;
    }

    private function buildWebchatRawMessage(array $validated, WebChatVisitor $visitor): array
    {
        $base = [
            'from' => $visitor->visitor_uuid,
            'id' => 'wc_in_' . Str::uuid(),
            'timestamp' => (string) time(),
            'type' => $validated['type'],
        ];

        return match ($validated['type']) {
            'text' => array_merge($base, ['text' => ['body' => $validated['text'] ?? '']]),
            'interactive' => array_merge($base, ['interactive' => $validated['interactive'] ?? []]),
            'location' => array_merge($base, ['location' => $validated['location'] ?? []]),
            'image', 'video', 'audio', 'document' => array_merge($base, [
                $validated['type'] => [
                    'id' => null,
                    'url' => $validated['media_url'] ?? null,
                    'mime_type' => null,
                ],
            ]),
            default => $base,
        };
    }

    private function incomingMessageAttributes(array $validated, WebChatVisitor $visitor, string $channelMessageId): array
    {
        $type = $validated['type'];

        return [
            'channel' => 'webchat',
            'channel_message_id' => $channelMessageId,
            'fb_message_id' => null,
            'contact_id' => $visitor->contact_id,
            'webchat_visitor_id' => $visitor->id,
            'is_message_by_contact' => 1,
            'status' => 1,
            'header_text' => '',
            'footer_text' => '',
            'header_image' => $type === 'image' ? (string) ($validated['media_url'] ?? '') : '',
            'header_video' => $type === 'video' ? (string) ($validated['media_url'] ?? '') : '',
            'header_location' => $type === 'location' ? ($validated['location'] ?? []) : '',
            'header_document' => $type === 'document' ? (string) ($validated['media_url'] ?? '') : '',
            'header_audio' => $type === 'audio' ? (string) ($validated['media_url'] ?? '') : '',
            'buttons' => '[]',
            'error' => '',
            'is_campign_messages' => 0,
            'components' => '',
            'message_type' => in_array($type, ['image', 'video', 'audio', 'document'], true) ? 2 : ($type === 'location' ? 3 : 1),
            'value' => $this->extractValueForStorage($validated),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function extractValueForStorage(array $validated): string
    {
        if ($validated['type'] === 'text') {
            return (string) ($validated['text'] ?? '');
        }
        if ($validated['type'] === 'interactive') {
            $interactive = $validated['interactive'] ?? [];
            return $interactive['button_reply']['title']
                ?? $interactive['list_reply']['title']
                ?? '[interactive]';
        }
        if ($validated['type'] === 'location') {
            return '[location]';
        }

        return '[' . $validated['type'] . ']';
    }

    private function touchContactAfterIncomingMessage(Contact $contact, Message $message): void
    {
        $contact->has_chat = true;
        $contact->last_reply_at = now();
        $contact->last_client_reply_at = now();
        $contact->is_last_message_by_contact = true;
        $contact->last_message = mb_substr((string) $message->value, 0, 40);
        $contact->save();
    }

    private function enforceRateLimit(Request $request, string $action): void
    {
        $key = $action . ':' . $request->ip();
        $perMinute = (int) config('webchat.rate_limit_per_minute', 60);

        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            abort(response()->json([
                'error' => 'rate_limited',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429));
        }

        RateLimiter::hit($key, 60);
    }
}
