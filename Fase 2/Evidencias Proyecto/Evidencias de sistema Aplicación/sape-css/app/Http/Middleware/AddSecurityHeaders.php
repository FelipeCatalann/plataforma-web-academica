<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy(Vite::cspNonce()));

        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $viteOrigin = '';
        $viteConnection = '';

        if (app()->isLocal() && Vite::isRunningHot()) {
            $hotUrl = trim((string) file_get_contents(Vite::hotFile()));

            if (preg_match('~\A(https?)://((?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]+)?)(?:/|\z)~i', $hotUrl, $parts)) {
                $viteOrigin = ' '.$parts[1].'://'.$parts[2];
                $viteConnection = $viteOrigin.' '.($parts[1] === 'https' ? 'wss' : 'ws').'://'.$parts[2];
            }
        }

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "script-src 'self' 'nonce-{$nonce}'".$viteOrigin,
            "style-src 'self' 'nonce-{$nonce}'".$viteOrigin,
            "img-src 'self' data:".$viteOrigin,
            "font-src 'self' data:".$viteOrigin,
            "connect-src 'self'".$viteConnection,
        ]);
    }
}
