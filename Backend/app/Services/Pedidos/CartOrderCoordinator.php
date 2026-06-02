<?php
declare(strict_types=1);

namespace App\Services\Pedidos;

use App\Events\WebChatMessageSent;
use App\Models\CartOrder;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WebChatVisitor;
use App\Services\Whatsapp\WhatsAppSender;
use Illuminate\Support\Facades\Log;

class CartOrderCoordinator
{
    public function __construct(
        private CartOrderToMicrosip $cartToMicrosip,
    ) {}

    /**
     * Manda el carrito al cliente como mensaje de botones interactivos.
     */
    public function enviar(CartOrder $cartOrder): void
    {
        $contact = Contact::find($cartOrder->contact_id);
        if (!$contact) {
            throw new \RuntimeException('Contacto no encontrado para el carrito ' . $cartOrder->id);
        }

        $body = $this->resumen($cartOrder);

        if ($cartOrder->con_pago) {
            $buttons = [
                ['id' => "cart_pay_{$cartOrder->id}", 'title' => 'Pagar'],
                ['id' => "cart_cancel_{$cartOrder->id}", 'title' => 'Cancelar'],
            ];
        } else {
            $buttons = [
                ['id' => "cart_accept_{$cartOrder->id}", 'title' => 'Aceptar'],
                ['id' => "cart_cancel_{$cartOrder->id}", 'title' => 'Cancelar'],
            ];
        }

        $isWebChat = str_starts_with((string) $contact->phone, 'wc_');

        if ($isWebChat) {
            // WebChat: guardar mensaje y empujar al widget con botones via Pusher.
            $savedMessage = Message::create([
                'fb_message_id' => null,
                'contact_id' => $contact->id,
                'sent_by_user_id' => $cartOrder->created_by_user_id,
                'value' => $body,
                'buttons' => json_encode($buttons),
                'components' => '[]',
                'is_message_by_contact' => 0,
                'status' => 1,
                'header_image' => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $visitor = WebChatVisitor::where('contact_id', $contact->id)->first();
            if ($visitor) {
                event(new WebChatMessageSent($visitor, [
                    'id'       => $savedMessage->id,
                    'from'     => 'agent',
                    'type'     => 'buttons',
                    'text'     => $body,
                    'buttons'  => $buttons,
                    'sent_at'  => now()->toIso8601String(),
                ]));
            }
            $cartOrder->update(['meta' => ['buttons_wamid' => null]]);
            return;
        }

        $resp = app(WhatsAppSender::class)->sendInteractiveButtons(
            $contact->phone,
            $body,
            $buttons,
            'Resumen de tu pedido',
        );

        $wamid = $resp['message_id'] ?? ($resp['raw']['messages'][0]['id'] ?? null);
        Message::create([
            'fb_message_id' => $wamid,
            'contact_id' => $contact->id,
            'sent_by_user_id' => $cartOrder->created_by_user_id,
            'value' => $body,
            'buttons' => json_encode($buttons),
            'components' => '[]',
            'is_message_by_contact' => 0,
            'status' => 1,
            'header_image' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $meta = $cartOrder->meta ?? [];
        $meta['buttons_wamid'] = $wamid;
        $cartOrder->update(['meta' => $meta]);
    }

    /**
     * Procesa el boton que apreto el cliente. $accion: 'accept' | 'pay' | 'cancel'.
     */
    public function procesarRespuesta(CartOrder $cartOrder, string $accion): void
    {
        // Idempotencia: si ya no esta pendiente, ignorar (boton apretado 2 veces).
        if ($cartOrder->status !== CartOrder::STATUS_PENDING) {
            Log::info('cart_order.respuesta_ignorada_no_pending', [
                'cart_order_id' => $cartOrder->id,
                'status' => $cartOrder->status,
                'accion' => $accion,
            ]);
            return;
        }

        $contact = Contact::find($cartOrder->contact_id);

        if ($accion === 'cancel') {
            $cartOrder->update(['status' => CartOrder::STATUS_CANCELLED]);
            $this->responder($contact, 'Tu pedido fue cancelado. Si quieres retomarlo, avisanos.');
            return;
        }

        if ($accion === 'accept') {
            // Sin pago: crear pedido Microsip de inmediato.
            $doc = $this->cartToMicrosip->crear($cartOrder);
            if ($doc === null) {
                $this->responder($contact, 'No pudimos registrar tu pedido (cliente no identificado). Un asesor te contactara.');
                return;
            }
            $cartOrder->update([
                'status' => CartOrder::STATUS_ACCEPTED,
                'microsip_documento_id' => $doc->id,
            ]);
            $folio = $doc->folio ? " Folio: {$doc->folio}." : '';
            $this->responder($contact, "Pedido confirmado.{$folio} Gracias por tu compra.");
            return;
        }

        if ($accion === 'pay') {
            // Con pago: generar link MP. El pedido Microsip se crea cuando el
            // webhook de pago confirme (ver PaymentWebhookCoordinator, Prompt 7).
            $this->iniciarPago($cartOrder, $contact);
            return;
        }
    }

    /**
     * Genera la preferencia MP, manda el link y deja el carrito en 'paying'.
     */
    private function iniciarPago(CartOrder $cartOrder, ?Contact $contact): void
    {
        try {
            $mp = app(\App\Services\Pagos\MercadoPagoService::class);
            $reference = 'mp_' . \Illuminate\Support\Str::uuid();
            $pref = $mp->createPreferenceWithId([
                'title' => 'Pedido Sichat #' . $cartOrder->id,
                'quantity' => 1,
                'unit_price' => (float) $cartOrder->total,
                'currency_id' => $cartOrder->currency ?: 'MXN',
            ], ['reference_id' => $reference]);

            $attempt = \App\Models\PaymentAttempt::create([
                'provider' => 'mercadopago',
                'external_reference' => $reference,
                'preference_id' => $pref['preference_id'],
                'init_point' => $pref['init_point'],
                'amount' => $cartOrder->total,
                'currency' => $cartOrder->currency ?: 'MXN',
                'status' => \App\Models\PaymentAttempt::STATUS_PENDING,
                'contact_id' => $cartOrder->contact_id,
                'flow_execution_id' => null,
                'flow_node_id' => null,
                'payload' => ['cart_order_id' => $cartOrder->id],
            ]);

            $cartOrder->update([
                'status' => CartOrder::STATUS_PAYING,
                'payment_attempt_id' => $attempt->id,
            ]);

            $this->responder($contact, "Puedes realizar tu pago aqui:\n{$pref['init_point']}");
        } catch (\Throwable $e) {
            Log::error('cart_order.pago_error', [
                'cart_order_id' => $cartOrder->id,
                'error' => $e->getMessage(),
            ]);
            $this->responder($contact, 'Hubo un problema al generar el link de pago. Un asesor te contactara.');
        }
    }

    private function responder(?Contact $contact, string $text): void
    {
        if (!$contact) return;
        try {
            $isWebChat = str_starts_with((string) $contact->phone, 'wc_');
            $wamid = null;

            if (!$isWebChat) {
                $resp  = app(WhatsAppSender::class)->sendText($contact->phone, $text);
                $wamid = $resp['message_id'] ?? null;
            }

            $msg = Message::create([
                'fb_message_id' => $wamid,
                'contact_id' => $contact->id,
                'value' => $text,
                'buttons' => '[]',
                'components' => '[]',
                'is_message_by_contact' => 0,
                'status' => 1,
                'header_image' => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($isWebChat) {
                $visitor = WebChatVisitor::where('contact_id', $contact->id)->first();
                if ($visitor) {
                    event(new WebChatMessageSent($visitor, [
                        'id' => $msg->id, 'from' => 'agent', 'type' => 'text',
                        'text' => $text, 'sent_at' => now()->toIso8601String(),
                    ]));
                }
            }
        } catch (\Throwable $e) {
            Log::error('cart_order.responder_error', ['error' => $e->getMessage()]);
        }
    }

    private function resumen(CartOrder $cartOrder): string
    {
        $lineas = ['Resumen de tu pedido:'];
        foreach ($cartOrder->items ?? [] as $item) {
            $cant = (int) ($item['cantidad'] ?? 1);
            $nombre = $item['nombre'] ?? 'Articulo';
            $precio = number_format((float) ($item['precio'] ?? 0), 2);
            $lineas[] = "• {$cant} x {$nombre} — \${$precio}";
        }
        $envio = (float) ($cartOrder->envio ?? 0);
        if ($envio > 0) {
            $lineas[] = "Envío: \$" . number_format($envio, 2);
        }
        $total = number_format((float) $cartOrder->total, 2);
        $lineas[] = "";
        $lineas[] = "Total: \${$total}";
        return implode("\n", $lineas);
    }
}
