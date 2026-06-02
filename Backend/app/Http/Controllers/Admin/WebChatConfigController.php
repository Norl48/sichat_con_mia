<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebChatWidgetConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebChatConfigController extends Controller
{
    public function show(): JsonResponse
    {
        $displayName = config('app.name', 'Sichat');
        $slug = Str::slug((string) $displayName) ?: 'sichat';

        $config = WebChatWidgetConfig::defaultForCompany($slug, (string) $displayName);

        return response()->json(['data' => $config]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => 'required|string|max:120',
            'primary_color' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
            'text_color_on_primary' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
            'position' => 'required|in:bottom-right,bottom-left',
            'bubble_icon' => 'required|in:chat,help,message',
            'avatar_url' => 'nullable|url|max:500',
            'welcome_title' => 'required|string|max:120',
            'welcome_subtitle' => 'nullable|string|max:200',
            'input_placeholder' => 'required|string|max:100',
            'offline_message' => 'nullable|string|max:300',
            'open_on_load' => 'boolean',
            'show_bot_typing_indicator' => 'boolean',
            'enable_sound' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $config = WebChatWidgetConfig::first() ?? new WebChatWidgetConfig();
        if (!$config->exists) {
            $displayName = config('app.name', 'Sichat');
            $config->company_slug = Str::slug((string) $displayName) ?: 'sichat';
        }

        $config->fill($validated);
        $config->save();

        return response()->json(['data' => $config->fresh()]);
    }
}
