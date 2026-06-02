<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('microsip_authorizers', function (Blueprint $table) {
            $table->string('plantilla_whatsapp')->nullable()->after('notas')
                ->comment('Nombre de la plantilla Meta aprobada para notificar a este autorizador');
        });
    }

    public function down(): void
    {
        Schema::table('microsip_authorizers', function (Blueprint $table) {
            $table->dropColumn('plantilla_whatsapp');
        });
    }
};
