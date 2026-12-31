<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());

        // HSTS solo cuando la petición ya viaja por HTTPS: mandarlo en HTTP
        // no aporta y puede dejar el navegador exigiendo HTTPS antes de tiempo.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * CSP compatible con Filament, Livewire y Alpine, que evalúan expresiones
     * y emiten scripts/estilos inline. Los layouts Blade también tienen
     * scripts y atributos style inline, así que 'unsafe-inline' y
     * 'unsafe-eval' son el mínimo que no rompe esas pantallas.
     * Los orígenes externos son solo los que la app ya carga: Google Fonts,
     * Cloudflare Turnstile, el embed de Instagram y el idioma de DataTables.
     */
    private function contentSecurityPolicy(): string
    {
        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://challenges.cloudflare.com https://www.instagram.com https://www.google.com https://www.gstatic.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net",
            "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' https://challenges.cloudflare.com https://cdn.datatables.net https://www.instagram.com https://i.instagram.com",
            "frame-src 'self' https://challenges.cloudflare.com https://www.instagram.com https://www.google.com",
            "worker-src 'self' blob:",
            "media-src 'self' blob:",
        ];

        return implode('; ', $directives);
    }
}
