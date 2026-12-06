<?php

namespace Tests\Feature\Security;

use App\Models\Huella;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/** FIX 20: la descarga de huellas se limita a la sede y queda registrada. */
class AgenteSincronizacionTest extends TestCase
{
    use EscenarioBiometria, RefreshDatabase;

    public function test_cada_sincronizacion_registra_quien_cuando_y_cuantas_sin_plantillas(): void
    {
        $a = $this->sede('Sede A');
        $b = $this->sede('Sede B');
        $token = $this->token($a);
        $propio = $this->socio($a);
        $ajeno = $this->socio($b);
        Huella::create(['id_cliente' => $propio->id_cliente, 'dedo' => 'indice', 'template' => 'SECRETO-1']);
        Huella::create(['id_cliente' => $propio->id_cliente, 'dedo' => 'pulgar', 'template' => 'SECRETO-2']);
        Huella::create(['id_cliente' => $ajeno->id_cliente, 'dedo' => 'indice', 'template' => 'SECRETO-3']);

        $this->getJson('/api/agente/sincronizar', $this->bearer())->assertOk()->assertDontSee('SECRETO-3');
        $this->getJson('/api/agente/sincronizar', $this->bearer())->assertOk();

        $registros = Activity::where('event', 'sincronizacion_huellas')->get();
        $this->assertCount(2, $registros);
        $this->assertSame($token->getMorphClass(), $registros[0]->causer_type);
        $this->assertSame($token->id, (int) $registros[0]->causer_id);
        $this->assertNotNull($registros[0]->created_at);
        $this->assertSame(2, $registros[0]->properties['attributes']['cantidad_huellas']);
        $this->assertSame(1, $registros[0]->properties['attributes']['cantidad_clientes']);
        $this->assertStringNotContainsString('SECRETO', $registros->toJson());

        $this->actingAs($this->usuario('Administrador'))->get(route('bitacora.index'))
            ->assertOk()->assertSee('descargó huellas con el token del agente', false)->assertSee('Huellas descargadas');
    }

    /** Agente con un socio y una huella, ya con su primera descarga completa hecha. */
    private function agenteSincronizado(): array
    {
        $sede = $this->sede();
        $token = $this->token($sede);
        $socio = $this->socio($sede);
        $huella = Huella::create(['id_cliente' => $socio->id_cliente, 'dedo' => 'indice', 'template' => 'SECRETO-1']);
        $this->travel(1)->minutes();
        $marca = $this->sincronizar()->assertOk()->assertJsonPath('tipo', 'completa')->json('marca');
        $this->travel(5)->minutes();

        return [$token, $socio, $huella, $marca];
    }

    private function sincronizar(?string $desde = null)
    {
        return $this->getJson('/api/agente/sincronizar'.($desde === null ? '' : "?desde={$desde}"), $this->bearer());
    }

    private function registros(): int
    {
        return Activity::where('event', 'sincronizacion_huellas')->count();
    }

    public function test_sin_cambios_la_incremental_viene_vacia_y_no_se_registra(): void
    {
        [, , $huella, $marca] = $this->agenteSincronizado();

        for ($i = 0; $i < 10; $i++) {
            $r = $this->sincronizar($marca)->assertOk()->assertJsonPath('tipo', 'incremental')
                ->assertJsonPath('data', [])->assertJsonPath('ids_vigentes', [$huella->id]);
            $marca = $r->json('marca');
            $this->travel(5)->minutes();
        }

        $this->assertSame(1, $this->registros()); // solo la completa inicial
    }

    public function test_la_incremental_trae_solo_lo_creado_o_modificado_y_se_registra(): void
    {
        [, $socio, $huella, $marca] = $this->agenteSincronizado();
        $nueva = Huella::create(['id_cliente' => $socio->id_cliente, 'dedo' => 'pulgar', 'template' => 'SECRETO-2']);
        $this->travel(1)->minutes(); // fuera del solape de 5 s de la siguiente consulta

        $r = $this->sincronizar($marca)->assertOk()->assertDontSee('SECRETO-1');
        $this->assertSame([$nueva->id], collect($r->json('data.0.huellas'))->pluck('id')->all());

        $this->travel(5)->minutes();
        $huella->update(['template' => 'REEMPLAZADA']);
        $this->sincronizar($r->json('marca'))->assertOk()->assertSee('REEMPLAZADA')->assertDontSee('SECRETO-2');

        $this->assertSame(3, $this->registros());
        $this->assertSame('incremental', Activity::latest('id')->first()->properties['attributes']['tipo_descarga']);
    }

    public function test_un_borrado_o_una_baja_desaparecen_de_ids_vigentes_y_la_reactivacion_la_devuelve(): void
    {
        [, $socio, $huella, $marca] = $this->agenteSincronizado();

        $socio->update(['estado' => 'inactivo']);
        $r = $this->sincronizar($marca)->assertJsonPath('ids_vigentes', [])->assertJsonPath('data', []);

        $this->travel(5)->minutes();
        $socio->update(['estado' => 'activo']);
        $r = $this->sincronizar($r->json('marca'))->assertJsonPath('ids_vigentes', [$huella->id]);
        $this->assertSame($huella->id, $r->json('data.0.huellas.0.id'));

        $this->travel(5)->minutes();
        $huella->forceDelete();
        $this->sincronizar($r->json('marca'))->assertJsonPath('ids_vigentes', []);
    }

    public function test_la_descarga_completa_se_limita_por_dia_y_se_registran_todas(): void
    {
        [, , , $marca] = $this->agenteSincronizado();
        $this->sincronizar()->assertOk();
        $this->sincronizar()->assertOk();

        $r = $this->sincronizar()->assertStatus(429)->assertJsonPath('codigo', 'limite_descargas_completas')
            ->assertDontSee('SECRETO');
        $this->assertGreaterThan(0, (int) $r->headers->get('Retry-After'));
        $this->assertSame(3, $this->registros());

        // La incremental legítima sigue funcionando con el cupo agotado.
        $ultima = Activity::latest('id')->first()->created_at->utc()->format('Y-m-d\TH:i:s\Z');
        $this->sincronizar($ultima)->assertOk()->assertJsonPath('tipo', 'incremental');

        $this->travel(1)->days();
        $this->sincronizar()->assertOk()->assertJsonPath('tipo', 'completa');
    }

    public function test_una_marca_antigua_no_sirve_para_saltarse_el_limite(): void
    {
        [, , , $marca] = $this->agenteSincronizado();
        $this->sincronizar($marca)->assertJsonPath('tipo', 'incremental');

        $this->sincronizar('1970-01-01T00:00:00Z')->assertOk()->assertJsonPath('tipo', 'completa');
        $this->sincronizar('2000-01-01T00:00:00Z')->assertOk()->assertJsonPath('tipo', 'completa');
        $this->sincronizar('1970-01-01T00:00:00Z')->assertStatus(429);
    }

    public function test_sin_descarga_previa_cualquier_marca_cuenta_como_completa(): void
    {
        $this->token($this->sede());

        $this->sincronizar(now()->utc()->format('Y-m-d\TH:i:s\Z'))->assertOk()->assertJsonPath('tipo', 'completa');
    }

    public function test_repetir_la_marca_anterior_tras_perder_una_respuesta_sigue_siendo_incremental(): void
    {
        [, , , $marca] = $this->agenteSincronizado();

        $this->sincronizar($marca)->assertJsonPath('tipo', 'incremental');
        $this->travel(5)->minutes();
        $this->sincronizar($marca)->assertJsonPath('tipo', 'incremental');
    }

    public function test_una_marca_futura_o_ilegible_se_rechaza(): void
    {
        $this->token($this->sede());

        $this->sincronizar(now()->addDay()->utc()->format('Y-m-d\TH:i:s\Z'))->assertStatus(422)->assertJsonPath('codigo', 'marca_invalida');
        $this->sincronizar('ayer-a-la-tarde')->assertStatus(422);
    }

    public function test_regenerar_el_token_reinicia_el_cupo(): void
    {
        [$token] = $this->agenteSincronizado();

        $nuevo = $token->fresh()->regenerar();

        $this->assertSame(0, $token->fresh()->descargasCompletasDeHoy());
        $this->getJson('/api/agente/sincronizar', $this->bearer($nuevo))->assertOk();
    }

    public function test_un_token_rechazado_no_descarga_nada(): void
    {
        $this->token($this->sede());
        $this->travel(91)->days();

        $this->getJson('/api/agente/sincronizar', $this->bearer())->assertStatus(401);

        $this->assertSame(0, Activity::where('event', 'sincronizacion_huellas')->count());
    }
}
