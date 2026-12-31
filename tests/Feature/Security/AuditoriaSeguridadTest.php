<?php

namespace Tests\Feature\Security;

use App\Models\Cliente;
use App\Models\Descuento;
use App\Models\Entrenador;
use App\Models\LoginLockout;
use App\Models\Membresia;
use App\Models\MembresiaCliente;
use App\Models\Pago;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Regresion de la auditoria: cada test es un ataque que NO debe volver a funcionar. */
class AuditoriaSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private static int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['logging.default' => 'null']);
        $this->assertSame('sqlite', config('database.default'), 'ABORTAR: no es SQLite');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Storage::fake('public');
        Storage::fake('privado');
    }

    private function usuario(string $rol, array $extra = []): User
    {
        Sede::firstOrCreate(['nombre' => 'Sede Audit'], ['direccion' => 'x', 'activo' => true]);

        return User::factory()->create(array_merge(['rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id], $extra));
    }

    private function cliente(): Cliente
    {
        self::$n++;
        $n = self::$n;
        $user = $this->usuario('Cliente');
        $persona = DB::table('personas')->insertGetId([
            'nombre_completo' => "Victima{$n}", 'apellido_paterno' => 'Ficticia', 'apellido_materno' => 'Test',
            'ci' => "CISECRETO{$n}", 'telefono' => "+5917999000{$n}", 'genero' => 'masculino',
            'fecha_nacimiento' => '1990-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Cliente::create([
            'id_persona' => $persona, 'id_usuario' => $user->id, 'estado' => 'activo',
            'dias_asistidos' => 0, 'id_sede' => $user->fresh()->id_sede,
        ]);
    }

    private function plan(string $tipo, int $precio): Membresia
    {
        return Membresia::create(['tipo_membresia' => $tipo, 'precio' => $precio]);
    }

    private function asignacion(Cliente $c, Membresia $m, array $extra = []): MembresiaCliente
    {
        return MembresiaCliente::create($extra + ['id_cliente' => $c->id_cliente, 'id_membresia' => $m->id_membresia,
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->addMonth()->toDateString(),
            'precio_final' => $m->precio, 'estado' => 'activa', 'id_sede' => $c->id_sede]);
    }

    private function sinDescuento(): Descuento
    {
        return Descuento::create(['nombre' => 'Sin descuento', 'porcentaje' => 0, 'activo' => true]);
    }

    public function test_cliente_no_entra_a_los_paneles_del_personal(): void
    {
        $this->actingAs($this->cliente()->user);
        $this->get('/dashboard/index')->assertForbidden();
        $this->get('/dashboard/entrenador')->assertForbidden();
    }

    public function test_cliente_no_descarga_fotos_ajenas_pero_si_la_suya(): void
    {
        $admin = $this->usuario('Administrador', ['foto' => 'fotos_perfil/admin.jpg']);
        Storage::disk('privado')->put('fotos_perfil/admin.jpg', 'x');
        $c = $this->cliente();
        $c->user->update(['foto' => 'fotos_perfil/admin.jpg']);

        $this->actingAs($c->user)->get("/usuario/{$admin->id}/foto")->assertForbidden();
        $this->get("/usuario/{$c->user->id}/foto")->assertOk();
    }

    public function test_empleado_dado_de_baja_pierde_el_acceso(): void
    {
        $admin = $this->usuario('Administrador');
        $empleado = $this->usuario('Entrenador', ['password' => Hash::make('ClaveEmpleado1')]);
        $e = Entrenador::create(['id_persona' => $this->cliente()->id_persona, 'id_usuario' => $empleado->id,
            'especialidad' => ['x'], 'experiencia' => 'x', 'disponibilidad' => ['x'], 'estado' => 'activo']);

        $this->actingAs($admin)->delete("/entrenadores/{$e->id_entrenador}")->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $empleado->id]);
        auth()->logout();

        $this->postJson('/api/login', ['email' => $empleado->email, 'password' => 'ClaveEmpleado1'])->assertStatus(401);
    }

    public function test_empleado_inactivo_no_entra_ni_conserva_sesion(): void
    {
        $empleado = $this->usuario('Recepcionista', ['password' => Hash::make('ClaveEmpleado1')]);
        \App\Models\Recepcionista::create(['id_persona' => $this->cliente()->id_persona, 'id_usuario' => $empleado->id,
            'turno' => 'tarde', 'punto_atencion' => 'x', 'estado' => 'inactivo']);

        $this->postJson('/api/login', ['email' => $empleado->email, 'password' => 'ClaveEmpleado1'])->assertStatus(401);
        $this->actingAs($empleado)->get('/clientes')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_entrenador_no_cambia_las_credenciales_de_un_cliente(): void
    {
        $c = $this->cliente();
        $p = $c->persona;
        $correo = $c->user->email;

        $this->actingAs($this->usuario('Entrenador'))->put("/clientes/{$c->id_cliente}", [
            'nombre_completo' => 'Editado', 'apellido_paterno' => 'a', 'apellido_materno' => 'b', 'ci' => $p->ci,
            'telefono' => $p->telefono, 'genero' => 'masculino', 'fecha_nacimiento' => '1990-01-01', 'name' => 'tomado',
            'email' => 'robado@test.invalid', 'password' => 'NuevaClave123', 'dias_asistidos' => 0, 'estado' => 'activo',
        ])->assertSessionHasNoErrors();

        $this->assertSame($correo, $c->user->fresh()->email);
        $this->assertFalse(Hash::check('NuevaClave123', $c->user->fresh()->password));
        $this->assertSame('Editado', $c->persona->fresh()->nombre_completo);
    }

    public function test_nadie_sube_de_plan_sin_pagar(): void
    {
        $c = $this->cliente();
        $anual = $this->plan('Anual', 1000);
        $mc = $this->asignacion($c, $this->plan('Mensual', 100));
        $datos = ['id_cliente' => $c->id_cliente, 'id_membresia' => $anual->id_membresia, 'id_descuento' => $this->sinDescuento()->id];

        $this->actingAs($this->usuario('Entrenador'))->put("/membresia_cliente/{$mc->id}", $datos)->assertForbidden();
        $this->delete("/membresia_cliente/{$mc->id}")->assertForbidden();
        $this->actingAs($this->usuario('Recepcionista'))->put("/membresia_cliente/{$mc->id}", $datos)
            ->assertSessionHasErrors('id_membresia');
        $this->assertEquals(100.0, (float) $mc->fresh()->precio_final);
    }

    public function test_no_se_activa_una_membresia_pagando_cero(): void
    {
        $c = $this->cliente();
        $m = $this->plan('Anual', 1000);

        $this->actingAs($this->usuario('Entrenador'))->post('/pagos', [
            'id_cliente' => $c->id_cliente, 'id_membresia' => $m->id_membresia, 'id_descuento' => $this->sinDescuento()->id,
            'metodo_pago' => 'efectivo', 'monto_pagado' => '0.001', 'fecha_limite_saldo' => now()->addMonths(2)->toDateString(),
        ])->assertSessionHasErrors('monto_pagado');
        $this->assertSame(0, Pago::count());
    }

    public function test_recepcion_no_reescribe_el_monto_de_un_pago(): void
    {
        $c = $this->cliente();
        $m = $this->plan('Mensual', 100);
        $p = Pago::create(['id_cliente' => $c->id_cliente, 'id_membresia' => $m->id_membresia, 'monto' => 100,
            'fecha_pago' => now(), 'metodo_pago' => 'efectivo', 'id_sede' => $c->id_sede]);
        $datos = ['id_cliente' => $c->id_cliente, 'id_membresia' => $m->id_membresia, 'monto' => 1, 'metodo_pago' => 'efectivo'];

        $this->actingAs($this->usuario('Recepcionista'))->put("/pagos/{$p->id_pago}", $datos)->assertSessionHasErrors('monto');
        $this->assertEquals(100.0, (float) $p->fresh()->monto);
        $this->actingAs($this->usuario('Administrador'))->put("/pagos/{$p->id_pago}", $datos)->assertSessionHasNoErrors();
        $this->assertEquals(1.0, (float) $p->fresh()->monto);
    }

    public function test_el_saldo_no_se_cobra_dos_veces(): void
    {
        $c = $this->cliente();
        $mc = $this->asignacion($c, $this->plan('Mensual', 100), ['saldo_pendiente' => 40, 'fecha_limite_saldo' => now()->addWeek()]);
        $a = MembresiaCliente::find($mc->id);
        $b = MembresiaCliente::find($mc->id);
        $ctl = app(\App\Http\Controllers\PagoController::class);
        $this->actingAs($this->usuario('Recepcionista'));

        foreach ([$a, $b] as $instancia) {
            $ctl->pagarSaldo(\Illuminate\Http\Request::create('/x', 'POST', ['metodo_pago' => 'efectivo']), $instancia);
        }

        $this->assertSame(1, Pago::count());
    }

    public function test_cabeceras_falsas_no_saltan_el_bloqueo(): void
    {
        $u = $this->usuario('Administrador');
        $estados = [];
        for ($i = 1; $i <= 8; $i++) {
            // Atacante que llega directo (no es un proxy de confianza).
            $estados[] = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
                ->withHeaders(['X-Forwarded-For' => "203.0.113.{$i}"])
                ->postJson('/api/login', ['email' => $u->email, 'password' => 'mala'])->status();
        }
        $this->assertContains(429, $estados);
    }

    public function test_el_enlace_de_reset_no_se_puede_envenenar(): void
    {
        Notification::fake();
        $u = $this->usuario('Administrador');

        $this->withHeaders(['X-Forwarded-Host' => 'atacante.invalid'])->post('/forgot-password', ['email' => $u->email]);

        Notification::assertSentTo($u, ResetPassword::class,
            fn ($n) => ! str_contains($n->toMail($u)->actionUrl, 'atacante.invalid'));
    }

    public function test_los_datos_de_usuarios_no_quedan_dentro_de_javascript(): void
    {
        $atacante = $this->cliente()->user;
        $this->actingAs($atacante)->patch('/profile', ['name' => "'+alert(1)+'", 'email' => $atacante->email]);

        $html = $this->actingAs($this->usuario('Administrador'))->get('/users')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="[^"]*alert\(1\)/', $html);
        $this->assertStringContainsString('escapeHtml: true', file_get_contents(public_path('assets_private/js/app-ui.js')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nombresPeligrosos')]
    public function test_promociones_no_conserva_el_nombre_original(string $nombre): void
    {
        $this->actingAs($this->usuario('Administrador'))->post('/promociones', [
            'titulo' => 't', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-01-02', 'estado' => 'activa',
            'imagen' => $this->jpegConCarga($nombre, '<script>alert(1)</script>'),
        ]);

        $guardados = Storage::disk('public')->files('promociones');
        $this->assertCount(1, $guardados);
        $this->assertMatchesRegularExpression('#^promociones/[A-Za-z0-9]{40}\.jpg$#', $guardados[0]);
    }

    public static function nombresPeligrosos(): array
    {
        return [['x.html'], ['x.pht'], ['.htaccess']];
    }

    public function test_push_solo_acepta_servicios_conocidos(): void
    {
        $this->actingAs($this->cliente()->user);

        foreach (['http://127.0.0.1/x', 'https://192.168.0.1/x', 'https://fcm.googleapis.com.atacante.invalid/x'] as $url) {
            $this->postJson('/portal/push/suscribir', ['endpoint' => $url, 'p256dh' => 'a', 'auth' => 'b'])
                ->assertJsonValidationErrors('endpoint');
        }
    }

    public function test_agente_no_enrola_clientes_de_otra_sede(): void
    {
        $c = $this->cliente();
        $c->update(['consentimiento_huella_en' => now()]);
        $otra = Sede::create(['nombre' => 'Otra', 'direccion' => 'x', 'activo' => true]);
        $c->sedes()->attach($c->id_sede);
        \App\Models\AgentToken::create(['id_sede' => $otra->id_sede, 'nombre' => 'a', 'token' => hash('sha256', 't'), 'activo' => true]);

        $this->postJson('/api/agente/enrolar', ['id_cliente' => $c->id_cliente, 'dedo' => 'indice', 'template' => 'abc'],
            ['Authorization' => 'Bearer t'])->assertForbidden();
    }

    public function test_cambiar_la_contrasena_revoca_los_tokens_y_queda_en_bitacora(): void
    {
        $u = $this->cliente()->user;
        $u->createToken('api');

        $u->update(['password' => Hash::make('OtraClave123')]);

        $this->assertSame(0, $u->tokens()->count());
        $this->assertDatabaseHas('activity_log', ['event' => 'password', 'subject_id' => $u->id]);
    }

    public function test_el_acceso_del_personal_queda_registrado_y_la_bitacora_abre(): void
    {
        $admin = $this->usuario('Administrador', ['password' => Hash::make('ClaveBuena123')]);

        $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'ClaveBuena123'])->assertOk();

        $this->assertDatabaseHas('activity_log', ['event' => 'login', 'causer_id' => $admin->id]);
        $this->actingAs($admin)->get('/bitacora')->assertOk()->assertSee('inició sesión como');
    }

    private function jpegConCarga(string $nombre, string $carga): UploadedFile
    {
        $base = UploadedFile::fake()->image('a.jpg', 10, 10);
        $ruta = tempnam(sys_get_temp_dir(), 'aud');
        file_put_contents($ruta, file_get_contents($base->getPathname()) . $carga);

        return new UploadedFile($ruta, $nombre, 'image/jpeg', null, true);
    }
}
