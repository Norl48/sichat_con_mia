<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('con_pago')->default(false); // true => boton Pagar; false => boton Aceptar
            $table->json('items'); // [{articulo_id, clave, nombre, cantidad, precio}]
            $table->decimal('total', 12, 2)->default(0);
            $table->string('currency', 8)->default('MXN');
            // pending: enviado, esperando que el cliente apriete un boton
            // accepted: el cliente acepto (sin pago) -> pedido creado
            // paying: el cliente eligio pagar -> link enviado, esperando webhook MP
            // paid: pago confirmado -> pedido creado
            // cancelled: el cliente cancelo
            // expired: nunca respondio (opcional, via job futuro)
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('microsip_documento_id')->nullable(); // pedido creado en microsip_documentos
            $table->unsignedBigInteger('payment_attempt_id')->nullable();     // intento de pago MP (si con_pago)
            $table->json('meta')->nullable(); // wamid del mensaje de botones, etc.
            $table->timestamps();

            $table->index(['contact_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_orders');
    }
};
