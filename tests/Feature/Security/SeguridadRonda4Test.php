<?php

namespace Tests\Feature\Security;

use App\Models\LoginLockout;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Services\LoginLockoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Cuarta ronda de correcciones de seguridad. */
class SeguridadRonda4Test extends TestCase
{
    use RefreshDatabase;

    private const IP = '203.0.113.20';

    private const NUEVA = 'Clave-nueva-8842';

    private function usuario(string $rol = 'Administrador', array $extra = []): User
    {
        Sede::firstOrCreate(['nombre' => 'Sede Principal']);

        return User::factory()->create($extra + [
            'rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id,
            'password' => Hash::make('Original123'),
        ]);
    }

    /** Deja la petición "sin sesión", como un navegador nuevo. */
    private function invitado(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function web(string $login, string $clave, string $ip = self::IP): TestResponse
    {
        $this->invitado();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $login, 'password' => $clave]);
    }

    private function api(string $login, string $clave, string $ip = self::IP): TestResponse
    {
        $this->invitado();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/login', ['email' => $login, 'password' => $clave]);
    }

    private function bloqueado(string $login, string $ip = self::IP): bool
    {
        return app(LoginLockoutService::class)->estaBloqueado($login, $ip);
    }

    /** Bloquea la IP con el correo y con el usuario, y además la cuenta entera. */
    private function bloquearTodo(User $u): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->web($u->email, 'mala');
            $this->web($u->name, 'mala');
        }
        for ($i = 0; $i < 10; $i++) {
            $this->api($u->email, 'mala', '198.51.100.'.intdiv($i, 4));
        }

        $this->assertTrue($this->bloqueado($u->email));
        $this->assertTrue($this->bloqueado($u->name));
        $this->assertTrue($this->bloqueado($u->email, '192.0.2.99'), 'La cuenta entera debía estar bloqueada.');
    }

    private function restablecer(User $u, ?string $token = null): TestResponse
    {
        $this->invitado();

        return $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post('/reset-password', [
            'token' => $token ?? Password::createToken($u), 'email' => $u->email,
            'password' => self::NUEVA, 'password_confirmation' => self::NUEVA,
        ]);
    }

    // ── Fix 11: el reset libera los bloqueos ───────────────────────────────

    public function test_tras_el_reset_se_entra_desde_la_ip_que_estaba_bloqueada(): void
    {
        $u = $this->usuario('Administrador', ['name' => 'jefe.prueba']);
        $this->bloquearTodo($u);

        $this->restablecer($u)->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertSame(0, LoginLockout::count());
        $this->web($u->email, self::NUEVA)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($u);
        $this->web('jefe.prueba', self::NUEVA)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($u);
        $this->api($u->email, self::NUEVA)->assertOk();
    }

    public function test_el_reset_no_libera_los_bloqueos_de_otras_cuentas(): void
    {
        $u = $this->usuario();
        $otro = $this->usuario('Recepcionista');
        for ($i = 0; $i < 5; $i++) {
            $this->web($otro->email, 'mala');
        }

        $this->restablecer($u)->assertSessionHasNoErrors();

        $this->assertTrue($this->bloqueado($otro->email));
    }

    public function test_un_reset_con_token_falso_no_libera_nada(): void
    {
        $u = $this->usuario('Administrador', ['name' => 'jefe.prueba']);
        $this->bloquearTodo($u);

        $this->restablecer($u, 'token-falso')->assertSessionHasErrors('email');

        $this->assertTrue($this->bloqueado($u->email));
        $this->assertTrue($this->bloqueado($u->email, '192.0.2.99'));
    }

    // ── Fix 13: /confirm-password usa los mismos contadores que el login ───

    /** Sesión real, sin confirmación previa. */
    private function entrar(User $u, string $ip = self::IP): void
    {
        $this->web($u->email, 'Original123', $ip);
        $this->assertAuthenticatedAs($u);
    }

    private function confirmar(string $clave): TestResponse
    {
        return $this->post('/confirm-password', ['password' => $clave]);
    }

    public function test_cinco_fallos_al_confirmar_bloquean_aunque_despues_acierte(): void
    {
        $u = $this->usuario();
        $this->entrar($u);

        for ($i = 0; $i < 5; $i++) {
            $this->confirmar('mala')->assertSessionHasErrors('password');
        }

        $this->confirmar('Original123')->assertSessionHasErrors('password');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('password'));
        $this->get('/users')->assertRedirect(route('password.confirm'));
        $this->assertSame(5, LoginLockout::where('login', $u->email)->value('attempts'));
    }

    public function test_los_fallos_del_login_y_de_la_confirmacion_se_suman(): void
    {
        $u = $this->usuario();
        $this->entrar($u);
        for ($i = 0; $i < 3; $i++) {
            $this->confirmar('mala');
        }
        $this->post('/logout');

        $this->web($u->email, 'mala');
        $this->web($u->email, 'mala');

        $this->assertTrue($this->bloqueado($u->email));
    }

    public function test_confirmar_cuenta_para_el_tope_de_la_cuenta(): void
    {
        $u = $this->usuario();
        for ($i = 0; $i < 16; $i++) {
            $this->api($u->email, 'mala', '198.51.100.'.intdiv($i, 4));
        }
        $this->entrar($u);
        for ($i = 0; $i < 4; $i++) {
            $this->confirmar('mala');
        }

        $this->assertTrue($this->bloqueado($u->email, '192.0.2.99'));
    }

    public function test_bloqueado_al_confirmar_puede_salir_y_volver_a_entrar(): void
    {
        $u = $this->usuario('Administrador', ['name' => 'jefe.prueba']);
        $this->entrar($u);
        for ($i = 0; $i < 5; $i++) {
            $this->confirmar('mala');
        }

        // La pantalla sigue abriendo, ofrece salida y el panel sigue accesible.
        $this->get('/confirm-password')->assertOk()->assertSee('Cerrar sesión');
        $this->get('/dashboard/index')->assertOk();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        // Mismo contador que el login: con el correo, desde esta IP, hay que esperar...
        $this->web($u->email, 'Original123')->assertSessionHasErrors('email');
        $this->assertGuest();

        // ...3 minutos, y entra y confirma con normalidad.
        $this->travel(181)->seconds();
        $this->web($u->email, 'Original123')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($u);
        $this->confirmar('Original123')->assertSessionHasNoErrors();
        $this->get('/users')->assertOk();
    }

    public function test_confirmar_bien_reinicia_el_contador_de_esa_ip(): void
    {
        $u = $this->usuario();
        $this->entrar($u);
        for ($i = 0; $i < 4; $i++) {
            $this->confirmar('mala');
        }

        $this->confirmar('Original123')->assertSessionHasNoErrors();

        $this->assertSame(0, LoginLockout::count());
    }

    public function test_una_sesion_sin_confirmar_no_puede_borrarse_sus_propios_bloqueos(): void
    {
        $u = $this->usuario();
        $this->entrar($u);
        for ($i = 0; $i < 5; $i++) {
            $this->confirmar('mala');
        }
        $fila = LoginLockout::firstOrFail();

        $this->delete(route('login_lockouts.destroy', $fila))->assertRedirect(route('password.confirm'));

        $this->assertTrue($this->bloqueado($u->email));
    }
}
