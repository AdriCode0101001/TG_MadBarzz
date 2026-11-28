<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corta las sesiones (y tokens) ya abiertas de un empleado dado de baja o
 * inactivo. El login nuevo se bloquea en LoginRequest/AuthApiController.
 */
class EnsureCuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->estaHabilitado()) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json(['message' => 'Cuenta desactivada.'], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => 'Tu cuenta está desactivada.']);
    }
}
