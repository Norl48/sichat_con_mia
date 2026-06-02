<?php

use App\Models\BotPhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotente: si ya hay numeros configurados no se vuelve a migrar.
        if (BotPhoneNumber::count() > 0) {
            return;
        }

        // Las llaves reales en el .env de este proyecto son
        // WHATSAPP_ACCESS_TOKEN / WHATSAPP_PHONE_ID (no WHATSAPP_TOKEN).
        $token = env('WHATSAPP_ACCESS_TOKEN') ?: env('WHATSAPP_TOKEN') ?: env('FB_TOKEN');
        $phoneId = env('WHATSAPP_PHONE_ID') ?: env('FB_PHONE_ID');

        if (empty($token) || empty($phoneId)) {
            echo 'WHATSAPP_ACCESS_TOKEN o WHATSAPP_PHONE_ID no encontrado en .env. Skip seed.' . PHP_EOL;
            return;
        }

        $primary = BotPhoneNumber::create([
            'label' => 'Principal',
            'display_number' => env('WHATSAPP_DISPLAY_NUMBER', 'Numero principal'),
            'phone_number_id' => $phoneId,
            'whatsapp_business_account_id' => env('WHATSAPP_ACCOUNT_ID'),
            'app_id' => env('WHATSAPP_APP_ID'),
            'access_token_encrypted' => Crypt::encryptString($token),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
            'api_version' => env('WHATSAPP_API_VERSION', 'v20.0'),
            'is_active' => true,
            'is_primary' => true,
        ]);

        // Asignar todo lo existente al numero principal (cero-downtime).
        DB::table('flows')->whereNull('bot_phone_id')->update(['bot_phone_id' => $primary->id]);
        DB::table('flow_triggers')->whereNull('bot_phone_id')->update(['bot_phone_id' => $primary->id]);
        DB::table('flow_executions')
            ->whereNull('bot_phone_id')
            ->where('channel', 'whatsapp')
            ->update(['bot_phone_id' => $primary->id]);
        DB::table('messages')
            ->whereNull('bot_phone_id')
            ->where('channel', 'whatsapp')
            ->update(['bot_phone_id' => $primary->id]);

        echo "Migrado a multi-numero. Primary: '{$primary->label}' (ID: {$primary->id})" . PHP_EOL;
    }

    public function down(): void
    {
        DB::table('flows')->update(['bot_phone_id' => null]);
        DB::table('flow_triggers')->update(['bot_phone_id' => null]);
        DB::table('flow_executions')->update(['bot_phone_id' => null]);
        DB::table('messages')->update(['bot_phone_id' => null]);
        BotPhoneNumber::truncate();
    }
};
