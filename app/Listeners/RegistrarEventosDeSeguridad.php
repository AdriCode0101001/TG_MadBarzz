<?php

namespace App\Listeners;

use App\Support\Redactor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;

/** Deja rastro permanente de los accesos (se registra en AppServiceProvider). */
class RegistrarEventosDeSeguridad
{
    public function entrada(Login $evento): void
    {
        $user = $evento->user;
        $ip = request()->ip();

        Log::channel('seguridad')->info('Inicio de sesión', ['usuario' => $user->getAuthIdentifier(), 'ip' => $ip]);

        // El personal además queda en la Bitácora del panel.
        if (! $user->hasRole('Cliente')) {
            activity()
                ->causedBy($user)
                ->performedOn($user)
                ->event('login')
                ->withProperties(['ip' => $ip])
                ->log('Inicio de sesión');
        }
    }

    public function fallo(Failed $evento): void
    {
        $login = (string) ($evento->credentials['email'] ?? $evento->credentials['name'] ?? '');

        Log::channel('seguridad')->warning('Inicio de sesión fallido', [
            'usuario' => $evento->user?->getAuthIdentifier(),
            'login' => Redactor::enmascarar($login),
            'ip' => request()->ip(),
        ]);
    }

    public function restablecimiento(PasswordReset $evento): void
    {
        Log::channel('seguridad')->warning('Contraseña restablecida por correo', [
            'usuario' => $evento->user->getAuthIdentifier(),
            'ip' => request()->ip(),
        ]);
    }
}
