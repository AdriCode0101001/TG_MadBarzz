<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\EscenarioBiometria;
use Tests\TestCase;

/** FIX B1 — registro manual de asistencia desde la ficha del cliente. */
class AsistenciaManualTest extends TestCase
{
    use EscenarioBiometria;
    use RefreshDatabase;

    private function darMembresia(Cliente $c, string $fin, string $estado = 'activa'): void
    {
        $m = DB::table('membresias')->insertGetId(['tipo_membresia' => 'Mensual', 'precio' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('membresia_cliente')->insert([
            'id_cliente' => $c->id_cliente, 'id_membresia' => $m, 'fecha_inicio' => now()->subDays(20)->toDateString(),
            'fecha_fin' => $fin, 'descuento' => 0, 'precio_final' => 100, 'estado' => $estado, 'saldo_pendiente' => 0,
            'id_sede' => $c->id_sede, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function registrar(Cliente $c, ?string $motivo = null)
    {
        return $this->post(route('clientes.asistencia_manual', $c->id_cliente), array_filter(['motivo' => $motivo]));
    }

    public function test_recepcionista_registra_a_mano_y_queda_anotado_quien_y_por_que(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->addDays(10)->toDateString());
        $rec = $this->usuario('Recepcionista', $sede);

        $this->actingAs($rec);
        $this->registrar($socio, 'huella con magnesio')->assertSessionHas('success');

        $a = Asistencia::withoutGlobalScopes()->where('id_cliente', $socio->id_cliente)->sole();
        $this->assertSame('manual', $a->origen);
        $this->assertSame($rec->id, $a->registrada_por);
        $this->assertSame('huella con magnesio', $a->motivo);
        $this->assertSame($sede->id_sede, (int) $a->id_sede);

        $log = Activity::where('event', 'asistencia_manual')->sole();
        $this->assertSame($rec->id, $log->causer_id);
        $this->assertSame($socio->id_cliente, (int) $log->subject_id);
        $this->assertSame('huella con magnesio', $log->properties['attributes']['motivo']);
    }

    public function test_administrador_tambien_puede(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->addDays(3)->toDateString());

        $this->actingAs($this->usuario('Administrador', $sede));
        $this->registrar($socio)->assertSessionHas('success');
        $this->assertSame(1, Asistencia::withoutGlobalScopes()->where('origen', 'manual')->count());
    }

    public function test_entrenador_y_cliente_no_pueden(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->addDays(3)->toDateString());

        $this->actingAs($this->usuario('Entrenador', $sede));
        $this->registrar($socio)->assertForbidden();

        $this->actingAs($this->usuario('Cliente', $sede));
        $this->registrar($socio)->assertForbidden();

        $this->assertSame(0, Asistencia::withoutGlobalScopes()->count());
    }

    public function test_exige_membresia_vigente_y_pagada(): void
    {
        $sede = $this->sede();
        $this->actingAs($this->usuario('Recepcionista', $sede));

        $sin = $this->socio($sede);
        $this->registrar($sin)->assertSessionHas('error');

        $vencida = $this->socio($sede);
        $this->darMembresia($vencida, now()->subDay()->toDateString());
        $this->registrar($vencida)->assertSessionHas('error');

        $sinPago = $this->socio($sede);
        $this->darMembresia($sinPago, now()->addDays(5)->toDateString(), 'pendiente');
        $this->registrar($sinPago)->assertSessionHas('error');

        $this->assertSame(0, Asistencia::withoutGlobalScopes()->count());
        $this->assertSame(0, Activity::where('event', 'asistencia_manual')->count());
    }

    public function test_el_ultimo_dia_de_vigencia_cuenta(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->toDateString());

        $this->actingAs($this->usuario('Recepcionista', $sede));
        $this->registrar($socio)->assertSessionHas('success');
    }

    public function test_una_sola_por_dia_aunque_ya_haya_marcado_otra_via(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->addDays(5)->toDateString());
        Asistencia::create(['id_cliente' => $socio->id_cliente, 'id_sede' => $sede->id_sede, 'fecha_hora_entrada' => now()->subHours(2)->toDateTimeString()]);

        $this->actingAs($this->usuario('Recepcionista', $sede));
        $this->registrar($socio)->assertSessionHas('error');

        $this->assertSame(1, Asistencia::withoutGlobalScopes()->count());
        $this->assertSame('automatica', Asistencia::withoutGlobalScopes()->first()->origen);
    }

    public function test_la_ficha_distingue_manuales_de_automaticas_y_oculta_el_boton_al_entrenador(): void
    {
        $sede = $this->sede();
        $socio = $this->socio($sede);
        $this->darMembresia($socio, now()->addDays(5)->toDateString());
        Asistencia::create(['id_cliente' => $socio->id_cliente, 'id_sede' => $sede->id_sede, 'fecha_hora_entrada' => now()->subDays(2)->toDateTimeString()]);

        $rec = $this->usuario('Recepcionista', $sede);
        $this->actingAs($rec);
        $this->registrar($socio, 'dedos lastimados');

        $html = $this->get(route('clientes.show', $socio->id_cliente))->assertOk()->getContent();
        $this->assertStringContainsString('Registrar asistencia a mano', $html);
        $this->assertStringContainsString('Manual', $html);
        $this->assertStringContainsString('dedos lastimados', $html);
        $this->assertStringContainsString('Automática', $html);

        $this->actingAs($this->usuario('Entrenador', $sede));
        $this->get(route('clientes.show', $socio->id_cliente))->assertOk()
            ->assertDontSee('Registrar asistencia a mano');
    }
}
