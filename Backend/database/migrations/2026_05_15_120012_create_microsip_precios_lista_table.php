<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_precios_lista', function (Blueprint $table) {
            $table->id();
            $table->integer('articulo_id')->index();
            $table->integer('precio_empresa_id')->index();
            $table->decimal('precio', 18, 6);
            $table->integer('moneda_id');
            $table->timestamp('fecha_hora_ult_modif')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();

            $table->unique(['articulo_id', 'precio_empresa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_precios_lista');
    }
};
