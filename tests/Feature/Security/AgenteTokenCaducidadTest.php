<?php

namespace Tests\Feature\Security;

use App\Models\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/** FIX 17: el token del agente biométrico caduca. */
class AgenteTokenCaducidadTest extends TestCase
{
    use EscenarioBiometria, RefreshDatabase;

    public function test_un_token_nuevo_nace_con_90_dias_de_vigencia(): void
    {
        $token = $this->token($this->sede());

        $this->assertEqualsWithDelta(90, now()->diffInDays($token->expira_en), 0.01);
        $this->getJson('/api/agente/clientes', $this->bearer())->assertOk();
    }

    public function test_un_token_vencido_se_rechaza_con_mensaje_claro(): void
    {
        $token = $this->token($this->sede());
        $this->travel(91)->days();

        $this->getJson('/api/agente/sincronizar', $this->bearer())
            ->assertStatus(401)
            ->assertJsonPath('codigo', 'token_vencido')
            ->assertSee('venci', false);
        $this->assertNull($token->fresh()->ultimo_uso);
    }

    public function test_un_token_sin_fecha_se_trata_como_vencido(): void
    {
        $token = $this->token($this->sede());
        DB::table('agent_tokens')->where('id', $token->id)->update(['expira_en' => null]);

        $this->getJson('/api/agente/clientes', $this->bearer())->assertStatus(401)->assertJsonPath('codigo', 'token_vencido');
    }

    public function test_la_migracion_da_90_dias_a_los_tokens_existentes(): void
    {
        $token = $this->token($this->sede());
        $migracion = require database_path('migrations/2026_12_05_000001_add_expira_en_to_agent_tokens_table.php');
        $migracion->down();

        $migracion->up();

        $this->assertEqualsWithDelta(90, now()->diffInDays($token->fresh()->expira_en), 0.01);
    }

    public function test_renovar_revive_el_mismo_token_y_queda_en_bitacora(): void
    {
        $token = $this->token($this->sede());
        $this->travel(100)->days();

        $this->comoAdmin()->post(route('agent_tokens.renovar', $token))->assertRedirect(route('agent_tokens.index'));

        $this->getJson('/api/agente/clientes', $this->bearer())->assertOk();
        $this->assertDatabaseHas('activity_log', ['event' => 'token_renovado', 'subject_id' => $token->id]);
    }

    public function test_regenerar_anula_el_anterior_y_muestra_el_nuevo_una_sola_vez(): void
    {
        $token = $this->token($this->sede());

        $respuesta = $this->comoAdmin()->post(route('agent_tokens.regenerar', $token))->assertOk();
        $nuevo = $respuesta->viewData('tokenPlano');

        $respuesta->assertSee($nuevo);
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        $this->getJson('/api/agente/clientes', $this->bearer())->assertStatus(401);
        $this->getJson('/api/agente/clientes', $this->bearer($nuevo))->assertOk();
        $this->get(route('agent_tokens.index'))->assertOk()->assertDontSee($nuevo);

        $bitacora = DB::table('activity_log')->pluck('properties')->implode(' ');
        $this->assertStringNotContainsString($nuevo, $bitacora);
        $this->assertStringNotContainsString(hash('sha256', $nuevo), $bitacora);
    }

    public function test_el_panel_muestra_la_caducidad_y_pide_confirmar_la_contrasena(): void
    {
        $token = $this->token($this->sede());

        $this->actingAs($this->usuario('Administrador'))->flushSession()->get(route('agent_tokens.index'))->assertRedirect(route('password.confirm'));
        $this->comoAdmin()->get(route('agent_tokens.index'))->assertOk()->assertSee($token->expira_en->format('d/m/Y H:i'));
        $this->get(route('bitacora.index'))->assertOk();
    }

    public function test_solo_el_administrador_gestiona_tokens(): void
    {
        $token = $this->token($this->sede());

        foreach (['Recepcionista', 'Entrenador', 'Cliente'] as $rol) {
            $this->actingAs($this->usuario($rol))
                ->post(route('agent_tokens.regenerar', $token))->assertForbidden();
        }
        $this->assertSame(hash('sha256', 'token-prueba'), AgentToken::find($token->id)->token);
    }
}
