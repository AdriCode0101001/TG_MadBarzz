<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\VentanaEnrolamiento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * El personal autoriza desde la web que el agente biométrico grabe o reemplace
 * la huella de UN cliente durante unos minutos. Quién y cuándo queda en la
 * bitácora. Roles: ver routes/web.php.
 */
class VentanaEnrolamientoController extends Controller
{
    public function store(Cliente $cliente): RedirectResponse
    {
        if ($cliente->estado !== 'activo') {
            return back()->with('error', 'El cliente está inactivo: no se puede abrir el enrolamiento.');
        }

        if (! $cliente->puedeEnrolarHuella()) {
            return back()->with('error', 'Falta el consentimiento de huella (y el del tutor, si es menor). Cárgalo en la ficha antes de abrir el enrolamiento.');
        }

        $minutos = (int) config('biometria.ventana_enrolamiento_minutos', 15);

        $ventana = DB::transaction(function () use ($cliente, $minutos) {
            // Una sola vigente por cliente.
            VentanaEnrolamiento::vigentes()->where('id_cliente', $cliente->id_cliente)->update(['cerrada_en' => now()]);

            return VentanaEnrolamiento::create([
                'id_cliente' => $cliente->id_cliente,
                'abierta_por' => auth()->id(),
                'expira_en' => now()->addMinutes($minutos),
            ]);
        });

        $this->registrar($cliente, 'enrolamiento_abierto', $ventana);

        return back()->with('success', "Enrolamiento abierto hasta las {$ventana->expira_en->format('H:i')}. Ya puedes grabar la huella en el agente.");
    }

    public function destroy(Cliente $cliente): RedirectResponse
    {
        $ventana = $cliente->ventanaEnrolamiento();

        if ($ventana) {
            VentanaEnrolamiento::vigentes()->where('id_cliente', $cliente->id_cliente)->update(['cerrada_en' => now()]);
            $this->registrar($cliente, 'enrolamiento_cerrado', $ventana);
        }

        return back()->with('success', 'Enrolamiento cerrado.');
    }

    private function registrar(Cliente $cliente, string $evento, VentanaEnrolamiento $ventana): void
    {
        activity()
            ->causedBy(auth()->user())
            ->performedOn($cliente)
            ->event($evento)
            ->withProperties(['attributes' => [
                'id_ventana' => $ventana->id,
                'hasta' => $ventana->expira_en->format('d/m/Y H:i'),
            ]])
            ->log($evento);
    }
}
