<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_claves_articulos', function (Blueprint $table) {
            $table->id();
            $table->integer('clave_articulo_id')->unique();
            $table->string('clave_articulo', 60)->index();
            $table->integer('articulo_id')->index();
            $table->integer('rol_clave_art_id')->nullable()->index();
            $table->decimal('contenido_empaque', 18, 6)->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_claves_articulos');
    }
};
