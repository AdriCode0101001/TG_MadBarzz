<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\LoginLockoutService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password view.
     */
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    /**
     * Confirm the user's password.
     */
    public function store(Request $request, LoginLockoutService $lockout): RedirectResponse
    {
        // Mismos contadores que el login: sin esto, con una sesión robada se
        // podía adivinar la contraseña acá sin ningún bloqueo acumulado.
        $login = $request->user()->email;
        $ip = $request->ip();

        if ($lockout->estaBloqueado($login, $ip)) {
            $segundos = $lockout->segundosRestantes($login, $ip);

            throw ValidationException::withMessages([
                'password' => trans('auth.throttle', [
                    'seconds' => $segundos,
                    'minutes' => (int) ceil($segundos / 60),
                ]),
            ]);
        }

        if (! Auth::guard('web')->validate([
            'email' => $login,
            'password' => $request->password,
        ])) {
            $lockout->registrarFallo($login, $ip);
            // validate() no dispara este evento: así queda en el log de seguridad.
            event(new Failed('web', $request->user(), ['email' => $login]));

            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        $lockout->registrarExito($login, $ip);

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
