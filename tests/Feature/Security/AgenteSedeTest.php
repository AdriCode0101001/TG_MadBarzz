<?php

namespace Tests\Feature\Security;

use App\Models\Huella;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/** FIX 18: el token de una sede no opera sobre clientes de otra. */
class AgenteSedeTest extends TestCase
{
    use EscenarioBiometria, RefreshDatabase;

    /** Agente de la sede A; un socio de A y otro de B, ambos sin filas en cliente_sede. */
    private function dosSedes(): array
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $this->token($a);
        $propio = $this->socio($a);
        $ajeno = $this->socio($b);
        foreach ([$propio, $ajeno] as $i => $c) {
            Huella::create(['id_cliente' => $c->id_cliente, 'dedo' => 'indice', 'template' => "plantilla-{$i}"]);
        }

        return [$a, $b, $propio, $ajeno];
    }

    public function test_no_enrola_ni_reemplaza_la_huella_de_un_cliente_de_otra_sede(): void
    {
        [, , , $ajeno] = $this->dosSedes();

        $this->postJson('/api/agente/enrolar', ['id_cliente' => $ajeno->id_cliente, 'dedo' => 'indice', 'template' => 'robada'], $this->bearer())
            ->assertForbidden()->assertJsonPath('codigo', 'sede_no_autorizada');

        $this->assertSame('plantilla-1', Huella::where('id_cliente', $ajeno->id_cliente)->first()->template);
    }

    public function test_sincronizar_y_listar_solo_incluyen_la_sede_del_token(): void
    {
        [, , $propio] = $this->dosSedes();

        foreach (['/api/agente/sincronizar', '/api/agente/clientes'] as $url) {
            $ids = collect($this->getJson($url, $this->bearer())->assertOk()->json('data'))->pluck('id_cliente')->all();
            $this->assertSame([$propio->id_cliente], $ids, $url);
        }
    }

    public function test_no_registra_asistencia_de_un_cliente_de_otra_sede(): void
    {
        [$a, , , $ajeno] = $this->dosSedes();

        $this->postJson('/api/agente/asistencia', ['id_cliente' => $ajeno->id_cliente, 'id_sede' => $a->id_sede, 'fecha_hora' => now()->toDateTimeString()], $this->bearer())
            ->assertForbidden()->assertJsonPath('codigo', 'sede_no_autorizada');

        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_un_cliente_con_la_sede_asignada_explicitamente_si_es_accesible(): void
    {
        [$a, $b, $propio, $ajeno] = $this->dosSedes();
        $ajeno->sedes()->attach([$a->id_sede, $b->id_sede]);

        $ids = collect($this->getJson('/api/agente/sincronizar', $this->bearer())->json('data'))->pluck('id_cliente')->sort()->values()->all();

        $this->assertSame([$propio->id_cliente, $ajeno->id_cliente], $ids);
    }

    public function test_si_la_lista_de_sedes_no_incluye_la_del_agente_queda_fuera_aunque_sea_su_sede_base(): void
    {
        [, $b, $propio] = $this->dosSedes();
        $propio->sedes()->attach($b->id_sede);

        $this->assertSame([], $this->getJson('/api/agente/sincronizar', $this->bearer())->json('data'));
    }

    public function test_estado_informa_la_sede_del_token_y_su_caducidad_sin_gastar_cupo(): void
    {
        $a = $this->sede('Sede A');
        $this->sede('Sede B');
        $token = $this->token($a);

        $this->getJson('/api/agente/estado', $this->bearer())->assertOk()
            ->assertJsonPath('id_sede', $a->id_sede)->assertJsonPath('sede', 'Sede A')
            ->assertJsonPath('dias_restantes', 89)
            ->assertJsonPath('agente', $token->nombre);

        $this->assertSame(0, $token->fresh()->descargasCompletasDeHoy());
        $this->getJson('/api/agente/estado')->assertStatus(401);
    }
}
