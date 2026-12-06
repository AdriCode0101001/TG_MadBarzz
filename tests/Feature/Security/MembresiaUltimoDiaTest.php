<?php

namespace Tests\Feature\Security;

use App\Models\Cliente;
use App\Models\Huella;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/**
 * FIX B3 — el último día de vigencia cuenta completo (comparación por fecha, no por
 * fecha y hora) y el agente recibe el MISMO criterio que usa la asistencia (FIX B2).
 */
class MembresiaUltimoDiaTest extends TestCase
{
    use EscenarioBiometria;
    use RefreshDatabase;

    private function membresia(Cliente $c, string $fin, string $estado = 'activa'): void
    {
        $m = DB::table('membresias')->insertGetId(['tipo_membresia' => 'Mensual', 'precio' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('membresia_cliente')->insert([
            'id_cliente' => $c->id_cliente, 'id_membresia' => $m, 'fecha_inicio' => now()->subDays(20)->toDateString(),
            'fecha_fin' => $fin, 'descuento' => 0, 'precio_final' => 100, 'estado' => $estado, 'saldo_pendiente' => 0,
            'id_sede' => $c->id_sede, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_estado_para_el_agente_por_caso(): void
    {
        $sede = $this->sede();
        $caso = fn (?string $fin, string $estado = 'activa') => tap($this->socio($sede), fn ($c) => $fin ? $this->membresia($c, $fin, $estado) : null);

        $this->assertSame('al_dia', $caso(now()->toDateString())->estadoMembresiaParaAgente());       // vence HOY
        $this->assertSame('al_dia', $caso(now()->addDays(9)->toDateString())->estadoMembresiaParaAgente());
        $this->assertSame('vencida', $caso(now()->subDay()->toDateString())->estadoMembresiaParaAgente());
        $this->assertSame('sin_membresia', $caso(null)->estadoMembresiaParaAgente());
        $this->assertSame('sin_membresia', $caso(now()->addDays(5)->toDateString(), 'pendiente')->estadoMembresiaParaAgente());
    }

    public function test_la_api_del_agente_manda_el_estado_en_listado_y_en_sincronizacion(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $hoy = $this->socio($sede);
        $this->membresia($hoy, now()->toDateString());
        $pendiente = $this->socio($sede);
        $this->membresia($pendiente, now()->addDays(5)->toDateString(), 'pendiente');
        foreach ([$hoy, $pendiente] as $c) {
            Huella::create(['id_cliente' => $c->id_cliente, 'dedo' => 'indice_derecho', 'template' => 'AAAA']);
        }

        $lista = collect($this->getJson('/api/agente/clientes', $this->bearer())->assertOk()->json('data'))->keyBy('id_cliente');
        $this->assertSame('al_dia', $lista[$hoy->id_cliente]['estado_membresia']);
        $this->assertTrue($lista[$hoy->id_cliente]['membresia_activa']);
        $this->assertSame('sin_membresia', $lista[$pendiente->id_cliente]['estado_membresia']);

        $sync = collect($this->getJson('/api/agente/sincronizar', $this->bearer())->assertOk()->json('data'))->keyBy('id_cliente');
        $this->assertSame('al_dia', $sync[$hoy->id_cliente]['estado_membresia']);
        $this->assertSame('sin_membresia', $sync[$pendiente->id_cliente]['estado_membresia']);
    }

    public function test_ficha_portal_y_api_cliente_reconocen_la_membresia_que_vence_hoy(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->membresia($socio, now()->toDateString());

        $this->actingAs($this->usuario('Administrador'));
        $this->get(route('clientes.show', $socio->id_cliente))->assertOk()->assertViewHas('membresia', fn ($m) => $m !== null);

        $this->assertSame(1, Cliente::withoutGlobalScopes()->whereKey($socio->id_cliente)->whereHas('membresiaActual')->count());
    }
}
