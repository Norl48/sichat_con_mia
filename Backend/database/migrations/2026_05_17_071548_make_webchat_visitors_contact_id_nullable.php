<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Permite que un webchat_visitor exista sin contacto: el Contact se crea
     * recién cuando el visitante envía su primer mensaje real (evita contactos
     * "Sin mensajes aún" por cada apertura del widget).
     *
     * Se usa ALTER crudo a propósito: ->change() en Laravel 10 requiere
     * doctrine/dbal, que no está instalado. La FK existente se mantiene
     * (las FK de MySQL admiten NULL).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE webchat_visitors MODIFY contact_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        // Quitar visitantes huérfanos (sin contacto) antes de re-imponer NOT NULL.
        DB::table('webchat_visitors')->whereNull('contact_id')->delete();
        DB::statement('ALTER TABLE webchat_visitors MODIFY contact_id BIGINT UNSIGNED NOT NULL');
    }
};
