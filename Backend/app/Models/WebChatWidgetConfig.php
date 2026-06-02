<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebChatWidgetConfig extends Model
{
    protected $table = 'webchat_widget_configs';

    protected $fillable = [
        'company_slug',
        'display_name',
        'primary_color',
        'text_color_on_primary',
        'position',
        'bubble_icon',
        'avatar_url',
        'welcome_title',
        'welcome_subtitle',
        'input_placeholder',
        'offline_message',
        'open_on_load',
        'show_bot_typing_indicator',
        'enable_sound',
        'is_active',
    ];

    protected $casts = [
        'open_on_load' => 'boolean',
        'show_bot_typing_indicator' => 'boolean',
        'enable_sound' => 'boolean',
        'is_active' => 'boolean',
    ];

    public static function defaultForCompany(string $slug, string $displayName): self
    {
        return self::firstOrCreate(
            ['company_slug' => $slug],
            ['display_name' => $displayName]
        );
    }
}
