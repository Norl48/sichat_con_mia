<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_authorization_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('solicitud_uuid')->unique();
            $table->string('usuario_windows');
            $table->string('equipo');
            $table->text('comentario')->nullable();
            $table->string('screenshot_path')->nullable();
            $table->enum('estatus', ['PENDIENTE', 'AUTORIZADO', 'RECHAZADO', 'EXPIRADO', 'ERROR'])->default('PENDIENTE');
            $table->foreignId('authorizer_id')->nullable()->constrained('microsip_authorizers')->nullOnDelete();
            $table->string('autorizado_por')->nullable();
            $table->timestamp('fecha_solicitud');
            $table->timestamp('fecha_respuesta')->nullable();
            $table->text('mensaje_respuesta')->nullable();
            $table->string('ip_origen', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_authorization_requests');
    }
};
