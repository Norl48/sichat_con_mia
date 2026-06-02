<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Models\PaymentAttempt;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Pagos\MercadoPagoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Genera una preferencia de Mercado Pago para el total del carrito, le envia
 * el link al cliente y pausa la ejecucion hasta que el webhook resuelva el
 * pago. Salidas: 'approved' (pago aprobado) | 'rejected' (rechazado/cancelado/expirado).
 */
class SendPaymentLinkNodeHandler extends BaseNodeHandler
{
    public function type(): string
    {
        return FlowNode::TYPE_SEND_PAYMENT_LINK;
    }

    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        // Segunda entrada: nos despierta el webhook con un input sintetico cuyo
        // selectionId indica el resultado. Ramificamos y salimos.
        if ($input !== null && in_array($input->selectionId, ['approved', 'rejected'], true)) {
            return HandlerResult::advance(sourceHandle: $input->selectionId);
        }

        $payload = $node->payload ?? [];
        $cart = $execution->cart ?? [];
        $total = (float) ($cart['total'] ?? 0);

        if ($total <= 0) {
            $this->sendOrFailText($execution, $node, 'No hay un total a cobrar (carrito vacio).');
            return HandlerResult::advance(sourceHandle: 'rejected');
        }

        $description = trim((string) ($payload['description'] ?? '')) ?: 'Pedido Sichat';
        $pauseMinutes = max(1, (int) ($payload['pause_minutes'] ?? 30));
        $reference = 'mp_' . Str::uuid();

        try {
            $mp = app(MercadoPagoService::class);
            $pref = $mp->createPreferenceWithId([
                'title' => $description,
                'quantity' => 1,
                'unit_price' => $total,
                'currency_id' => 'MXN',
            ], ['reference_id' => $reference]);
        } catch (\Throwable $e) {
            Log::error('payment.mp_preference_failed', [
                'flow_execution_id' => $execution->id,
                'node_id' => $node->id,
                'error' => $e->getMessage(),
            ]);
            $this->sendOrFailText($execution, $node, 'Error al generar el link de pago. Intentalo mas tarde.');
            return HandlerResult::advance(sourceHandle: 'rejected');
        }

        PaymentAttempt::create([
            'provider' => 'mercadopago',
            'external_reference' => $reference,
            'preference_id' => $pref['preference_id'],
            'init_point' => $pref['init_point'],
            'amount' => $total,
            'currency' => 'MXN',
            'status' => PaymentAttempt::STATUS_PENDING,
            'contact_id' => $execution->contact_id,
            'flow_execution_id' => $execution->id,
            'flow_node_id' => $node->id,
            'payload' => [
                'description' => $description,
                'approved_label' => $payload['approved_label'] ?? 'approved',
                'rejected_label' => $payload['rejected_label'] ?? 'rejected',
            ],
        ]);

        $text = "Puedes realizar tu pago aqui:\n{$pref['init_point']}";
        $this->sendOrFailText($execution, $node, $text);

        return HandlerResult::pauseUntil(
            now()->addMinutes($pauseMinutes),
            contextPatch: ['waiting_payment_reference' => $reference],
        );
    }

    private function sendOrFailText(FlowExecution $execution, FlowNode $node, string $text): void
    {
        $envelope = MessageEnvelope::text($text);
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
    }
}
