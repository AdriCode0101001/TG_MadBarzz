<?php

namespace Tests\Feature\Security;

use App\Filament\Widgets\EstadisticasGenerales;
use App\Filament\Widgets\IngresosPorTipoMembresiaChart;
use App\Models\Cliente;
use App\Models\Descuento;
use App\Models\Membresia;
use App\Models\Pago;
use App\Models\PushSubscription;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Policies\ClientePolicy;
use App\Policies\PagoPolicy;
use App\Support\RespaldoCifrado;
use App\View\Composers\SuperadminFooterComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Hallazgos Crítico/Alto de la revisión: cada caso cubre un arreglo concreto.
 */
class RevisionCriticaAltaTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    private function usuario(string $rol, ?int $idSede = 1): User
    {
        return User::factory()->create([
            'rol_id'  => Rol::firstOrCreate(['nombre' => $rol])->id,
            'id_sede' => $idSede,
        ]);
    }

    private function crearClienteEnSede(int $idSede): Cliente
    {
        self::$seq++;
        $s = self::$seq;

        $user = User::factory()->create([
            'rol_id'  => Rol::firstOrCreate(['nombre' => 'Cliente'])->id,
            'id_sede' => $idSede,
        ]);

        $personaId = DB::table('personas')->insertGetId([
            'nombre_completo'  => "Sede {$s}",
            'apellido_paterno' => 'Test',
            'apellido_materno' => 'Pago',
            'ci'               => "CIREV{$s}",
            'telefono'         => '+59176'.str_pad((string) $s, 6, '0', STR_PAD_LEFT),
            'genero'           => 'masculino',
            'fecha_nacimiento' => '1990-01-01',
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        return Cliente::withoutGlobalScopes()->create([
            'id_persona'     => $personaId,
            'id_usuario'     => $user->id,
            'estado'         => 'activo',
            'dias_asistidos' => 0,
            'id_sede'        => $idSede,
        ]);
    }

    public function test_backup_run_falla_si_falta_la_password_del_archivo(): void
    {
        config(['backup.backup.password' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BACKUP_ARCHIVE_PASSWORD');

        (new \App\Listeners\ExigirCifradoDeRespaldo)->handle(
            new \Illuminate\Console\Events\CommandStarting('backup:run', new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput)
        );
    }

    public function test_respaldo_cifrado_acepta_password_no_vacia(): void
    {
        config(['backup.backup.password' => 'clave-fuerte-de-prueba']);

        $this->assertTrue(RespaldoCifrado::passwordConfigurada());
        RespaldoCifrado::exigirPassword();
    }

    public function test_htaccess_raiz_niega_archivos_sensibles_y_redirige_a_public(): void
    {
        $htaccess = file_get_contents(base_path('.htaccess'));

        $this->assertStringContainsString('public/$1', $htaccess);
        $this->assertStringContainsString('generate_vapid', $htaccess);
        $this->assertStringContainsString('composer', $htaccess);
        $this->assertStringContainsString('sql', $htaccess);
        $this->assertStringContainsString('artisan', $htaccess);
        $this->assertStringContainsString('RewriteRule (^|/)\\. - [F,L]', $htaccess);
    }

    public function test_comando_vapid_generar_imprime_el_par_de_claves(): void
    {
        $this->artisan('vapid:generar')
            ->expectsOutputToContain('VAPID_PUBLIC_KEY=')
            ->expectsOutputToContain('VAPID_PRIVATE_KEY=')
            ->assertSuccessful();
    }

    public function test_recepcionista_no_puede_cobrar_cliente_de_otra_sede(): void
    {
        Sede::firstOrCreate(['id_sede' => 1], ['nombre' => 'Sede 1', 'activo' => true]);
        $sede2 = Sede::create(['nombre' => 'Sede 2', 'activo' => true]);

        $recepcionista = $this->usuario('Recepcionista', 1);
        $clienteOtraSede = $this->crearClienteEnSede($sede2->id_sede);
        $membresia = Membresia::create(['tipo_membresia' => 'Mensual', 'precio' => 150]);
        $descuento = Descuento::where('nombre', 'Sin descuento')->firstOrFail();

        $this->actingAs($recepcionista)
            ->post('/pagos', [
                'id_cliente'   => $clienteOtraSede->id_cliente,
                'id_membresia' => $membresia->id_membresia,
                'id_descuento' => $descuento->id,
                'metodo_pago'  => 'efectivo',
            ])
            ->assertSessionHasErrors('id_cliente');

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('membresia_cliente', 0);
    }

    public function test_administrador_si_puede_cobrar_cliente_de_otra_sede(): void
    {
        Sede::firstOrCreate(['id_sede' => 1], ['nombre' => 'Sede 1', 'activo' => true]);
        $sede2 = Sede::create(['nombre' => 'Sede 2', 'activo' => true]);

        $admin = $this->usuario('Administrador', 1);
        $clienteOtraSede = $this->crearClienteEnSede($sede2->id_sede);
        $membresia = Membresia::create(['tipo_membresia' => 'Mensual', 'precio' => 150]);
        $descuento = Descuento::where('nombre', 'Sin descuento')->firstOrFail();

        $this->actingAs($admin)
            ->post('/pagos', [
                'id_cliente'   => $clienteOtraSede->id_cliente,
                'id_membresia' => $membresia->id_membresia,
                'id_descuento' => $descuento->id,
                'metodo_pago'  => 'efectivo',
            ])
            ->assertRedirect(route('pagos.index'));

        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_policies_respetan_los_permisos_actuales_de_las_rutas(): void
    {
        $entrenador = $this->usuario('Entrenador');
        $recepcionista = $this->usuario('Recepcionista');
        $admin = $this->usuario('Administrador');
        $clienteUser = $this->usuario('Cliente');
        $cliente = $this->crearClienteEnSede(1);

        $clientePolicy = new ClientePolicy;
        $pagoPolicy = new PagoPolicy;

        $this->assertTrue($clientePolicy->create($entrenador));
        $this->assertTrue($clientePolicy->viewAny($entrenador));
        $this->assertFalse($clientePolicy->delete($entrenador, $cliente));
        $this->assertTrue($clientePolicy->delete($recepcionista, $cliente));
        $this->assertTrue($pagoPolicy->create($entrenador));
        $this->assertFalse($pagoPolicy->delete($entrenador, new Pago));
        $this->assertTrue($pagoPolicy->delete($recepcionista, new Pago));
        $this->assertTrue($pagoPolicy->create($admin));
        $this->assertFalse($clientePolicy->viewAny($clienteUser));
    }

    public function test_entrenador_puede_abrir_alta_de_cliente_y_recepcionista_puede_borrar(): void
    {
        $entrenador = $this->usuario('Entrenador');
        $recepcionista = $this->usuario('Recepcionista');
        $cliente = $this->crearClienteEnSede(1);

        $this->actingAs($entrenador)->get('/clientes/create')->assertOk();
        $this->actingAs($entrenador)->delete(route('clientes.destroy', $cliente))->assertForbidden();

        $this->actingAs($recepcionista)
            ->delete(route('clientes.destroy', $cliente))
            ->assertRedirect(route('clientes.index'));

        $this->assertSoftDeleted('clientes', ['id_cliente' => $cliente->id_cliente]);
    }

    public function test_widgets_de_filament_excluyen_pagos_anulados(): void
    {
        $sede = Sede::create(['nombre' => 'Sede Stats', 'activo' => true]);
        $admin = $this->usuario('Administrador', $sede->id_sede);
        $cliente = $this->crearClienteEnSede($sede->id_sede);
        $membresia = Membresia::create(['tipo_membresia' => 'Mensual', 'precio' => 200]);

        $vivo = Pago::create([
            'id_cliente'   => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'monto'        => 200,
            'fecha_pago'   => now()->toDateString(),
            'metodo_pago'  => 'efectivo',
            'id_sede'      => $sede->id_sede,
        ]);
        $anulado = Pago::create([
            'id_cliente'   => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'monto'        => 999,
            'fecha_pago'   => now()->toDateString(),
            'metodo_pago'  => 'efectivo',
            'id_sede'      => $sede->id_sede,
        ]);
        $anulado->delete();

        $this->actingAs($admin);

        $statsWidget = Livewire::test(EstadisticasGenerales::class)->instance();
        $metodo = new \ReflectionMethod($statsWidget, 'getStats');
        $metodo->setAccessible(true);
        $stats = $metodo->invoke($statsWidget);

        $this->assertSame('Bs 200,00', $stats[1]->getValue());
        $this->assertSame('Bs 200,00', $stats[2]->getValue());

        $chart = Livewire::test(IngresosPorTipoMembresiaChart::class)->instance();
        $getData = new \ReflectionMethod($chart, 'getData');
        $getData->setAccessible(true);
        $data = $getData->invoke($chart);

        $this->assertEquals([200.0], $data['datasets'][0]['data']);
        $this->assertNotNull($vivo->id_pago);
    }

    public function test_el_composer_del_superadmin_solo_corre_en_el_footer(): void
    {
        $provider = file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringNotContainsString("view()->composer('*'", $provider);
        $this->assertStringContainsString("view()->composer('partials.gymon-footer'", $provider);

        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get('/login')->assertOk();

        $consultasAdmin = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains(strtolower($q['query']), 'administradores'));

        $this->assertCount(0, $consultasAdmin);

        DB::flushQueryLog();
        $this->get('/')->assertOk();
        $primera = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains(strtolower($q['query']), 'administradores'))
            ->count();
        $this->assertGreaterThan(0, $primera);

        DB::flushQueryLog();
        $this->get('/')->assertOk();
        $segunda = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains(strtolower($q['query']), 'administradores'))
            ->count();
        $this->assertSame(0, $segunda);
        $this->assertTrue(Cache::has(SuperadminFooterComposer::CACHE_KEY));
    }

    public function test_service_worker_no_cachea_paginas_autenticadas_ni_intercepta_post(): void
    {
        $sw = file_get_contents(public_path('serviceworker.js'));

        $this->assertStringContainsString("event.request.method !== 'GET'", $sw);
        $this->assertStringNotContainsString('/dashboard/cliente', explode('self.addEventListener(\'push\'', $sw)[0]);
        $this->assertStringNotContainsString("'/mis-pagos'", $sw);
        $this->assertStringNotContainsString("'/mis-asistencias'", $sw);
        $this->assertStringContainsString("url.pathname === '/logout'", $sw);
        $this->assertStringContainsString('limpiarCaches', $sw);
        $this->assertStringContainsString("type: 'LOGOUT'", file_get_contents(resource_path('views/partials/limpiar-cache-logout.blade.php')));
    }

    public function test_baja_de_cliente_borra_push_y_tokens(): void
    {
        $admin = $this->usuario('Administrador');
        $cliente = $this->crearClienteEnSede(1);

        PushSubscription::create([
            'id_cliente' => $cliente->id_cliente,
            'endpoint'   => 'https://fcm.googleapis.com/fcm/send/baja-cliente',
            'p256dh'     => 'p256dh-de-prueba',
            'auth'       => 'auth-de-prueba',
        ]);
        $cliente->user->createToken('movil');

        $this->actingAs($admin)
            ->delete(route('clientes.destroy', $cliente))
            ->assertRedirect(route('clientes.index'));

        $this->assertDatabaseMissing('push_subscriptions', ['id_cliente' => $cliente->id_cliente]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id'   => $cliente->id_usuario,
            'tokenable_type' => User::class,
        ]);
    }

    public function test_env_example_documenta_turnstile_y_password_de_backup(): void
    {
        $ejemplo = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('TURNSTILE_SITE_KEY=', $ejemplo);
        $this->assertStringContainsString('TURNSTILE_SECRET_KEY=', $ejemplo);
        $this->assertStringContainsString('BACKUP_ARCHIVE_PASSWORD=', $ejemplo);
        $this->assertStringContainsString('vapid:generar', $ejemplo);
    }
}
