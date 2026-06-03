<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class AiSetting extends Model
{
    protected $table = 'ai_settings';

    protected $fillable = [
        'provider',
        'api_key_encrypted',
        'default_model',
        'is_enabled',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'last_tested_at' => 'datetime',
    ];

    protected $hidden = [
        'api_key_encrypted',
    ];

    public function setApiKey(?string $plain): void
    {
        $this->api_key_encrypted = $plain ? Crypt::encryptString($plain) : null;
    }

    public function getApiKey(): ?string
    {
        if (empty($this->api_key_encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->api_key_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasApiKey(): bool
    {
        return !empty($this->api_key_encrypted);
    }

    public static function deepseek(): self
    {
        return self::firstOrCreate(['provider' => 'deepseek']);
    }

    public static function openai(): self
    {
        return self::firstOrCreate(['provider' => 'openai']);
    }
}
