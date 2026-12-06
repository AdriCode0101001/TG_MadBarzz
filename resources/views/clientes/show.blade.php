@extends('layouts.private')

@section('contenido')
<div class="col-12">

    @php
        $nombreCompleto = trim(($cliente->persona->nombre_completo ?? '') . ' ' . ($cliente->persona->apellido_paterno ?? '') . ' ' . ($cliente->persona->apellido_materno ?? ''));
    @endphp

    <x-page-header title="{{ $nombreCompleto ?: 'Detalle del cliente' }}" subtitle="Ficha del cliente" icon="fa-solid fa-id-card">
        <a href="{{ route('clientes.edit', $cliente->id_cliente) }}" class="btn btn-warning">
            <i class="fa-solid fa-pen-to-square"></i> Editar
        </a>
        <a href="{{ route('clientes.index') }}" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Volver
        </a>
    </x-page-header>

    <div class="row g-4">
        {{-- ---------- Datos personales ---------- --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-id-card me-2"></i>Datos personales</h5></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-5">Nombre completo</dt>
                        <dd class="col-sm-7">{{ $nombreCompleto ?: '—' }}</dd>

                        <dt class="col-sm-5">CI</dt>
                        <dd class="col-sm-7">{{ $cliente->persona->ci ?? '—' }}</dd>

                        <dt class="col-sm-5">Teléfono</dt>
                        <dd class="col-sm-7">{{ $cliente->persona->telefono ?? '—' }}</dd>

                        <dt class="col-sm-5">Género</dt>
                        <dd class="col-sm-7">{{ ucfirst($cliente->persona->genero ?? '—') }}</dd>

                        <dt class="col-sm-5">Fecha de nacimiento</dt>
                        <dd class="col-sm-7">{{ $cliente->persona?->fecha_nacimiento ? \Carbon\Carbon::parse($cliente->persona->fecha_nacimiento)->format('d/m/Y') : '—' }}</dd>

                        <dt class="col-sm-5">Usuario</dt>
                        <dd class="col-sm-7">{{ $cliente->user->name ?? '—' }}</dd>

                        <dt class="col-sm-5">Correo</dt>
                        <dd class="col-sm-7">{{ $cliente->user->email ?? '—' }}</dd>

                        <dt class="col-sm-5">Días asistidos</dt>
                        <dd class="col-sm-7">{{ $cliente->dias_asistidos }}</dd>

                        <dt class="col-sm-5">Estado</dt>
                        <dd class="col-sm-7">
                            <span class="badge {{ $cliente->estado == 'activo' ? 'bg-success' : 'bg-danger' }}">
                                {{ ucfirst($cliente->estado) }}
                            </span>
                        </dd>
                    </dl>
                </div>
            </div>
        </div>

        {{-- ---------- Membresía vigente ---------- --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-id-badge me-2"></i>Membresía vigente</h5></div>
                <div class="card-body">
                    @if ($membresia)
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Tipo</dt>
                            <dd class="col-sm-7">{{ $membresia->tipo_membresia }}</dd>

                            <dt class="col-sm-5">Fecha inicio</dt>
                            <dd class="col-sm-7">{{ \Carbon\Carbon::parse($membresia->pivot->fecha_inicio)->format('d/m/Y') }}</dd>

                            <dt class="col-sm-5">Fecha fin</dt>
                            <dd class="col-sm-7">{{ \Carbon\Carbon::parse($membresia->pivot->fecha_fin)->format('d/m/Y') }}</dd>

                            <dt class="col-sm-5">Precio final</dt>
                            <dd class="col-sm-7">Bs {{ number_format($membresia->pivot->precio_final, 2) }}</dd>

                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7"><span class="badge bg-success">Activa</span></dd>
                        </dl>
                    @else
                        <p class="text-muted mb-0">Este cliente no tiene una membresía activa.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- ---------- Enrolamiento de huella (Administrador y Recepcionista) ---------- --}}
        @if (Auth::user()->hasRole('Administrador') || Auth::user()->hasRole('Recepcionista'))
            <div class="col-12">
                <x-ventana-enrolamiento :cliente="$cliente" />
            </div>
        @endif

        {{-- ---------- Registro manual de asistencia (Administrador y Recepcionista; último recurso) ---------- --}}
        @if (Auth::user()->hasRole('Administrador') || Auth::user()->hasRole('Recepcionista'))
            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-hand-pointer me-2"></i>Registrar asistencia a mano</h5></div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            Úsalo solo si falló la huella y el QR. Exige membresía vigente y pagada, y una sola
                            asistencia por día. Queda marcada como <strong>manual</strong> con tu nombre en el historial y en la bitácora.
                        </p>
                        <form method="POST" action="{{ route('clientes.asistencia_manual', $cliente->id_cliente) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-8">
                                <label for="motivo_manual" class="form-label small mb-1">Motivo (opcional)</label>
                                <input type="text" id="motivo_manual" name="motivo" maxlength="255"
                                       class="form-control @error('motivo') is-invalid @enderror"
                                       placeholder="Ej.: huella no reconocida por manos con magnesio" value="{{ old('motivo') }}">
                                @error('motivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fa-solid fa-check"></i> Registrar asistencia de hoy
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- ---------- Últimos pagos ---------- --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-money-bill-wave me-2"></i>Pagos ({{ $pagos->count() }})</h5></div>
                <div class="card-body p-0">
                    @if ($pagos->isEmpty())
                        <p class="text-muted p-3 mb-0">Sin pagos registrados.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr><th>Fecha</th><th>Monto</th><th>Método</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($pagos->sortByDesc('fecha_pago')->take(10) as $pago)
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($pago->fecha_pago)->format('d/m/Y') }}</td>
                                            <td>Bs {{ number_format($pago->monto, 2) }}</td>
                                            <td>{{ ucfirst($pago->metodo_pago ?? '—') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ---------- Últimas asistencias ---------- --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-calendar-check me-2"></i>Asistencias ({{ $asistencias->count() }})</h5></div>
                <div class="card-body p-0">
                    @if ($asistencias->isEmpty())
                        <p class="text-muted p-3 mb-0">Sin asistencias registradas.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr><th>Fecha y hora</th><th>Origen</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($asistencias->sortByDesc('fecha_hora_entrada')->take(10) as $asistencia)
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($asistencia->fecha_hora_entrada)->format('d/m/Y H:i') }}</td>
                                            <td>
                                                @if ($asistencia->esManual())
                                                    <span class="badge bg-warning text-dark" title="Registrada a mano">
                                                        <i class="fa-solid fa-hand-pointer"></i> Manual
                                                    </span>
                                                    <div class="small text-muted">
                                                        por {{ $asistencia->registrador?->nombreCompletoConApellido() ?: ($asistencia->registrador?->name ?? 'personal') }}
                                                        @if ($asistencia->motivo) — {{ $asistencia->motivo }} @endif
                                                    </div>
                                                @else
                                                    <span class="text-muted small">Automática</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
