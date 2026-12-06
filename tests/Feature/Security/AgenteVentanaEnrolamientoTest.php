<?php

namespace Tests\Feature\Security;

use App\Models\Huella;
use App\Models\VentanaEnrolamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/** FIX 19: sin autorización reciente del personal no se graba ni reemplaza una huella. */
class AgenteVentanaEnrolamientoTest extends TestCase
{
    use EscenarioBiometria, RefreshDatabase;

    private function enrolar(int $idCliente, string $plantilla)
    {
        return $this->postJson('/api/agente/enrolar', ['id_cliente' => $idCliente, 'dedo' => 'indice', 'template' => $plantilla], $this->bearer());
    }

    public function test_sin_ventana_no_se_graba_ni_se_reemplaza(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $c = $this->socio($sede);
        Huella::create(['id_cliente' => $c->id_cliente, 'dedo' => 'indice', 'template' => 'original']);

        $this->enrolar($c->id_cliente, 'suplantada')->assertForbidden()->assertJsonPath('codigo', 'sin_ventana_enrolamiento');

        $this->assertSame('original', Huella::first()->template);
    }

    public function test_la_recepcionista_abre_la_ventana_y_el_agente_puede_grabar_y_reemplazar(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $c = $this->socio($sede);
        $recep = $this->usuario('Recepcionista', $sede);

        $this->actingAs($recep)->post(route('clientes.enrolamiento.abrir', $c))->assertSessionHas('success');
        auth()->logout();

        $ventana = VentanaEnrolamiento::sole();
        $this->assertSame($recep->id, (int) $ventana->abierta_por);
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($ventana->expira_en), 0.1);

        $this->enrolar($c->id_cliente, 'v1')->assertCreated();
        $this->enrolar($c->id_cliente, 'v2')->assertCreated();

        $this->assertDatabaseHas('activity_log', ['event' => 'enrolamiento_abierto', 'causer_id' => $recep->id, 'subject_id' => $c->id_cliente]);
        $this->assertDatabaseHas('activity_log', ['event' => 'huella_grabada', 'subject_id' => $c->id_cliente]);
        $this->assertDatabaseHas('activity_log', ['event' => 'huella_reemplazada', 'subject_id' => $c->id_cliente]);
        $this->assertStringNotContainsString('v2"', DB::table('activity_log')->pluck('properties')->implode(' '));
    }

    public function test_la_ventana_caduca_a_los_15_minutos(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $c = $this->socio($sede);
        $this->actingAs($this->usuario('Administrador'))->post(route('clientes.enrolamiento.abrir', $c));
        auth()->logout();

        $this->travel(16)->minutes();

        $this->enrolar($c->id_cliente, 'tarde')->assertForbidden()->assertJsonPath('codigo', 'sin_ventana_enrolamiento');
    }

    public function test_la_ventana_de_un_cliente_no_sirve_para_otro(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $autorizado = $this->socio($sede);
        $otro = $this->socio($sede);
        $this->actingAs($this->usuario('Administrador'))->post(route('clientes.enrolamiento.abrir', $autorizado));
        auth()->logout();

        $this->enrolar($otro->id_cliente, 'x')->assertForbidden();
    }

    public function test_cerrar_la_ventana_la_anula_de_inmediato(): void
    {
        $sede = $this->sede();
        $this->token($sede);
        $c = $this->socio($sede);
        $admin = $this->usuario('Administrador');
        $this->actingAs($admin)->post(route('clientes.enrolamiento.abrir', $c));
        $this->actingAs($admin)->delete(route('clientes.enrolamiento.cerrar', $c))->assertSessionHas('success');
        auth()->logout();

        $this->enrolar($c->id_cliente, 'x')->assertForbidden();
    }

    public function test_sin_consentimiento_no_se_puede_abrir(): void
    {
        $sede = $this->sede();
        $c = $this->socio($sede, conConsentimiento: false);

        $this->actingAs($this->usuario('Administrador'))->post(route('clientes.enrolamiento.abrir', $c))->assertSessionHas('error');

        $this->assertDatabaseCount('ventanas_enrolamiento', 0);
    }

    public function test_entrenador_cliente_y_personal_de_otra_sede_no_pueden_abrir(): void
    {
        $sede = $this->sede('Sede A');
        $otra = $this->sede('Sede B');
        $c = $this->socio($sede);

        $this->actingAs($this->usuario('Entrenador', $sede))->post(route('clientes.enrolamiento.abrir', $c))->assertForbidden();
        $this->actingAs($this->usuario('Cliente', $sede))->post(route('clientes.enrolamiento.abrir', $c))->assertForbidden();
        $this->actingAs($this->usuario('Recepcionista', $otra))->post(route('clientes.enrolamiento.abrir', $c))->assertNotFound();

        $this->assertDatabaseCount('ventanas_enrolamiento', 0);
    }

    public function test_la_ficha_muestra_el_control_solo_a_quien_puede_usarlo_y_la_bitacora_nombra_al_agente(): void
    {
        $sede = $this->sede();
        $token = $this->token($sede);
        $c = $this->socio($sede);

        $this->actingAs($this->usuario('Entrenador', $sede))->get(route('clientes.show', $c))->assertOk()->assertDontSee('Abrir enrolamiento');
        $recep = $this->usuario('Recepcionista', $sede);
        $this->actingAs($recep)->get(route('clientes.show', $c))->assertOk()->assertSee('Abrir enrolamiento');
        $this->actingAs($recep)->post(route('clientes.enrolamiento.abrir', $c));
        $this->actingAs($recep)->get(route('clientes.show', $c))->assertSee('Abierto hasta');
        auth()->logout();
        $this->enrolar($c->id_cliente, 'v1')->assertCreated();

        // El token y un usuario pueden compartir número de ID: no deben confundirse.
        $this->actingAs($this->usuario('Administrador'))->get(route('bitacora.index'))
            ->assertOk()
            ->assertSee("Agente «{$token->nombre}» ({$sede->nombre}) grabó una huella para el cliente #{$c->id_cliente}", false);
    }
}
