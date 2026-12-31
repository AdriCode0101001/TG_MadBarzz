<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentToken;
use App\Models\Cliente;
use App\Models\Huella;
use App\Services\AsistenciaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BiometriaController extends Controller
{
    /**
     * GET /api/agente/estado
     * A qué sede pertenece el token y cuándo vence. No consume cupo de descargas:
     * el agente lo llama al iniciar para comprobar su configuración.
     */
    public function estado(Request $request): JsonResponse
    {
        /** @var AgentToken $token */
        $token = $request->attributes->get('agentToken');

        return response()->json([
            'agente' => $token->nombre,
            'id_sede' => (int) $token->id_sede,
            'sede' => $token->sede->nombre ?? null,
            'expira_en' => $token->expira_en?->toIso8601String(),
            'dias_restantes' => (int) floor(now()->diffInDays($token->expira_en, false)),
        ]);
    }

    /**
     * GET /api/agente/clientes
     * Lista los clientes activos de la sede del agente, con id y nombre completo.
     */
    public function listarClientes(Request $request): JsonResponse
    {
        $clientes = Cliente::where('estado', 'activo')
            ->deSedeDelAgente($this->sedeDelAgente($request))
            ->with([
                'persona:id_persona,nombre_completo,apellido_paterno,apellido_materno',
                'huellas:id,id_cliente,dedo',
                'membresiasSinFiltroSede' => fn ($q) => $q->orderByDesc('fecha_fin')->orderByDesc('id'),
                'ventanasEnrolamiento' => fn ($q) => $q->vigentes()->orderByDesc('expira_en'),
            ])
            ->get(['id_cliente', 'id_persona'])
            ->map(fn ($c) => [
                'id_cliente' => $c->id_cliente,
                'nombre_completo' => trim(
                    $c->persona->nombre_completo.' '.
                    $c->persona->apellido_paterno.' '.
                    $c->persona->apellido_materno
                ),
                // Hasta cuándo se le puede grabar una huella (ISO 8601) o null.
                'enrolamiento_abierto_hasta' => $c->ventanaEnrolamiento()?->expira_en->toIso8601String(),
                // Dedos ya enrolados (códigos). El agente lo usa para separar
                // clientes PENDIENTES vs YA ENROLADOS y saber qué dedos faltan.
                'dedos_enrolados' => $c->huellas->pluck('dedo')->values(),
                // Membresía vigente según el criterio central (vence hoy = vigente).
                // NO filtra aquí: el agente decide las secciones. Los clientes sin
                // membresía activa igual deben poder aparecer en "Ya enrolados".
                'membresia_activa' => $c->tieneMembresiaVigente(),
                // al_dia | vencida | sin_membresia: el agente lo guarda en su caché (saludo del kiosco).
                'estado_membresia' => $c->estadoMembresiaParaAgente(),
            ]);

        return response()->json(['data' => $clientes]);
    }

    /**
     * POST /api/agente/enrolar
     * Guarda (o actualiza) la plantilla biométrica de un dedo.
     */
    public function enrolar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_cliente' => ['required', 'integer', 'exists:clientes,id_cliente'],
            'dedo' => ['required', 'string', 'max:50'],
            'template' => ['required', 'string'],   // base64
            'version_formato' => ['nullable', 'string', 'max:50'],
        ]);

        // ── Consentimiento de huella (Grupo 3 legal, parte 2) — LA protección
        // real: el checkbox en el alta/edición del cliente (ClienteController)
        // es solo el dato, esto es lo que de verdad impide enrolar sin
        // consentimiento. Adultos: consentimiento_huella_en propio. Menores
        // (por fecha_nacimiento): ADEMÁS consentimiento_tutor_en — ver
        // Cliente::puedeEnrolarHuella(). Mensaje distinto para cada caso, para
        // que quien opera el agente sepa exactamente qué falta cargar.
        $cliente = Cliente::with('persona')->findOrFail($data['id_cliente']);

        // Un agente solo opera sobre clientes de su sede.
        if (! $cliente->accesibleParaAgente($this->sedeDelAgente($request))) {
            return $this->prohibido('sede_no_autorizada', 'El cliente no tiene acceso a la sede de este agente.');
        }

        if (! $cliente->consentimiento_huella_en) {
            return $this->prohibido('sin_consentimiento', 'El cliente no tiene consentimiento de huella registrado. Cargalo desde su ficha en el panel antes de enrolar.');
        }

        if ($cliente->esMenorDeEdad() && ! $cliente->consentimiento_tutor_en) {
            return $this->prohibido('sin_consentimiento_tutor', 'El cliente es menor de edad y no tiene consentimiento del tutor registrado. Cargá los datos del tutor y su autorización desde la ficha del cliente en el panel antes de enrolar.');
        }

        // ── Ventana de enrolamiento ───────────────────────────────────────────
        // Tener el token no basta: el personal tiene que haber autorizado desde
        // la web, hace pocos minutos, grabar la huella de ESTE cliente.
        $ventana = $cliente->ventanaEnrolamiento();

        if (! $ventana) {
            return $this->prohibido('sin_ventana_enrolamiento', 'No hay un enrolamiento abierto para este cliente. Ábrelo desde su ficha en el panel e inténtalo de nuevo.');
        }

        // ── Anti-duplicado (defensa en profundidad) ───────────────────────────
        // El matching biométrico difuso (dos capturas del mismo dedo NUNCA son
        // idénticas byte a byte) solo puede hacerlo el agente con el SDK ZKFinger,
        // que ejecuta una identificación 1:N ANTES de enviar. Aquí, en el servidor
        // (sin SDK), aplicamos una comprobación exacta: si ESTA MISMA plantilla ya
        // pertenece a OTRO cliente, se rechaza. Esto cubre peticiones manipuladas o
        // reenviadas que copian el template de un tercero. NO detecta dos escaneos
        // distintos del mismo dedo (para eso está el chequeo biométrico del agente).
        //
        // Se compara por `template_hash` (SHA-256 determinístico del texto plano,
        // ver Huella::booted()) y NO por la columna `template` en sí: `template`
        // está cifrada con el cast 'encrypted', que usa un IV aleatorio en cada
        // cifrado — comparar el ciphertext directo con un WHERE nunca encontraría
        // coincidencias, aunque el texto plano fuera idéntico.
        $perteneceAOtro = Huella::where('template_hash', hash('sha256', $data['template']))
            ->where('id_cliente', '!=', $data['id_cliente'])
            ->exists();

        if ($perteneceAOtro) {
            return response()->json([
                'message' => 'Esta huella ya está registrada para otro cliente.',
                'codigo' => 'huella_duplicada',
            ], 409);
        }

        $huella = Huella::updateOrCreate(
            ['id_cliente' => $data['id_cliente'], 'dedo' => $data['dedo']],
            ['template' => $data['template'], 'version_formato' => $data['version_formato'] ?? null]
        );

        // Queda quién escribió la huella (agente) y quién lo autorizó. Nunca la plantilla.
        $agente = $request->attributes->get('agentToken');
        $evento = $huella->wasRecentlyCreated ? 'huella_grabada' : 'huella_reemplazada';

        activity()
            ->causedBy($agente)
            ->performedOn($cliente)
            ->event($evento)
            ->withProperties(['attributes' => [
                'dedo' => $huella->dedo,
                'id_ventana' => $ventana->id,
                'autorizado_por' => $ventana->autor?->nombreCompletoConApellido(),
            ]])
            ->log($evento);

        return response()->json([
            'message' => 'Huella enrolada correctamente.',
            'id' => $huella->id,
        ], 201);
    }

    /**
     * GET /api/agente/sincronizar?desde=<marca>
     * Plantillas de los clientes activos de la sede del agente.
     *
     *   - Con `desde` (la `marca` de la respuesta anterior): solo las huellas
     *     creadas o modificadas desde entonces. Lo normal es `data` vacío.
     *   - Sin `desde`: descarga completa, limitada por día y por token.
     *
     * `ids_vigentes` trae los IDs (sin plantillas) de todas las huellas que el
     * agente puede conservar: lo que no esté ahí debe borrarlo, porque un borrado
     * o una baja no aparecen como «modificación».
     *
     * Una `desde` anterior a la última que ese token ya confirmó cuenta como
     * descarga completa; si no, `desde=1970-01-01` saltaría el límite.
     */
    public function sincronizar(Request $request): JsonResponse
    {
        $request->validate(['desde' => ['nullable', 'date']]);

        $desde = $request->filled('desde')
            ? Carbon::parse($request->query('desde'))->setTimezone(config('app.timezone'))->startOfSecond()
            : null;

        if ($desde?->isFuture()) {
            return response()->json([
                'message' => 'La marca de sincronización está en el futuro. Usa la `marca` que devolvió el servidor.',
                'codigo' => 'marca_invalida',
            ], 422);
        }

        // La fila del token se bloquea: dos peticiones simultáneas no pueden
        // saltarse el cupo diario.
        return DB::transaction(function () use ($request, $desde) {
            $token = AgentToken::lockForUpdate()->findOrFail($request->attributes->get('agentToken')->id);
            $marca = now()->startOfSecond();

            $completa = $desde === null
                || $token->sync_desde_minimo === null
                || $desde->lt($token->sync_desde_minimo);

            if ($completa && $token->descargasCompletasDeHoy() >= config('biometria.descargas_completas_por_dia')) {
                return $this->cupoAgotado($request, $token);
            }

            $huellas = $this->huellasDeLaSede((int) $token->id_sede);
            $idsVigentes = (clone $huellas)->orderBy('id')->pluck('id');

            if (! $completa) {
                // Unos segundos de solape por escrituras que terminan tarde.
                $huellas->where('updated_at', '>=', $desde->copy()->subSeconds(5));
            }

            $payload = $this->agruparPorCliente($huellas->orderBy('id')->get());

            $token->update($completa
                ? [
                    'sync_desde_minimo' => $marca,
                    'descargas_completas_fecha' => $marca->toDateString(),
                    'descargas_completas_hoy' => $token->descargasCompletasDeHoy() + 1,
                ]
                : ['sync_desde_minimo' => $desde]);

            // Quedan registradas todas las completas y las incrementales que
            // entregan algo. Se anota antes de responder: sin registro no hay datos.
            if ($completa || $payload->isNotEmpty()) {
                $this->registrarDescarga($request, $token, $payload, $completa);
            }

            return response()->json([
                'tipo' => $completa ? 'completa' : 'incremental',
                // UTC con Z: se puede pegar en la URL sin escapar.
                'marca' => $marca->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'data' => $payload,
                'ids_vigentes' => $idsVigentes,
            ]);
        });
    }

    /** Huellas de clientes activos sobre los que puede operar un agente de la sede. */
    private function huellasDeLaSede(int $idSede): Builder
    {
        return Huella::query()->whereIn(
            'id_cliente',
            Cliente::query()->where('estado', 'activo')->deSedeDelAgente($idSede)->select('clientes.id_cliente')
        );
    }

    private function agruparPorCliente(Collection $huellas): \Illuminate\Support\Collection
    {
        $clientes = Cliente::whereIn('id_cliente', $huellas->pluck('id_cliente')->unique())
            ->with(['persona:id_persona,nombre_completo,apellido_paterno,apellido_materno'])
            ->get()
            ->keyBy('id_cliente');

        return $huellas->groupBy('id_cliente')->map(function ($suyas, $idCliente) use ($clientes) {
            $c = $clientes[$idCliente];

            return [
                'id_cliente' => $c->id_cliente,
                'nombre_completo' => trim(
                    $c->persona->nombre_completo.' '.
                    $c->persona->apellido_paterno.' '.
                    $c->persona->apellido_materno
                ),
                'estado_membresia' => $c->estadoMembresiaParaAgente(),
                'huellas' => $suyas->map(fn ($h) => [
                    'id' => $h->id,
                    'dedo' => $h->dedo,
                    'template' => $h->template,
                    'version_formato' => $h->version_formato,
                ])->values(),
            ];
        })->values();
    }

    private function registrarDescarga(Request $request, AgentToken $token, \Illuminate\Support\Collection $payload, bool $completa): void
    {
        activity()
            ->causedBy($token)
            ->performedOn($token)
            ->event('sincronizacion_huellas')
            ->withProperties(['attributes' => [
                'tipo_descarga' => $completa ? 'completa' : 'incremental',
                'cantidad_huellas' => $payload->sum(fn ($c) => count($c['huellas'])),
                'cantidad_clientes' => $payload->count(),
                'id_sede' => (int) $token->id_sede,
                'ip' => $request->ip(),
            ]])
            ->log('sincronizacion_huellas');
    }

    private function cupoAgotado(Request $request, AgentToken $token): JsonResponse
    {
        Log::warning('Agente biométrico: cupo diario de descargas completas agotado.', [
            'agent_token' => $token->id,
            'ip' => $request->ip(),
        ]);

        $maximo = config('biometria.descargas_completas_por_dia');
        $segundos = (int) ceil(now()->diffInSeconds(now()->addDay()->startOfDay()));

        return response()->json([
            'message' => "Este agente ya hizo las {$maximo} descargas completas de huellas permitidas hoy. Sincroniza de forma incremental o espera a mañana.",
            'codigo' => 'limite_descargas_completas',
        ], 429, ['Retry-After' => $segundos]);
    }

    /**
     * POST /api/agente/asistencia
     * Registra la entrada de un cliente, con validación de acceso y anti-duplicado.
     * Las reglas de negocio viven en AsistenciaService (compartidas con el registro por QR).
     */
    public function registrarAsistencia(Request $request, AsistenciaService $servicio): JsonResponse
    {
        /** @var AgentToken $agentToken */
        $agentToken = $request->attributes->get('agentToken');

        $data = $request->validate([
            'id_cliente' => ['required', 'integer', 'exists:clientes,id_cliente'],
            'id_sede' => ['required', 'integer'],
            'fecha_hora' => ['required', 'date'],
        ]);

        // El id_sede del body debe coincidir con el sede del token (seguridad)
        if ((int) $data['id_sede'] !== (int) $agentToken->id_sede) {
            return $this->prohibido('sede_no_autorizada', 'El id_sede no coincide con la sede autorizada por el token.');
        }

        $cliente = Cliente::where('id_cliente', $data['id_cliente'])->first();

        if ($cliente && ! $cliente->accesibleParaAgente((int) $agentToken->id_sede)) {
            return $this->prohibido('sede_no_autorizada', 'El cliente no tiene acceso a esta sede.');
        }

        // Validar que el cliente exista y esté activo
        if (! $cliente || $cliente->estado !== 'activo') {
            return response()->json(['message' => 'Cliente no encontrado o inactivo.'], 404);
        }

        $resultado = $servicio->registrarEntrada(
            $cliente,
            (int) $agentToken->id_sede,
            Carbon::parse($data['fecha_hora'])
        );

        return match ($resultado['motivo']) {
            AsistenciaService::OK => response()->json([
                'message' => $resultado['mensaje'],
                'id_asistencia' => $resultado['asistencia']->id_asistencia,
            ], 201),

            AsistenciaService::SEDE_NO_AUTORIZADA => response()->json([
                'message' => $resultado['mensaje'],
            ], 403),

            AsistenciaService::DUPLICADO => response()->json([
                'message' => $resultado['mensaje'],
                'duplicado' => true,
            ], 409),

            AsistenciaService::YA_MARCO_HOY => response()->json([
                'message' => $resultado['mensaje'],
                'motivo' => AsistenciaService::YA_MARCO_HOY,
                'duplicado' => true,
            ], 409),

            // sin_membresia / membresia_vencida
            default => response()->json([
                'permitido' => false,
                'motivo' => $resultado['motivo'],
                'mensaje' => $resultado['mensaje'],
                'message' => $resultado['mensaje'],
            ], 403),
        };
    }

    private function sedeDelAgente(Request $request): int
    {
        return (int) $request->attributes->get('agentToken')->id_sede;
    }

    /** 403 con un `codigo` estable para que el agente no dependa del texto. */
    private function prohibido(string $codigo, string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje, 'codigo' => $codigo], 403);
    }
}
