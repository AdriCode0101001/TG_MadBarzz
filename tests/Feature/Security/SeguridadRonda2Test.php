<?php

namespace Tests\Feature\Security;

use App\Models\LoginLockout;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\LoginLockoutService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\NotPwnedVerifier;
use Tests\TestCase;

/** Segunda ronda de correcciones de seguridad. */
class SeguridadRonda2Test extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'Administrador', array $extra = []): User
    {
        Sede::firstOrCreate(['nombre' => 'Sede Principal']);

        return User::factory()->create($extra + [
            'rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id,
            'password' => Hash::make('Original123'),
        ]);
    }

    // ── Fix 1: cambiar el correo exige la contraseña actual ────────────────

    public function test_cambiar_el_correo_sin_contrasena_o_con_una_mala_se_rechaza(): void
    {
        $u = $this->usuario();
        $original = $u->email;
        $this->actingAs($u);
        $datos = ['name' => $u->name, 'email' => 'otro@test.invalid'];

        $this->patch('/profile', $datos)->assertSessionHasErrors('current_password');
        $this->assertSame('Ingresá tu contraseña actual para confirmar el cambio.', session('errors')->first('current_password'));

        $this->patch('/profile', $datos + ['current_password' => 'incorrecta'])->assertSessionHasErrors('current_password');
        $this->assertSame($original, $u->fresh()->email);

        $this->patch('/profile', $datos + ['current_password' => 'Original123'])->assertSessionHasNoErrors();
        $this->assertSame('otro@test.invalid', $u->fresh()->email);
    }

    public function test_sin_cambiar_el_correo_no_se_pide_contrasena(): void
    {
        $u = $this->usuario();

        $this->actingAs($u)->patch('/profile', ['name' => 'nombre.nuevo', 'email' => $u->email])
            ->assertSessionHasNoErrors();
        $this->assertSame('nombre.nuevo', $u->fresh()->name);
    }

    public function test_el_formulario_de_perfil_tiene_el_campo_de_contrasena_actual(): void
    {
        $this->actingAs($this->usuario())->get('/profile')->assertOk()
            ->assertSee('id="correo_current_password"', false);
    }

    // ── Fix 2: cambiar la contraseña cierra las otras sesiones ─────────────

    private function iniciarSesion(User $u, array $extra = []): TestResponse
    {
        $r = $this->post('/login', ['email' => $u->email, 'password' => 'Original123'] + $extra);
        $this->get('/bitacora')->assertOk();

        return $r;
    }

    public function test_una_sesion_abierta_muere_si_la_contrasena_cambia_en_otro_lado(): void
    {
        $u = $this->usuario();
        $this->iniciarSesion($u);

        User::find($u->id)->update(['password' => Hash::make('Cambiada456')]);
        $this->app['auth']->forgetGuards();

        $this->get('/bitacora')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_quien_cambia_su_propia_contrasena_sigue_dentro(): void
    {
        $u = $this->usuario();
        $this->iniciarSesion($u);

        $this->put('/password', [
            'current_password' => 'Original123', 'password' => 'Cambiada456xyz', 'password_confirmation' => 'Cambiada456xyz',
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get('/bitacora')->assertOk();
    }

    public function test_el_login_sigue_funcionando_con_la_contrasena_nueva(): void
    {
        $u = $this->usuario();
        $u->update(['password' => Hash::make('Cambiada456')]);

        $this->post('/login', ['email' => $u->email, 'password' => 'Cambiada456'])->assertRedirect(route('dashboard'));
        $this->get('/bitacora')->assertOk();
        $this->assertAuthenticatedAs($u);
    }

    public function test_la_cookie_recordarme_robada_no_sirve_tras_cambiar_la_contrasena(): void
    {
        $u = $this->usuario();
        $r = $this->iniciarSesion($u, ['remember' => 'on']);
        $cookie = collect($r->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));

        User::find($u->id)->update(['password' => Hash::make('Cambiada456')]);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->call('GET', '/bitacora', [], [$cookie->getName() => $cookie->getValue()])->assertRedirect(route('login'));
    }

    // ── Fix 3: en producción el enlace de reset usa siempre APP_URL ────────

    public function test_en_produccion_un_host_falso_no_cambia_el_enlace_de_reset(): void
    {
        config(['app.env' => 'production', 'app.url' => 'https://gimnasio.test']);
        (new AppServiceProvider($this->app))->boot();
        Notification::fake();
        $u = $this->usuario();

        $this->post('http://atacante.invalid/forgot-password', ['email' => $u->email]);

        Notification::assertSentTo(
            $u,
            ResetPassword::class,
            fn ($n) => str_starts_with($n->toMail($u)->actionUrl, 'https://gimnasio.test/reset-password/')
        );
    }

    // ── Fix 4: las variantes con acento comparten contador ─────────────────

    private function intentoApi(string $login, string $ip = '127.0.0.1', string $clave = 'mala'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/login', ['email' => $login, 'password' => $clave]);
    }

    public function test_las_variantes_con_acento_cuentan_como_la_misma_cuenta(): void
    {
        // Un guion invisible (U+00AD) lo rechaza la validación de la API, pero
        // el login web acepta cualquier texto: se comprueba en el servicio.
        app(LoginLockoutService::class)->registrarFallo("ad\u{00AD}min@test.invalid", '127.0.0.1');

        foreach (['admin', 'ádmin', 'Àdmin', 'admín'] as $variante) {
            $this->intentoApi("{$variante}@test.invalid")->assertStatus(401);
        }

        $this->intentoApi('âdmin@test.invalid')->assertStatus(429);
        $this->assertSame(1, LoginLockout::count());
        $this->assertSame('admin@test.invalid', LoginLockout::first()->login);
    }

    // ── Fix 5: tope por cuenta sumando todas las IPs ───────────────────────

    /** 20 fallos desde 5 IPs, 4 por IP (ninguna llega a su propio bloqueo). */
    private function fallarDesdeVariasIps(string $login): void
    {
        for ($ip = 1; $ip <= 5; $ip++) {
            for ($i = 1; $i <= 4; $i++) {
                $this->intentoApi($login, "198.51.100.{$ip}")->assertStatus(401);
            }
        }
    }

    public function test_muchas_ips_contra_una_cuenta_la_bloquean_en_api_y_web(): void
    {
        $u = $this->usuario();
        $this->fallarDesdeVariasIps($u->email);

        // IP nueva y contraseña CORRECTA: bloqueado en la API...
        $r = $this->intentoApi($u->email, '203.0.113.50', 'Original123')->assertStatus(429);
        $this->assertGreaterThan(800, $r->json('retry_after_seconds'));

        // ...y en el web.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])
            ->post('/login', ['email' => $u->email, 'password' => 'Original123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_el_bloqueo_por_cuenta_no_afecta_a_otras_y_vence(): void
    {
        $victima = $this->usuario();
        $otro = $this->usuario('Recepcionista');
        $this->fallarDesdeVariasIps($victima->email);

        $this->intentoApi($otro->email, '203.0.113.60', 'Original123')->assertOk();

        $this->travel(16)->minutes();
        $this->intentoApi($victima->email, '203.0.113.61', 'Original123')->assertOk();
    }

    public function test_el_admin_puede_liberar_un_bloqueo_por_cuenta(): void
    {
        $u = $this->usuario('Recepcionista');
        $this->fallarDesdeVariasIps($u->email);

        $fila = LoginLockout::whereNotNull('locked_until')->firstOrFail();
        app(LoginLockoutService::class)->desbloquear($fila);

        $this->intentoApi($u->email, '203.0.113.70', 'Original123')->assertOk();
    }

    public function test_el_limite_por_ip_sigue_saltando_primero(): void
    {
        $u = $this->usuario();
        for ($i = 1; $i <= 5; $i++) {
            $this->intentoApi($u->email)->assertStatus(401);
        }

        $r = $this->intentoApi($u->email)->assertStatus(429);
        $this->assertLessThanOrEqual(180, $r->json('retry_after_seconds'));
        // Otra IP todavía puede entrar: la cuenta no llegó a su tope.
        $this->intentoApi($u->email, '203.0.113.80', 'Original123')->assertOk();
    }

    // ── Fix 6: el reset no revela qué correos existen ──────────────────────

    public function test_el_reset_da_el_mismo_error_exista_o_no_el_correo(): void
    {
        $u = $this->usuario();
        $error = function (string $email): array {
            $this->flushSession();
            $this->post('/reset-password', [
                'token' => 'falso', 'email' => $email,
                'password' => 'Nueva-clave-2026', 'password_confirmation' => 'Nueva-clave-2026',
            ])->assertStatus(302);

            return session('errors')->get('email');
        };

        $this->assertSame($error($u->email), $error('nadie@test.invalid'));
    }

    public function test_pedir_el_enlace_da_el_mismo_mensaje_exista_o_no_el_correo(): void
    {
        Notification::fake();
        $u = $this->usuario();
        $mensaje = fn (string $email) => $this->post('/forgot-password', ['email' => $email])
            ->assertSessionHasNoErrors()->getSession()->get('status');

        $this->assertSame($mensaje($u->email), $mensaje('nadie@test.invalid'));
    }

    // ── Fix 7: contraseñas comunes ─────────────────────────────────────────

    private function cambiarClave(string $nueva): TestResponse
    {
        $this->flushSession();

        return $this->actingAs($this->usuario())->put('/password', [
            'current_password' => 'Original123', 'password' => $nueva, 'password_confirmation' => $nueva,
        ]);
    }

    public function test_la_contrasena_exige_letras_y_numeros_con_mensajes_en_espanol(): void
    {
        $this->cambiarClave('12345678')->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertSame('La contraseña debe incluir al menos una letra.',
            session('errors')->getBag('updatePassword')->first('password'));

        $this->cambiarClave('sololetras')->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertSame('La contraseña debe incluir al menos un número.',
            session('errors')->getBag('updatePassword')->first('password'));
    }

    public function test_una_contrasena_filtrada_se_rechaza(): void
    {
        // La regla real de Laravel, con la respuesta de HaveIBeenPwned simulada.
        $this->app->instance(
            UncompromisedVerifier::class,
            new NotPwnedVerifier($this->app->make(Factory::class))
        );
        $hash = strtoupper(sha1('password123'));
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).':999'),
        ]);

        $this->cambiarClave('password123')->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertSame('Esa contraseña apareció en filtraciones conocidas. Elegí otra.',
            session('errors')->getBag('updatePassword')->first('password'));

        $this->cambiarClave('Caballo-azul-7391')->assertSessionHasNoErrors();
    }

    // ── Fix 9: correo y usuario comparten el tope de la cuenta ─────────────

    private function intentoWeb(string $login, string $ip, string $clave = 'mala'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', ['email' => $login, 'password' => $clave]);
    }

    public function test_correo_y_nombre_de_usuario_suman_en_el_mismo_contador(): void
    {
        $u = $this->usuario('Administrador', ['name' => 'jefe.prueba']);
        $lockout = app(LoginLockoutService::class);

        // 10 fallos con el correo (API) + 10 con el usuario (web), 4 por IP.
        for ($i = 0; $i < 10; $i++) {
            $this->intentoApi($u->email, '198.51.100.'.intdiv($i, 4))->assertStatus(401);
        }
        for ($i = 0; $i < 10; $i++) {
            $this->assertFalse($lockout->estaBloqueado('jefe.prueba', '192.0.2.200'), "bloqueo antes de tiempo ({$i})");
            $this->intentoWeb('jefe.prueba', '192.0.2.'.intdiv($i, 4));
        }

        // Intento 21, por cualquiera de los dos nombres: bloqueado.
        $this->intentoApi($u->email, '203.0.113.90', 'Original123')->assertStatus(429);
        $this->intentoWeb('jefe.prueba', '203.0.113.91', 'Original123')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_un_login_inexistente_se_sigue_contando_por_su_texto(): void
    {
        $this->fallarDesdeVariasIps('fantasma@test.invalid');

        $this->intentoApi('fantasma@test.invalid', '203.0.113.92')->assertStatus(429);
        $this->intentoApi('otro.fantasma@test.invalid', '203.0.113.93')->assertStatus(401);
    }

    public function test_el_desbloqueo_libera_la_cuenta_para_correo_y_usuario(): void
    {
        $u = $this->usuario('Recepcionista', ['name' => 'recep.prueba']);
        $this->fallarDesdeVariasIps($u->email);
        $lockout = app(LoginLockoutService::class);
        $this->assertTrue($lockout->estaBloqueado('recep.prueba', '203.0.113.94'));

        $lockout->desbloquear(LoginLockout::whereNotNull('locked_until')->firstOrFail());

        $this->assertFalse($lockout->estaBloqueado('recep.prueba', '203.0.113.94'));
        $this->assertFalse($lockout->estaBloqueado($u->email, '203.0.113.94'));
    }
}
