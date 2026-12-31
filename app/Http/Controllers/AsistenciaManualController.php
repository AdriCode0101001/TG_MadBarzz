<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\Cliente;
use App\Services\AsistenciaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Último recurso cuando fallan la huella y el QR: el personal (Administrador o
 * Recepcionista, ver routes/web.php) registra a mano la entrada de un cliente
 * desde su ficha. Pasa por AsistenciaService, así que exige lo mismo que los
 * otros caminos (cliente activo, sede, membresía vigente y pagada, una por día).
 * Queda marcada como manual, con quién la registró y por qué, y en la bitácora.
 */
class AsistenciaManualController extends Controller
{
    public function store(Request $request, Cliente $cliente, AsistenciaService $servicio): RedirectResponse
    {
        $this->authorize('createManual', Asistencia::class);

        $data = $request->validate([
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $idSede = auth()->user()->id_sede ?? $cliente->id_sede;
        if (! $idSede) {
            return back()->with('error', 'Tu usuario no tiene una sede asignada. Pide al administrador que te asigne una.');
        }

        $resultado = $servicio->registrarEntrada($cliente, (int) $idSede, null, [
            'origen' => Asistencia::ORIGEN_MANUAL,
            'registrada_por' => auth()->id(),
            'motivo' => filled($data['motivo'] ?? null) ? trim($data['motivo']) : null,
        ]);

        if (! $resultado['permitido']) {
            $mensaje = in_array($resultado['motivo'], [AsistenciaService::YA_MARCO_HOY, AsistenciaService::DUPLICADO], true) && $resultado['asistencia']
                ? 'Este cliente ya tiene asistencia registrada hoy a las '.Carbon::parse($resultado['asistencia']->fecha_hora_entrada)->format('H:i').'.'
                : $resultado['mensaje'];

            return back()->with('error', $mensaje);
        }

        /** @var Asistencia $asistencia */
        $asistencia = $resultado['asistencia'];

        activity()
            ->causedBy(auth()->user())
            ->performedOn($cliente)
            ->event('asistencia_manual')
            ->withProperties(['attributes' => [
                'id_asistencia' => $asistencia->id_asistencia,
                'id_sede' => $asistencia->id_sede,
                'fecha_hora' => Carbon::parse($asistencia->fecha_hora_entrada)->format('d/m/Y H:i'),
                'motivo' => $asistencia->motivo,
            ]])
            ->log('asistencia_manual');

        return back()->with('success', 'Asistencia registrada a mano a las '.Carbon::parse($asistencia->fecha_hora_entrada)->format('H:i').'.');
    }
}
