@props(['cliente'])
@php
    $ventana = $cliente->ventanaEnrolamiento();
    $dedos   = $cliente->huellas()->pluck('dedo');
@endphp
<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-fingerprint me-2"></i>Enrolamiento de huella</h5></div>
    <div class="card-body">
        <p class="mb-2">
            Huellas registradas:
            <strong>{{ $dedos->isEmpty() ? 'ninguna' : $dedos->map(fn ($d) => str_replace('_', ' ', $d))->implode(', ') }}</strong>
        </p>

        @if ($ventana)
            <div class="alert alert-warning py-2">
                Abierto hasta las <strong>{{ $ventana->expira_en->format('H:i') }}</strong>
                por {{ $ventana->autor?->nombreCompletoConApellido() ?? 'un usuario eliminado' }}.
                El agente puede grabar o reemplazar huellas de este cliente.
            </div>
            <form method="POST" action="{{ route('clientes.enrolamiento.cerrar', $cliente) }}"
                  data-confirm="El agente ya no podrá grabar huellas de este cliente."
                  data-confirm-title="¿Cerrar el enrolamiento?" data-confirm-button="Sí, cerrar"
                  data-confirm-icon="question" data-confirm-color="#198754">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-lock me-1"></i>Cerrar ahora</button>
            </form>
        @elseif (! $cliente->puedeEnrolarHuella())
            <p class="text-muted mb-0">Falta el consentimiento de huella. Cárgalo desde «Editar».</p>
        @else
            <p class="text-muted small">
                Ábrelo solo con el cliente presente. Dura {{ config('biometria.ventana_enrolamiento_minutos') }} minutos
                y queda registrado en la bitácora.
            </p>
            <form method="POST" action="{{ route('clientes.enrolamiento.abrir', $cliente) }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-unlock me-1"></i>Abrir enrolamiento</button>
            </form>
        @endif
    </div>
</div>
