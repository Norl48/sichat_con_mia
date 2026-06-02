<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebChatCors
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = config('webchat.allowed_origins', []);
        $isAllowed = $this->isAllowedOrigin($origin, $allowed);

        if ($request->getMethod() === 'OPTIONS' && !$isAllowed && $origin !== null) {
            return response()->json(['error' => 'origin_not_allowed'], 403);
        }

        if ($request->getMethod() === 'OPTIONS') {
            return response('', 204, $this->corsHeaders($isAllowed ? $origin : null));
        }

        if (!$isAllowed && $origin !== null) {
            return response()->json(['error' => 'origin_not_allowed'], 403);
        }

        $response = $next($request);

        if ($isAllowed && $origin !== null) {
            foreach ($this->corsHeaders($origin) as $header => $value) {
                $response->headers->set($header, $value);
            }
        }

        return $response;
    }

    private function isAllowedOrigin(?string $origin, array $allowed): bool
    {
        if (in_array('*', $allowed, true)) {
            return true;
        }
        if ($origin === null) {
            return true;
        }

        foreach ($allowed as $pattern) {
            if ($this->originMatches($origin, (string) $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function originMatches(string $origin, string $pattern): bool
    {
        if ($origin === $pattern) {
            return true;
        }
        if (str_starts_with($pattern, '*.')) {
            $domain = substr($pattern, 2);
            return str_ends_with((string) parse_url($origin, PHP_URL_HOST), $domain);
        }

        return false;
    }

    private function corsHeaders(?string $origin): array
    {
        return [
            'Access-Control-Allow-Origin' => $origin ?: '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, X-Socket-ID',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age' => '86400',
        ];
    }
}
