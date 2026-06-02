<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_authorizers', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('telefono_whatsapp');
            $table->string('usuario_microsip');
            $table->text('password_microsip_encrypted');
            $table->boolean('activo')->default(true);
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_authorizers');
    }
};
