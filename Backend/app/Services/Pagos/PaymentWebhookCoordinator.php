<?php
declare(strict_types=1);

namespace App\Services\Pagos;

use App\Models\Flow\FlowExecution;
use App\Models\PaymentAttempt;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\FlowExecutor;
use App\Services\Whatsapp\WhatsAppSender;
use Illuminate\Support\Facades\Log;

class PaymentWebhookCoordinator
{
    public function __construct(private FlowExecutor $executor) {}

    /**
     * @param string|null $externalReference uuid local (mp_<uuid>) o null si no vino
     * @param string|null $preferenceId      fallback para Checkout Pro
     * @param string      $mpStatus          status crudo de mp (approved|rejected|...)
     * @param array       $extra             metadata extra para guardar en payload
     */
    public function process(?string $externalReference, ?string $preferenceId, string $mpStatus, array $extra = []): ?PaymentAttempt
    {
        $attempt = null;
        if ($externalReference !== null && $externalReference !== '') {
            $attempt = PaymentAttempt::where('external_reference', $externalReference)->first();
        }
        if ($attempt === null && $preferenceId !== null && $preferenceId !== '') {
            $attempt = PaymentAttempt::where('preference_id', $preferenceId)->first();
        }
        if ($attempt === null) {
            Log::warning('payment.webhook.attempt_not_found', [
                'external_reference' => $externalReference,
                'preference_id' => $preferenceId,
            ]);
            return null;
        }

        $newStatus = $this->mapStatus($mpStatus);
        $payload = $attempt->payload ?? [];
        $payload = array_replace($payload, ['mp_status' => $mpStatus, 'mp_extra' => $extra]);

        $attempt->update([
            'status' => $newStatus,
            'payload' => $payload,
        ]);

        $this->resolveCartOrderIfAny($attempt, $newStatus);
        $this->resolvePedidoMicrosipIfAny($attempt, $newStatus);
        $this->resumeFlowIfWaiting($attempt, $newStatus);

        return $attempt;
    }

    /**
     * Si el intento viene del agente IA (payload.pedido_microsip con el body ya
     * armado) y el pago fue aprobado, crea el pedido en Microsip a partir de ese
     * body y avisa al cliente. Idempotente via payload.pedido_microsip_doc_id.
     */
    private function resolvePedidoMicrosipIfAny(PaymentAttempt $attempt, string $status): void
    {
        $spec = $attempt->payload['pedido_microsip'] ?? null;
        if (!is_array($spec) || empty($spec['body'])) {
            return;
        }
        if (!empty($attempt->payload['pedido_microsip_doc_id'])) {
            return; // idempotencia: el pedido ya se creo en un webhook anterior
        }

        $contact = $attempt->contact_id ? \App\Models\Contact::find($attempt->contact_id) : null;

        // Si hay una ejecucion de flujo vinculada, el agente IA maneja la
        // notificacion al cliente despues del pago. Solo notificamos aqui
        // cuando el pago viene de un flujo sin agente (campanas, carrito, etc.).
        $agenteManejaNotificacion = $attempt->flow_execution_id !== null;

        if ($status === PaymentAttempt::STATUS_APPROVED) {
            try {
                $doc = app(\App\Services\Microsip\MicrosipDocumentoService::class)->aplicarPedido(
                    $spec['body'],
                    (string) ($spec['serie'] ?? 'PED'),
                    is_array($spec['meta'] ?? null) ? $spec['meta'] : [],
                );
            } catch (\Throwable $e) {
                Log::error('payment.webhook.pedido_microsip_failed', [
                    'attempt_id' => $attempt->id,
                    'error' => $e->getMessage(),
                ]);
                if ($contact && !$agenteManejaNotificacion) {
                    $this->notificar($contact, 'Recibimos tu pago, pero hubo un problema al registrar el pedido. Un asesor te contactara.');
                }
                return;
            }

            $payload = $attempt->payload ?? [];
            $payload['pedido_microsip_doc_id'] = $doc->id;
            $attempt->update(['payload' => $payload]);

            if ($contact && !$agenteManejaNotificacion) {
                $folio = $doc->folio ? " Folio: {$doc->folio}." : '';
                $this->notificar($contact, "Recibimos tu pago. Pedido confirmado.{$folio} Gracias.");
            }
        } elseif (in_array($status, [
            PaymentAttempt::STATUS_REJECTED,
            PaymentAttempt::STATUS_CANCELLED,
            PaymentAttempt::STATUS_CHARGED_BACK,
        ], true)) {
            if ($contact && !$agenteManejaNotificacion) {
                $this->notificar($contact, 'Tu pago no se completó. No se generó el pedido, puedes intentarlo de nuevo.');
            }
        }
    }

    /**
     * Si el intento viene de un carrito del panel admin (payload.cart_order_id) y
     * el pago fue aprobado, crea el pedido Microsip y marca el carrito como pagado.
     * Si fue rechazado/cancelado, marca el carrito como cancelado.
     */
    private function resolveCartOrderIfAny(PaymentAttempt $attempt, string $status): void
    {
        $cartOrderId = $attempt->payload['cart_order_id'] ?? null;
        if (!$cartOrderId) {
            return;
        }

        $cartOrder = \App\Models\CartOrder::find($cartOrderId);
        if (!$cartOrder || $cartOrder->status !== \App\Models\CartOrder::STATUS_PAYING) {
            return; // idempotencia: ya resuelto
        }

        $contact = \App\Models\Contact::find($cartOrder->contact_id);

        if ($status === PaymentAttempt::STATUS_APPROVED) {
            $doc = app(\App\Services\Pedidos\CartOrderToMicrosip::class)->crear($cartOrder);
            $cartOrder->update([
                'status' => \App\Models\CartOrder::STATUS_PAID,
                'microsip_documento_id' => $doc?->id,
            ]);
            if ($contact) {
                $folio = $doc?->folio ? " Folio: {$doc->folio}." : '';
                $this->notificar($contact, "Recibimos tu pago. Pedido confirmado.{$folio} Gracias.");
            }
        } elseif (in_array($status, [
            PaymentAttempt::STATUS_REJECTED,
            PaymentAttempt::STATUS_CANCELLED,
            PaymentAttempt::STATUS_CHARGED_BACK,
        ], true)) {
            $cartOrder->update(['status' => \App\Models\CartOrder::STATUS_CANCELLED]);
            if ($contact) {
                $this->notificar($contact, 'Tu pago no se completó. El pedido fue cancelado, puedes intentarlo de nuevo.');
            }
        }
    }

    private function notificar(\App\Models\Contact $contact, string $text): void
    {
        try {
            app(WhatsAppSender::class)->sendText($contact->phone, $text);
        } catch (\Throwable $e) {
            Log::error('cart_order.notificar_pago_error', ['error' => $e->getMessage()]);
        }
    }

    private function mapStatus(string $mpStatus): string
    {
        return match ($mpStatus) {
            'approved' => PaymentAttempt::STATUS_APPROVED,
            'rejected' => PaymentAttempt::STATUS_REJECTED,
            'cancelled' => PaymentAttempt::STATUS_CANCELLED,
            'charged_back', 'refunded' => PaymentAttempt::STATUS_CHARGED_BACK,
            default => PaymentAttempt::STATUS_PENDING,
        };
    }

    private function resumeFlowIfWaiting(PaymentAttempt $attempt, string $status): void
    {
        if ($attempt->flow_execution_id === null) {
            return;
        }
        if (!in_array($status, [
            PaymentAttempt::STATUS_APPROVED,
            PaymentAttempt::STATUS_REJECTED,
            PaymentAttempt::STATUS_CANCELLED,
            PaymentAttempt::STATUS_CHARGED_BACK,
        ], true)) {
            return; // pendiente; nada que hacer
        }

        $execution = FlowExecution::find($attempt->flow_execution_id);
        if ($execution === null) {
            return;
        }
        if (!in_array($execution->status, [FlowExecution::STATUS_PAUSED, FlowExecution::STATUS_AWAITING_INPUT, FlowExecution::STATUS_ACTIVE], true)) {
            Log::info('payment.webhook.execution_not_resumable', [
                'execution_id' => $execution->id,
                'status' => $execution->status,
            ]);
            return;
        }

        // Reactivamos primero (continueWith exige active|awaiting_input)
        $execution->status = FlowExecution::STATUS_ACTIVE;
        $execution->paused_until = null;
        $execution->save();

        $selection = $status === PaymentAttempt::STATUS_APPROVED ? 'approved' : 'rejected';
        $input = new UserInput(
            kind: UserInput::KIND_BUTTON,
            selectionId: $selection,
            raw: ['source' => 'mercadopago_webhook', 'attempt_id' => $attempt->id],
        );

        try {
            $this->executor->continueWith($execution, $input);
        } catch (\Throwable $e) {
            Log::error('payment.webhook.resume_failed', [
                'execution_id' => $execution->id,
                'attempt_id' => $attempt->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
