<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Normaliza los disparadores existentes: cada trigger toma el numero de su
 * flujo. A partir de ahora el codigo lo mantiene en sync (FlowBuilderController),
 * pero las filas previas se crearon sin bot_phone_id (quedaban globales).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('flow_triggers')
            ->join('flows', 'flow_triggers.flow_id', '=', 'flows.id')
            ->update(['flow_triggers.bot_phone_id' => DB::raw('flows.bot_phone_id')]);
    }

    public function down(): void
    {
        // Normalizacion de datos: no se revierte (volver a NULL global
        // reintroduciria el comportamiento que justamente se corrige).
    }
};
