<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Config;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MercadoPagoWebHookVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        $xSignature = (string) $request->header('x-signature', '');
        $xRequestId = (string) $request->header('x-request-id', '');
        $dataID = (string) $request->input('data.id', '');

        if ($xSignature === '' || $xRequestId === '' || $dataID === '') {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $ts = null;
        $hash = null;
        foreach (explode(',', $xSignature) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) !== 2) {
                continue;
            }
            [$k, $v] = array_map('trim', $kv);
            if ($k === 'ts') $ts = $v;
            elseif ($k === 'v1') $hash = $v;
        }

        $notificationToken = (string) optional(
            Config::where('key', 'mercado_notification_token')->first()
        )->value;

        if ($ts === null || $hash === null || $notificationToken === '') {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $manifest = "id:{$dataID};request-id:{$xRequestId};ts:{$ts};";
        $sha = hash_hmac('sha256', $manifest, $notificationToken);

        if (! hash_equals($sha, $hash)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        return $next($request);
    }
}
