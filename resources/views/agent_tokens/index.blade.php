@extends('layouts.private')

@section('contenido')
<div class="col-12">

    <x-page-header title="Tokens del agente biométrico" subtitle="Credenciales de las computadoras que leen huellas" icon="fa-solid fa-key" />

    @if (session('success'))
        <div class="alert alert-success border-0 rounded-3 mb-4">{{ session('success') }}</div>
    @endif

    @isset($tokenPlano)
        <div class="alert alert-warning border-0 rounded-3 mb-4">
            <p class="mb-2"><strong>Token nuevo de «{{ $tokenDe }}». Cópialo ahora: no se vuelve a mostrar.</strong></p>
            <code class="d-block p-2 bg-dark text-white rounded" style="word-break:break-all; user-select:all">{{ $tokenPlano }}</code>
            <p class="mb-0 mt-2">El token anterior ya no funciona. Pega este en la configuración del agente.</p>
        </div>
    @endisset

    <div class="card">
        <div class="card-body p-0">
            @if ($tokens->isEmpty())
                <p class="text-muted p-3 mb-0">No hay tokens. Se crean con <code>php artisan agente:token {sede_id}</code>.</p>
            @else
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead>
                            <tr><th>Agente</th><th>Sede</th><th>Último uso</th><th>Caduca</th><th>Estado</th><th class="text-end">Acciones</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($tokens as $t)
                                @php $dias = $t->expira_en ? (int) floor(now()->diffInDays($t->expira_en, false)) : null; @endphp
                                <tr>
                                    <td>{{ $t->nombre }}</td>
                                    <td>{{ $t->sede->nombre ?? '—' }}</td>
                                    <td>{{ $t->ultimo_uso?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                                    <td>{{ $t->expira_en?->format('d/m/Y H:i') ?? 'Sin fecha' }}</td>
                                    <td>
                                        @if (!$t->activo)
                                            <span class="badge bg-secondary">Inactivo</span>
                                        @elseif ($t->estaVencido())
                                            <span class="badge bg-danger">Vencido</span>
                                        @elseif ($dias <= 15)
                                            <span class="badge bg-warning text-dark">Vence en {{ $dias }} días</span>
                                        @else
                                            <span class="badge bg-success">Vigente</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-2">
                                            <form method="POST" action="{{ route('agent_tokens.renovar', $t) }}"
                                                  data-confirm="El token «{{ $t->nombre }}» seguirá siendo el mismo y valdrá {{ config('biometria.token_vigencia_dias') }} días desde hoy."
                                                  data-confirm-title="¿Renovar el token?" data-confirm-button="Sí, renovar"
                                                  data-confirm-icon="question" data-confirm-color="#198754">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-rotate me-1"></i>Renovar</button>
                                            </form>
                                            <form method="POST" action="{{ route('agent_tokens.regenerar', $t) }}"
                                                  data-confirm="Se crea un token nuevo y el actual deja de funcionar al instante. El agente «{{ $t->nombre }}» no podrá conectarse hasta que le pegues el nuevo."
                                                  data-confirm-title="¿Regenerar el token?" data-confirm-button="Sí, regenerar">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-key me-1"></i>Regenerar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <p class="text-muted small mt-3">
        <strong>Renovar</strong> alarga la fecha sin tocar el agente. <strong>Regenerar</strong> se usa si el token pudo
        haberse filtrado o si se cambia la computadora.
    </p>
</div>
@endsection
