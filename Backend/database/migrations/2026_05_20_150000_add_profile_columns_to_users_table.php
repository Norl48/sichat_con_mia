<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columnas de perfil de usuario que la app usa (rol, permiso, estatus, etc.)
 * pero que no estaban en ninguna migracion: existian solo en la BD de dev por
 * fuera. Las agregamos con guardas hasColumn para que correr migrate sea seguro
 * tanto en una BD existente (no las duplica) como en un deploy nuevo (las crea).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'rol')) {
                $table->string('rol', 20)->default('CONSULTOR'); // ADMIN | CONSULTOR
            }
            if (!Schema::hasColumn('users', 'permiso')) {
                $table->string('permiso', 20)->default('NADA'); // TODO | NOMBRE | CELULAR | NADA
            }
            if (!Schema::hasColumn('users', 'estatus')) {
                $table->boolean('estatus')->default(true);
            }
            if (!Schema::hasColumn('users', 'descripcion')) {
                $table->string('descripcion', 255)->nullable();
            }
            if (!Schema::hasColumn('users', 'link_agenda')) {
                $table->string('link_agenda', 255)->nullable();
            }
            if (!Schema::hasColumn('users', 'ultima_conexion')) {
                $table->timestamp('ultima_conexion')->nullable();
            }
            if (!Schema::hasColumn('users', 'ultimo_mensaje')) {
                $table->text('ultimo_mensaje')->nullable();
            }
            if (!Schema::hasColumn('users', 'ultimo_inicio')) {
                $table->timestamp('ultimo_inicio')->nullable();
            }
        });
    }

    public function down(): void
    {
        // No se eliminan: pueden existir desde antes (esquema legacy de dev) y
        // borrarlas perderia datos. El deploy nuevo simplemente las conserva.
    }
};
