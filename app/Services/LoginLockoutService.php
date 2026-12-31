<?php

namespace App\Services;

use App\Models\LoginLockout;
use App\Models\User;
use App\Support\Redactor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Dos contadores independientes de fallos de login (bloquea el que salte
 * primero):
 *  1) Progresivo por login (email o username) + IP: estricto.
 *  2) Por login solamente, desde cualquier IP: más permisivo pero finito,
 *     contra ataques repartidos entre muchas IPs.
 * Ninguno es global: el fallo de un usuario no bloquea a los demás.
 *
 * El bloqueo REAL lo sigue haciendo Illuminate\Support\Facades\RateLimiter
 * (el mismo que ya usaba LoginRequest): acá se usa como una llave
 * "bloqueado hasta tal hora" con TTL a medida — RateLimiter::hit($key,
 * $segundos) fija el bloqueo por exactamente $segundos, y
 * RateLimiter::tooManyAttempts($key, 1) simplemente pregunta "¿hay un
 * bloqueo vigente en esta llave?".
 *
 * Lo que RateLimiter NO puede recordar por sí solo es la ESCALADA (que el
 * próximo bloqueo sea el doble del anterior): su contador se pierde apenas
 * expira el TTL. Por eso existe LoginLockout (tabla login_lockouts): guarda
 * los intentos acumulados y el escalón de la progresión, y es lo que
 * permite calcular 3 -> 6 -> 12 -> 15 min tope, y lo que el Admin puede
 * listar/limpiar para desbloquear manualmente.
 */
class LoginLockoutService
{
    /** Intentos fallidos seguidos antes del PRIMER bloqueo. */
    public const INTENTOS_INICIALES = 5;

    /** Intentos fallidos adicionales, tras cada bloqueo, para escalar al siguiente. */
    public const INTENTOS_POR_ESCALON = 3;

    /** Duración del primer bloqueo (segundos). */
    public const SEGUNDOS_BLOQUEO_INICIAL = 180; // 3 min

    /** Tope máximo de bloqueo, sin importar cuánto siga escalando (segundos). */
    public const SEGUNDOS_BLOQUEO_MAXIMO = 900; // 15 min

    /** Fallos a UNA cuenta, sumando todas las IPs, que la bloquean. */
    public const INTENTOS_POR_CUENTA = 20;

    /** Ventana en la que se cuentan; el bloqueo dura hasta que termina. */
    public const SEGUNDOS_VENTANA_CUENTA = 900; // 15 min

    /**
     * Llave de RateLimiter para un login+IP dados. Misma fórmula que ya
     * usaba LoginRequest::throttleKey() — se mantiene acá para que
     * LoginRequest y el resto de la app calculen siempre la misma llave.
     */
    public function throttleKey(string $login, string $ip): string
    {
        // Misma normalización que la tabla: así el desbloqueo manual (que parte
        // del login ya guardado) calcula la misma llave.
        return $this->normalizarLogin($login).'|'.$ip;
    }

    public function estaBloqueado(string $login, string $ip): bool
    {
        return $this->bloqueadoPorIp($login, $ip) || $this->bloqueadaLaCuenta($login);
    }

    public function segundosRestantes(string $login, string $ip): int
    {
        // Solo cuentan los bloqueos vigentes; si están los dos, el más largo.
        return max(
            0,
            $this->bloqueadoPorIp($login, $ip) ? RateLimiter::availableIn($this->throttleKey($login, $ip)) : 0,
            $this->bloqueadaLaCuenta($login) ? RateLimiter::availableIn($this->cuentaKey($login)) : 0,
        );
    }

    private function bloqueadoPorIp(string $login, string $ip): bool
    {
        return RateLimiter::tooManyAttempts($this->throttleKey($login, $ip), 1);
    }

    private function bloqueadaLaCuenta(string $login): bool
    {
        return RateLimiter::tooManyAttempts($this->cuentaKey($login), self::INTENTOS_POR_CUENTA);
    }

    /**
     * Si el login es de un usuario existente, la llave es su ID: correo y
     * nombre de usuario comparten el mismo tope. Si no existe, el texto.
     * Prefijos distintos para que un texto no pueda chocar con un ID.
     */
    private function cuentaKey(string $login): string
    {
        $normalizado = $this->normalizarLogin($login);
        // Mismo criterio que LoginRequest para decidir qué columna es.
        $campo = filter_var($normalizado, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

        $id = User::where($campo, trim($login))->value('id')
            ?? User::where($campo, $normalizado)->value('id');

        return $id !== null
            ? "login-cuenta|id:{$id}"
            : "login-cuenta|texto:{$normalizado}";
    }

    /**
     * Registra un intento fallido. Si con este intento se alcanza el
     * umbral del escalón actual, activa (o extiende) el bloqueo en
     * RateLimiter con la duración que corresponda y avanza el escalón.
     */
    public function registrarFallo(string $login, string $ip): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($login, $ip) {
        $clave = ['login' => $this->normalizarLogin($login), 'ip' => $ip];

        $registro = LoginLockout::where($clave)->lockForUpdate()->first();

        if (! $registro) {
            LoginLockout::firstOrCreate($clave, ['attempts' => 0, 'lockout_level' => 0]);
            $registro = LoginLockout::where($clave)->lockForUpdate()->firstOrFail();
        }

        $registro->attempts++;

        $umbral = self::INTENTOS_INICIALES + ($registro->lockout_level * self::INTENTOS_POR_ESCALON);

        if ($registro->attempts >= $umbral) {
            $segundos = $this->segundosParaEscalon($registro->lockout_level);

            $registro->lockout_level++;
            $registro->locked_until = now()->addSeconds($segundos);

            RateLimiter::hit($this->throttleKey($login, $ip), $segundos);
            $this->avisarBloqueo($login, $ip, $registro->attempts);
        }

        $enLaCuenta = RateLimiter::hit($this->cuentaKey($login), self::SEGUNDOS_VENTANA_CUENTA);

        if ($enLaCuenta >= self::INTENTOS_POR_CUENTA) {
            // Para que el bloqueo se vea (y se pueda liberar) en el panel.
            $finCuenta = now()->addSeconds(RateLimiter::availableIn($this->cuentaKey($login)));

            if (! $registro->locked_until || $finCuenta->greaterThan($registro->locked_until)) {
                $registro->locked_until = $finCuenta;
            }

            $this->avisarBloqueo($login, $ip, $enLaCuenta);
        }

        $registro->save();
        });
    }

    /** Duración de bloqueo para el escalón dado (0-based): 3 -> 6 -> 12 -> 15 (tope). */
    public function segundosParaEscalon(int $escalon): int
    {
        return min(
            self::SEGUNDOS_BLOQUEO_INICIAL * (2 ** $escalon),
            self::SEGUNDOS_BLOQUEO_MAXIMO
        );
    }

    /**
     * Login exitoso: se resetea el contador de ESE login+IP. El de la cuenta
     * no: si no, cada ingreso del dueño le renovaría intentos a un atacante.
     */
    public function registrarExito(string $login, string $ip): void
    {
        RateLimiter::clear($this->throttleKey($login, $ip));

        LoginLockout::where('login', $this->normalizarLogin($login))
            ->where('ip', $ip)
            ->delete();
    }

    /**
     * Desbloqueo MANUAL del Admin: limpia el bloqueo y el contador de un
     * registro puntual (una fila login+IP), sin esperar el tiempo.
     */
    public function desbloquear(LoginLockout $registro): void
    {
        RateLimiter::clear($this->throttleKey($registro->login, $registro->ip));
        RateLimiter::clear($this->cuentaKey($registro->login));

        $registro->delete();
    }

    /**
     * Libera TODOS los bloqueos de una cuenta: el contador por cuenta y los
     * de cada IP, tanto si se intentó con el correo como con el usuario.
     * Solo se llama tras un restablecimiento de contraseña exitoso (quien
     * llega ahí controla el correo de la cuenta).
     */
    public function limpiarCuenta(User $user): void
    {
        $logins = array_map(
            fn (string $login) => $this->normalizarLogin($login),
            [$user->email, $user->name]
        );

        foreach (LoginLockout::whereIn('login', $logins)->get() as $registro) {
            RateLimiter::clear($this->throttleKey($registro->login, $registro->ip));
            $registro->delete();
        }

        RateLimiter::clear($this->cuentaKey($user->email));
    }

    private function avisarBloqueo(string $login, string $ip, int $intentos): void
    {
        $texto = 'Cuenta bloqueada por intentos fallidos: '.Redactor::enmascarar($login)
            ." desde {$ip} ({$intentos} intentos).";

        Log::channel('seguridad')->warning($texto);

        if (! $destino = config('security.alert_email')) {
            return;
        }

        try {
            Mail::raw($texto, fn ($m) => $m->to($destino)->subject('Alerta de seguridad - MadBarzz'));
        } catch (\Throwable $e) {
            // Un correo caído nunca debe romper el login.
            Log::channel('seguridad')->error('No se pudo enviar la alerta: '.$e->getMessage());
        }
    }

    /**
     * La colación de MySQL ignora acentos ('ádmin' entra como 'admin'), así
     * que el contador debe tratar ambas como la misma cuenta.
     */
    private function normalizarLogin(string $login): string
    {
        return mb_strtolower(trim(Str::ascii($login)));
    }
}
