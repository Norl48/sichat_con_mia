<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_orders', function (Blueprint $table) {
            // Costo de envio manual que el vendedor decide cobrar (0 = sin envio).
            // Va sumado al total y, si hay articulo de envio configurado, como
            // renglon del pedido Microsip.
            $table->decimal('envio', 12, 2)->default(0)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('cart_orders', function (Blueprint $table) {
            $table->dropColumn('envio');
        });
    }
};
