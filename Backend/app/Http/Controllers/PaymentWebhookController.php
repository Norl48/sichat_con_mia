<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Config;
use App\Services\Pagos\PaymentWebhookCoordinator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\MercadoPagoConfig;

class PaymentWebhookController extends Controller
{
    public function __construct(private PaymentWebhookCoordinator $coordinator) {}

    public function handle(Request $request): JsonResponse
    {
        $type = $request->input('type') ?? $request->input('topic');
        $paymentId = $request->input('data.id') ?? $request->input('id');

        Log::info('payment.webhook_received', [
            'type' => $type,
            'payment_id' => $paymentId,
            'payload' => $request->all(),
        ]);

        if ($type !== 'payment' || !$paymentId) {
            return response()->json(['status' => 'ignored']);
        }

        try {
            $accessToken = trim((string) optional(Config::where('key', 'mercado_access_token')->first())->value);
            if ($accessToken === '') {
                Log::warning('payment.webhook.no_access_token');
                return response()->json(['status' => 'ignored_no_token']);
            }
            MercadoPagoConfig::setAccessToken($accessToken);
            if (app()->environment('local')) {
                MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::LOCAL);
            }

            $payment = (new PaymentClient())->get((int) $paymentId);

            $status = $payment->status ?? 'pending';
            $referenceId = $payment->external_reference ?? null;
            $preferenceId = $payment->preference_id ?? ($payment->order->preference_id ?? ($payment->order->id ?? null));

            $attempt = $this->coordinator->process(
                externalReference: $referenceId,
                preferenceId: $preferenceId !== null ? (string) $preferenceId : null,
                mpStatus: (string) $status,
                extra: ['mp_payment_id' => $paymentId],
            );

            return response()->json(['status' => $attempt ? 'ok' : 'ignored']);
        } catch (\Throwable $e) {
            Log::error('payment.webhook_error', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
            return response()->json(['status' => 'error'], 200);
        }
    }
}
