<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_lineas_articulos', function (Blueprint $table) {
            $table->id();
            $table->integer('linea_articulo_id')->unique();
            $table->integer('grupo_linea_id')->nullable()->index();
            $table->string('nombre', 100);
            $table->boolean('es_predet')->default(false);
            $table->boolean('oculto')->default(false)->index();
            $table->timestamp('fecha_hora_ult_modif')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_lineas_articulos');
    }
};
