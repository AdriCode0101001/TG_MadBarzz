<?php

namespace Tests\Feature\Security;

use App\Models\Cliente;
use App\Models\Membresia;
use App\Models\MembresiaCliente;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WhatsAppCloudChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RevisionMedioBajoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'rol_id' => Rol::firstOrCreate(['nombre' => 'Administrador'])->id,
        ]);
    }

    public function test_filament_estadisticas_incluye_cabeceras_de_seguridad(): void
    {
        $this->actingAs($this->admin())
            ->get('/estadisticas')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_membresia_soft_deleted_no_aparece_en_la_relacion_del_cliente(): void
    {
        $user = User::factory()->create(['rol_id' => Rol::firstOrCreate(['nombre' => 'Cliente'])->id]);
        $persona = Persona::factory()->create();
        $cliente = Cliente::create([
            'id_persona' => $persona->id_persona,
            'id_usuario' => $user->id,
            'estado' => 'activo',
            'dias_asistidos' => 0,
        ]);
        $membresia = Membresia::create(['tipo_membresia' => 'Mensual', 'precio' => 100]);
        $mc = MembresiaCliente::create([
            'id_cliente' => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'fecha_inicio' => now()->toDateString(),
            'fecha_fin' => now()->addMonth()->toDateString(),
            'precio_final' => 100,
            'estado' => 'activa',
        ]);
        $mc->delete();

        $this->assertCount(0, $cliente->fresh()->membresias);
    }

    public function test_roles_del_sistema_no_se_renombran_ni_se_borran(): void
    {
        $admin = $this->admin();
        $rol = Rol::firstOrCreate(['nombre' => 'Recepcionista']);

        $this->actingAs($admin)
            ->put('/roles/'.$rol->id, ['nombre' => 'Otro'])
            ->assertRedirect();

        $this->assertSame('Recepcionista', $rol->fresh()->nombre);

        $this->actingAs($admin)
            ->delete('/roles/'.$rol->id)
            ->assertRedirect();

        $this->assertNull($rol->fresh()->deleted_at);
    }

    public function test_reporte_pdf_ignora_filtro_y_mes_invalidos(): void
    {
        $this->actingAs($this->admin())
            ->get('/reportes/clientes-estado/pdf?filtro=../../etc')
            ->assertOk();

        $this->actingAs($this->admin())
            ->get('/reportes/clientes-nuevos/pdf?mes=99&anio=abcd')
            ->assertOk();
    }

    public function test_no_se_borra_el_pago_inicial_si_existe_el_del_saldo(): void
    {
        $admin = $this->admin();
        $persona = Persona::factory()->create();
        $user = User::factory()->create(['rol_id' => Rol::firstOrCreate(['nombre' => 'Cliente'])->id]);
        $cliente = Cliente::create([
            'id_persona' => $persona->id_persona,
            'id_usuario' => $user->id,
            'estado' => 'activo',
            'dias_asistidos' => 0,
        ]);
        $membresia = Membresia::create(['tipo_membresia' => 'Mensual', 'precio' => 150]);
        $mc = MembresiaCliente::create([
            'id_cliente' => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'fecha_inicio' => now()->toDateString(),
            'fecha_fin' => now()->addMonth()->toDateString(),
            'precio_final' => 150,
            'estado' => 'activa',
            'saldo_pendiente' => 0,
            'fecha_limite_saldo' => now()->addDays(10)->toDateString(),
        ]);
        $inicial = Pago::create([
            'id_cliente' => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'id_membresia_cliente' => $mc->id,
            'monto' => 70,
            'fecha_pago' => now()->toDateString(),
            'metodo_pago' => 'efectivo',
        ]);
        Pago::create([
            'id_cliente' => $cliente->id_cliente,
            'id_membresia' => $membresia->id_membresia,
            'id_membresia_cliente' => $mc->id,
            'monto' => 80,
            'fecha_pago' => now()->toDateString(),
            'metodo_pago' => 'efectivo',
        ]);

        $this->actingAs($admin)
            ->from('/pagos')
            ->delete('/pagos/'.$inicial->id_pago)
            ->assertRedirect('/pagos')
            ->assertSessionHas('error');

        $this->assertNull($inicial->fresh()->deleted_at);
        $this->assertSame(2, Pago::count());
    }

    public function test_telegram_escapa_html_y_whatsapp_respeta_prefijo_internacional(): void
    {
        config([
            'services.telegram.bot_token' => 'token',
            'services.whatsapp_cloud.phone_number_id' => '123',
            'services.whatsapp_cloud.token' => 'tok',
        ]);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => '1']]], 200),
        ]);

        $this->assertTrue((new TelegramChannel)->enviar('1', 'Hola <b>x</b> & y'));
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && $request['text'] === 'Hola &lt;b&gt;x&lt;/b&gt; &amp; y';
        });

        $this->assertTrue((new WhatsAppCloudChannel)->enviar('+5491112345678', 'hola'));
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'graph.facebook.com')
                && ($request['to'] ?? null) === '5491112345678';
        });
    }

    public function test_factory_de_personas_genera_telefonos_unicos(): void
    {
        $telefonos = Persona::factory()->count(25)->create()->pluck('telefono');

        $this->assertCount(25, $telefonos->unique());
    }

    public function test_alta_de_cliente_rechaza_nombre_mas_largo_que_la_columna(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/clientes', [
            'nombre_completo' => str_repeat('A', 101),
            'apellido_paterno' => 'Perez',
            'apellido_materno' => 'Lopez',
            'ci' => '1234567',
            'telefono' => '71234567',
            'codigo_pais' => '+591',
            'genero' => 'masculino',
            'fecha_nacimiento' => '1990-01-01',
            'email' => 'largo@example.com',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
            'estado' => 'activo',
        ])->assertSessionHasErrors('nombre_completo');
    }
}
