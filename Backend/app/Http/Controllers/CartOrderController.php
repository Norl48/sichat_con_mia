<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Helpers\ApiResponse;
use App\Models\CartOrder;
use App\Models\Contact;
use App\Services\Pedidos\CartOrderCoordinator;
use Illuminate\Http\Request;

class CartOrderController extends Controller
{
    public function __construct(private CartOrderCoordinator $coordinator) {}

    public function enviar(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'con_pago' => 'required|boolean',
            'envio' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.articulo_id' => 'required',
            'items.*.nombre' => 'required|string',
            'items.*.cantidad' => 'required|numeric|min:0.01',
            'items.*.precio' => 'required|numeric|min:0',
            'items.*.clave' => 'nullable|string',
        ]);

        $contact = Contact::where('phone', $validated['phone'])->first();
        if (!$contact) {
            return ApiResponse::response('error', 'Contacto no encontrado', [], 404);
        }

        $envio = (float) ($validated['envio'] ?? 0);
        $total = $envio;
        foreach ($validated['items'] as $it) {
            $total += (float) $it['precio'] * (float) $it['cantidad'];
        }

        $cartOrder = CartOrder::create([
            'contact_id' => $contact->id,
            'created_by_user_id' => optional($request->user())->id,
            'con_pago' => $validated['con_pago'],
            'items' => $validated['items'],
            'total' => $total,
            'envio' => $envio,
            'currency' => 'MXN',
            'status' => CartOrder::STATUS_PENDING,
        ]);

        try {
            $this->coordinator->enviar($cartOrder);
        } catch (\Throwable $e) {
            return ApiResponse::response('error', 'No se pudo enviar el carrito: ' . $e->getMessage(), [], 500);
        }

        return ApiResponse::response('success', 'Carrito enviado al cliente', [
            'cart_order_id' => $cartOrder->id,
        ], 200);
    }
}
