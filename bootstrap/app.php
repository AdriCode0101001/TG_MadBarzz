<?php

use App\Http\Middleware\AgentTokenMiddleware;
use App\Http\Middleware\EnsureCuentaActiva;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\NormalizarTelefono;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\RateLimiter;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Alias para controlar acceso por rol
        $middleware->alias([
            'role' => EnsureRole::class,
            'agent.token' => AgentTokenMiddleware::class,
            'cuenta.activa' => EnsureCuentaActiva::class,
        ]);

        // Arma `telefono` desde los campos del selector de país en el servidor
        // (los formularios de personas/clientes/personal ya no dependen de JS)
        $middleware->web(append: [
            // Si la contraseña cambia, las demás sesiones web abiertas (por
            // ejemplo una robada) se cierran en su siguiente petición.
            AuthenticateSession::class,
            EnsureCuentaActiva::class,
            NormalizarTelefono::class,
            SecurityHeaders::class,
        ]);

        // Telegram confirma el chat con un POST propio, sin cookie CSRF.
        // La autenticidad la exige el secreto del webhook, no el token de sesión.
        $middleware->validateCsrfTokens(except: [
            'telegram/webhook',
        ]);

        // Solo se confía en los proxies listados en config/trustedproxy.php
        // (por defecto, el túnel local). NUNCA '*': cualquiera podría falsear
        // su IP (saltándose el bloqueo de login) con X-Forwarded-For. Tampoco
        // se aceptan X-Forwarded-Host/Prefix: permitían apuntar el enlace de
        // recuperación de contraseña a un dominio ajeno.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Fuera de local/tests, solo se atiende el dominio de APP_URL (y sus
        // subdominios): evita falsear la cabecera Host.
        $middleware->trustHosts();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->booted(function () {
        // Límite POR IP en /login: es un respaldo contra un diluvio de
        // requests (o alguien probando muchos emails distintos desde la
        // misma IP) — NO es la defensa principal contra fuerza bruta a una
        // cuenta puntual, de eso se encarga el bloqueo progresivo por
        // login+IP (LoginLockoutService, en LoginRequest), que escala
        // 3->6->12->15 min.
        //
        // Antes este límite era 5/min, la MISMA cifra que el umbral del
        // bloqueo progresivo. En un gimnasio, varias PCs/celulares suelen
        // compartir la IP pública del mismo router: ese 5/min sumaba los
        // intentos de TODO el personal (sin distinguir usuario), así que
        // alcanzaba con que 2-3 personas fallaran una vez cada una para
        // trabar a los demás con un 429 genérico, antes de que el bloqueo
        // progresivo (que sí distingue por usuario) llegara a actuar.
        // Subirlo a 30/min le da lugar de sobra a varias personas
        // legítimas de la misma conexión sin abrir la puerta a un ataque
        // real: un script insistiendo igual pega contra este techo, y
        // cualquier intento dirigido a UNA cuenta puntual lo frena el
        // bloqueo progresivo mucho antes (a los 5 intentos a esa cuenta).
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        // Hallazgo 6.7 de la auditoría de seguridad: POST /forgot-password
        // no tenía NINGÚN límite de ruta (a diferencia de login),
        // así que alguien podía iterar muchos emails distintos sin freno
        // (además de disparar el envío real de correos). 5/min por IP.
        RateLimiter::for('password-email', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });
    })
    ->create();
