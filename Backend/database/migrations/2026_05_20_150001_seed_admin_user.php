<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Siembra el administrador principal (ID 1), que siempre debe existir y no se
 * puede eliminar (ver UserController::ADMIN_PROTEGIDO_ID). Solo lo crea si el
 * ID 1 aun no existe, asi correr migrate en una BD que ya tiene admin no lo
 * sobrescribe. Las credenciales iniciales vienen de .env (ADMIN_SEED_*); el
 * password se puede cambiar despues desde la app.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->where('id', 1)->exists()) {
            return;
        }

        DB::table('users')->insert([
            'id' => 1,
            'name' => env('ADMIN_SEED_NAME', 'Administrador'),
            'email' => env('ADMIN_SEED_EMAIL', 'admin@sichat.local'),
            'password' => Hash::make(env('ADMIN_SEED_PASSWORD', 'Sichat.Admin.2026')),
            'rol' => 'ADMIN',
            'permiso' => 'TODO',
            'estatus' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // El admin principal no se elimina en rollback (debe estar siempre).
    }
};
