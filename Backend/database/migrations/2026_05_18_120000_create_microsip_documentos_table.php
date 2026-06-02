<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsip_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20)->index();              // pedido|remision|factura|venta_mostrador
            $table->string('estatus', 20)->default('pendiente')->index(); // pendiente|enviado|error
            $table->string('serie', 20)->nullable();
            $table->string('folio', 40)->nullable()->index();
            $table->unsignedBigInteger('documento_id')->nullable(); // doctoVeId en Microsip
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable()->index();
            $table->unsignedBigInteger('flow_execution_id')->nullable();
            $table->json('payload');                           // body enviado (sin folio; el folio se resuelve al enviar)
            $table->json('respuesta')->nullable();             // data de exito del connector
            $table->string('error_codigo', 60)->nullable();
            $table->text('error_mensaje')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('ultimo_intento_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsip_documentos');
    }
};
