<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_precios_empresa', function (Blueprint $table) {
            $table->id();
            $table->integer('precio_empresa_id')->unique();
            $table->string('nombre', 60);
            $table->string('id_interno', 1)->nullable()->index();
            $table->integer('posicion')->default(0);
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_precios_empresa');
    }
};
