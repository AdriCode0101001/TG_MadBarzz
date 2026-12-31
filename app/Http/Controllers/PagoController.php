<?php

namespace App\Http\Controllers;

use App\Models\Descuento;
use App\Models\MembresiaCliente;
use App\Models\Pago;
use App\Models\Cliente;
use App\Models\QrPago;
use App\Models\Scopes\SedeScope;
use App\Services\MembresiaService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\Membresia;

class PagoController extends Controller
{
public function index(Request $request)
{
    $this->authorize('viewAny', Pago::class);

    $buscar = $request->input('buscar');

    $pagos = Pago::with(['cliente.persona', 'membresia', 'membresiaCliente'])
        ->when($buscar, function($query, $buscar) {

            // Buscar por cliente o membresía
            $query->whereHas('cliente.persona', function($q) use ($buscar) {
                $q->where('nombre_completo', 'like', "%{$buscar}%")
                  ->orWhere('apellido_paterno', 'like', "%{$buscar}%")
                  ->orWhere('apellido_materno', 'like', "%{$buscar}%");
            })
            ->orWhereHas('membresia', function($q) use ($buscar) {
                $q->where('tipo_membresia', 'like', "%{$buscar}%");
            });

            // Buscar por fechas flexibles
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $buscar, $matches)) {
                // Formato dd/mm/yyyy: fecha_pago es DATE (no datetime), así
                // que esta comparación ya es un "=" directo sobre la
                // columna — sargable, usa el índice tal cual.
                $fecha = "{$matches[3]}-{$matches[2]}-{$matches[1]}";
                $query->orWhereDate('fecha_pago', $fecha);
            } elseif (preg_match('/^(\d{2})\/(\d{2})$/', $buscar, $matches)) {
                // Formato dd/mm (ignora año, matchea ese día en CUALQUIER
                // año): no se puede expresar como un rango único, así que
                // sigue necesitando DAY()/MONTH() — impide usar el índice,
                // pero no hay forma simple de reescribirlo sin cambiar el
                // comportamiento (buscar "25/12" debe encontrar todos los
                // 25 de diciembre, de cualquier año).
                $dia = $matches[1];
                $mes = $matches[2];
                $query->orWhereRaw('DAY(fecha_pago) = ? AND MONTH(fecha_pago) = ?', [$dia, $mes]);
            } elseif (preg_match('/^(\d{2})\/(\d{4})$/', $buscar, $matches)) {
                // Formato mm/yyyy: rango del mes completo en vez de
                // MONTH()+YEAR() envolviendo la columna — mismo resultado,
                // pero sargable (puede usar el índice de fecha_pago).
                // Límite superior EXCLUSIVO (< primer día del mes
                // siguiente) en vez de "<= último día": más robusto que un
                // BETWEEN con fechas si fecha_pago alguna vez llevara hora.
                $mes  = $matches[1];
                $anio = $matches[2];
                $inicioMes    = Carbon::createFromDate((int) $anio, (int) $mes, 1)->startOfDay();
                $inicioSigMes = $inicioMes->copy()->addMonthNoOverflow();
                $query->orWhere(function ($qq) use ($inicioMes, $inicioSigMes) {
                    $qq->where('fecha_pago', '>=', $inicioMes->toDateString())
                       ->where('fecha_pago', '<', $inicioSigMes->toDateString());
                });
            } elseif (preg_match('/^\d{4}$/', $buscar, $matches)) {
                // Solo año: rango del año completo en vez de whereYear()
                // (que también envuelve la columna en YEAR()) — sargable,
                // mismo criterio de límite superior exclusivo que arriba.
                $anio = (int) $buscar;
                $query->orWhere(function ($qq) use ($anio) {
                    $qq->where('fecha_pago', '>=', "{$anio}-01-01")
                       ->where('fecha_pago', '<', ($anio + 1) . '-01-01');
                });
            }
        })
        ->latest()
        ->paginate(20)
        ->withQueryString();

    return view('pagos.index', compact('pagos', 'buscar'));
}




    public function create(MembresiaService $servicio)
    {
        $this->authorize('create', Pago::class);

        $clientes = Cliente::with('persona')->get();

        // Cada membresía lleva su fecha de fin prevista (si se registra hoy),
        // calculada por el MISMO servicio que usará el guardado.
        $membresias = Membresia::all()->each(function ($m) use ($servicio) {
            $m->fecha_fin_prevista     = $servicio->calcularFechas($m)['fecha_fin'];
            // Para clientes que ya tuvieron membresía: sin día de regalo.
            $m->fecha_fin_sin_regalo   = $servicio->calcularFechas($m, null, false)['fecha_fin'];
        });

        // Clientes que ya tuvieron una membresía (pagada): su renovación NO lleva
        // el día de regalo. Misma regla que MembresiaService::esPrimeraMembresia.
        $conHistorial = MembresiaCliente::withoutGlobalScope(SedeScope::class)
            ->where('estado', '!=', MembresiaCliente::ESTADO_PENDIENTE)
            ->distinct()
            ->pluck('id_cliente')
            ->map(fn ($id) => (int) $id)
            ->values();

        $descuentos = Descuento::activos()->orderBy('porcentaje')->get();

        // QR de pago único del gimnasio: solo se ofrece para mostrar si está
        // vigente (configurado y no vencido). Si no, se avisa al operador.
        $qrPago    = QrPago::actual();
        $qrVigente = $qrPago && $qrPago->estaVigente();

        // Aviso de ACUMULACIÓN para el operador: por cada cliente con membresía
        // vigente, hasta qué fecha llega y qué fin tendría la nueva (por tipo)
        // si se acumula. Es solo informativo; el servidor recalcula al guardar.
        $acumulacion = $this->infoAcumulacion($clientes, $membresias, $servicio);

        return view('pagos.create', compact('clientes', 'membresias', 'descuentos', 'qrVigente', 'acumulacion', 'conHistorial'));
    }

    /**
     * Mapa clienteId => ['hasta' => 'd/m/Y', 'nuevoFin' => [membresiaId => 'd/m/Y']]
     * SOLO para los clientes con membresía vigente. Usa la misma definición de
     * vigencia que Cliente::tieneMembresiaVigente (la más reciente por fecha_fin,
     * activa y no vencida), resuelta en una sola consulta sin SedeScope.
     */
    private function infoAcumulacion($clientes, $membresias, MembresiaService $servicio): array
    {
        $hoy = now()->toDateString();

        $recientes = MembresiaCliente::withoutGlobalScope(SedeScope::class)
            ->whereIn('id_cliente', $clientes->pluck('id_cliente'))
            ->orderByDesc('fecha_fin')
            ->get(['id_cliente', 'fecha_fin', 'estado'])
            ->groupBy('id_cliente')
            ->map(fn ($grupo) => $grupo->first());

        $info = [];

        foreach ($recientes as $idCliente => $mc) {
            $vigente = $mc->estado === MembresiaCliente::ESTADO_ACTIVA
                && Carbon::parse($mc->fecha_fin)->toDateString() >= $hoy;

            if (! $vigente) {
                continue;
            }

            $fin = Carbon::parse($mc->fecha_fin);

            $nuevoFin = [];
            foreach ($membresias as $m) {
                $nuevoFin[$m->id_membresia] = Carbon::parse(
                    $servicio->calcularFechasAcumuladas($m, $fin)['fecha_fin']
                )->format('d/m/Y');
            }

            $info[$idCliente] = [
                'hasta'    => $fin->format('d/m/Y'),
                'nuevoFin' => $nuevoFin,
            ];
        }

        return $info;
    }

    /**
     * Registro en UN SOLO PASO: se elige la membresía (tipo + descuento) y se
     * registra el pago a la vez. Al guardar, en una transacción, se crea la
     * asignación (membresia_cliente) y su pago vinculado, y la membresía
     * queda ACTIVA de inmediato (ya está pagada). "Sin pago no hay membresía
     * activa": por eso nace pendiente_pago y solo se activa tras crear el pago.
     *
     * Pago en 2 Cuotas (Etapa 2): "monto_pagado" es un campo NUEVO y opcional.
     * Si no se manda (o llega igual al precio final), es EXACTAMENTE el pago
     * de siempre — ni un byte de diferencia. Solo si llega MENOR al precio
     * final se toma el camino de pago parcial (activa igual, pero con
     * saldo_pendiente + fecha_limite_saldo guardados). A propósito NO se
     * reusa el nombre de campo "monto": ya existe un test que manda
     * monto=1 esperando que se IGNORE (como pasa siempre, porque el monto
     * jamás vino del cliente), y debía seguir ignorándose.
     */
    public function store(Request $request, MembresiaService $servicio)
    {
        $this->authorize('create', Pago::class);

        $request->validate([
            'id_cliente'    => [
                'required',
                Rule::exists('clientes', 'id_cliente')->whereNull('deleted_at')->where(function ($q) use ($request) {
                    $user = $request->user();
                    // El Administrador cobra en cualquier sede (SedeScope no lo filtra).
                    // El resto del personal solo puede cobrar clientes de su sede.
                    if ($user && ! $user->hasRole('Administrador') && $user->id_sede) {
                        $q->where('id_sede', $user->id_sede);
                    }
                }),
            ],
            'id_membresia'  => 'required|exists:membresias,id_membresia',
            'id_descuento'  => [
                'required',
                Rule::exists('descuentos', 'id')->where('activo', true)->whereNull('deleted_at'),
            ],
            // Solo Efectivo y QR (transferencia se retiró de las opciones nuevas)
            'metodo_pago'   => 'required|in:efectivo,QR',
            'observaciones' => 'nullable|string',
            // Un pago por QR EXIGE su comprobante; en efectivo es opcional. Se
            // valida en el servidor (fuente de verdad), no solo en el frontend.
            'imagen_qr'     => 'nullable|required_if:metodo_pago,QR|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'imagen_qr.required_if' => 'Debes subir el comprobante para un pago por QR.',
        ]);

        $membresia = Membresia::findOrFail($request->id_membresia);
        $descuento = Descuento::activos()->findOrFail($request->id_descuento);
        // SedeScope: el personal de una sede no cobra ni activa clientes de otra.
        // El Administrador sigue viendo todas las sedes. La vigencia de la
        // membresía (fechas) sigue siendo del cliente, no de la sede del cobro.
        $cliente   = Cliente::findOrFail($request->id_cliente);

        // Precio SIEMPRE calculado en el servidor: se ignora cualquier valor
        // manipulado.
        $precioFinal = $servicio->precioFinal($membresia, $descuento);

        // Sin monto_pagado en el envío: es el pago completo de siempre. Si
        // llega, el saldo SIEMPRE se calcula acá (precioFinal - montoPagado),
        // nunca se confía en un saldo mandado por el cliente.
        $montoPagado   = $request->filled('monto_pagado')
            ? round((float) $request->monto_pagado, 2)
            : $precioFinal;
        $esPagoParcial = $montoPagado < $precioFinal;

        // Límite razonable para la fecha del saldo: 3 meses. Cubre la duración
        // típica de las membresías (hasta trimestral) sin dejar fechas
        // absurdamente lejanas por error de tipeo.
        $limiteFechaSaldo = now()->addMonths(3)->toDateString();

        $request->validate(array_merge(
            [
                // decimal:0,2: "0.001" pasaba como > 0 y se guardaba 0,00.
                'monto_pagado' => ['bail', 'nullable', 'numeric', 'decimal:0,2', function ($attribute, $value, $fail) use ($precioFinal) {
                    if ((float) $value <= 0) {
                        $fail('El monto pagado debe ser mayor a 0.');
                    } elseif ((float) $value > $precioFinal) {
                        $fail('El monto pagado no puede superar el precio de la membresía (Bs ' . number_format($precioFinal, 2) . ').');
                    }
                }],
            ],
            $esPagoParcial ? [
                'fecha_limite_saldo' => ['required', 'date', 'after:today', "before_or_equal:{$limiteFechaSaldo}"],
            ] : []
        ), [
            'fecha_limite_saldo.required'       => 'La fecha límite del saldo es obligatoria en un pago parcial.',
            'fecha_limite_saldo.after'          => 'La fecha límite del saldo debe ser posterior a hoy.',
            'fecha_limite_saldo.before_or_equal' => 'La fecha límite del saldo no puede superar los 3 meses.',
        ]);

        $rutaImagen = $request->hasFile('imagen_qr')
            ? $request->file('imagen_qr')->store('qrs', 'privado')
            : null;

        DB::transaction(function () use ($request, $servicio, $cliente, $membresia, $descuento, $precioFinal, $rutaImagen, $montoPagado, $esPagoParcial) {
            // Bloquea al cliente: dos registros simultáneos se hacen en fila.
            Cliente::withoutGlobalScopes()->whereKey($cliente->id_cliente)->lockForUpdate()->first();

            // Fechas calculadas en el servidor y DENTRO del bloqueo. Si ya
            // tiene una membresía vigente, la nueva se ACUMULA a partir de su
            // fin (sin día de regalo); si no, arranca hoy con regalo.
            $fechas = $servicio->calcularFechasSegunCliente($membresia, $cliente);

            $membresiaCliente = MembresiaCliente::create([
                'id_cliente'          => $request->id_cliente,
                'id_membresia'        => $membresia->id_membresia,
                'fecha_inicio'        => $fechas['fecha_inicio'],
                'fecha_fin'           => $fechas['fecha_fin'],
                'id_descuento'        => $descuento->id,
                'nombre_descuento'    => $descuento->nombre,
                'descuento'           => $descuento->porcentaje,
                'precio_final'        => $precioFinal,
                'estado'              => MembresiaCliente::ESTADO_PENDIENTE,
                'saldo_pendiente'     => $esPagoParcial ? round($precioFinal - $montoPagado, 2) : null,
                'fecha_limite_saldo'  => $esPagoParcial ? $request->fecha_limite_saldo : null,
            ]);

            Pago::create([
                'id_cliente'           => $request->id_cliente,
                'id_membresia'         => $membresia->id_membresia,
                'id_membresia_cliente' => $membresiaCliente->id,
                'monto'                => $montoPagado,
                'fecha_pago'           => now()->toDateString(), // SIEMPRE hoy
                'metodo_pago'          => $request->metodo_pago,
                'observaciones'        => $request->observaciones,
                'imagen_qr'            => $rutaImagen,
            ]);

            // El pago recién creado activa la membresía de inmediato — con
            // saldo pendiente o sin él, entra con huella igual.
            $membresiaCliente->update(['estado' => MembresiaCliente::ESTADO_ACTIVA]);
        });

        return redirect()->route('pagos.index')
            ->with('success', 'Pago registrado y membresía activada correctamente.');
    }

    /**
     * Pago del SALDO (cuota 2, Etapa 3): un Pago nuevo, vinculado a la MISMA
     * membresia_cliente, por el saldo EXACTO (no se acepta otro monto — no
     * se abren sub-cuotas). Salda la deuda y reactiva si estaba suspendida;
     * si ya estaba activa (pagó antes del vencimiento del saldo), sigue
     * activa. fecha_fin NUNCA se toca acá.
     *
     * saldo_pendiente pasa a 0 (no null): un 0 exacto es lo que le permite a
     * destroy() reconstruir el monto si este pago se borra por error.
     * fecha_limite_saldo se deja TAL CUAL estaba (no se limpia): es el único
     * dato que le permite a destroy() saber si, al revertir, corresponde
     * volver a 'activa' o a 'suspendida_saldo'. Ninguna otra parte del
     * sistema lee fecha_limite_saldo sin antes chequear saldo_pendiente > 0,
     * así que dejarla puesta en una membresía ya saldada no tiene efecto en
     * nada más.
     */
    public function pagarSaldo(Request $request, MembresiaCliente $membresiaCliente)
    {
        $this->authorize('create', Pago::class);

        if (!$membresiaCliente->tieneSaldoPendiente()) {
            return redirect()->route('pagos.index')
                ->with('error', 'Esta membresía no tiene saldo pendiente.');
        }

        $request->validate([
            'metodo_pago'   => 'required|in:efectivo,QR',
            'observaciones' => 'nullable|string',
            'imagen_qr'     => 'nullable|required_if:metodo_pago,QR|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'imagen_qr.required_if' => 'Debes subir el comprobante para un pago por QR.',
        ]);

        $rutaImagen = $request->hasFile('imagen_qr')
            ? $request->file('imagen_qr')->store('qrs', 'privado')
            : null;

        $cobrado = DB::transaction(function () use ($request, $membresiaCliente, $rutaImagen) {
            // Se vuelve a leer CON bloqueo: la comprobación de arriba puede
            // estar vieja si llegó otra petición al mismo tiempo.
            $actual = MembresiaCliente::withoutGlobalScopes()
                ->whereKey($membresiaCliente->id)
                ->lockForUpdate()
                ->first();

            if (! $actual || ! $actual->tieneSaldoPendiente()) {
                return false;
            }

            Pago::create([
                'id_cliente'           => $actual->id_cliente,
                'id_membresia'         => $actual->id_membresia,
                'id_membresia_cliente' => $actual->id,
                'monto'                => $actual->saldo_pendiente, // exacto, decide el servidor
                'fecha_pago'           => now()->toDateString(),
                'metodo_pago'          => $request->metodo_pago,
                'observaciones'        => $request->observaciones,
                'imagen_qr'            => $rutaImagen,
            ]);

            $actual->update([
                'saldo_pendiente' => 0,
                'estado'          => MembresiaCliente::ESTADO_ACTIVA,
                // fecha_fin: SIN TOCAR — el diseño ya definió que los días
                // suspendida se pierden, la fecha original no se recalcula.
            ]);

            return true;
        });

        if (! $cobrado) {
            if ($rutaImagen) {
                Storage::disk('privado')->delete($rutaImagen);
            }

            return redirect()->route('pagos.index')
                ->with('error', 'Esta membresía no tiene saldo pendiente.');
        }

        return redirect()->route('pagos.index')
            ->with('success', 'Saldo pagado. La membresía quedó activa.');
    }

    /**
     * Sirve el comprobante (imagen_qr) desde el disco PRIVADO.
     * Ruta protegida por rol (personal que gestiona pagos); nunca es URL pública.
     */
    public function comprobante(Pago $pago)
    {
        $this->authorize('view', $pago);

        abort_unless($pago->imagen_qr && Storage::disk('privado')->exists($pago->imagen_qr), 404);

        return Storage::disk('privado')->response($pago->imagen_qr);
    }

    /**
     * Comprobante para el propio cliente (solo puede ver los de SUS pagos).
     * Sin SedeScope: la propiedad del pago es el único control que importa aquí.
     */
    public function miComprobante($idPago)
    {
        $cliente = Cliente::where('id_usuario', Auth::id())->first();

        abort_unless($cliente, 404);

        $pago = Pago::withoutGlobalScope(\App\Models\Scopes\SedeScope::class)
            ->where('id_cliente', $cliente->id_cliente)
            ->findOrFail($idPago);
        abort_unless($pago->imagen_qr && Storage::disk('privado')->exists($pago->imagen_qr), 404);

        return Storage::disk('privado')->response($pago->imagen_qr);
    }

    public function show($id)
    {
        $pago = Pago::with(['cliente.persona', 'membresia', 'membresiaCliente'])->findOrFail($id);
        $this->authorize('view', $pago);

        return view('pagos.show', compact('pago'));
    }

    public function misPagos()
    {
        $cliente = Cliente::where('id_usuario', Auth::id())->first();

        if (!$cliente) {
            return redirect()->back()->with('error', 'No tienes un perfil de cliente asociado.');
        }

        $pagos = Pago::with('membresia')
                    ->where('id_cliente', $cliente->id_cliente)
                    ->orderBy('fecha_pago', 'desc')
                    ->get();

        return view('pagos.mis-pagos', compact('pagos', 'cliente'));
    }

public function edit($id)
{
    $pago = Pago::with(['cliente.persona', 'membresia'])->findOrFail($id);
    $this->authorize('update', $pago);
    $clientes = Cliente::with('persona')->get();
    $membresias = Membresia::all(); // <--- Aquí traemos todas las membresías

    return view('pagos.edit', compact('pago', 'clientes', 'membresias'));
}


    public function update(Request $request, Pago $pago)
    {
        $this->authorize('update', $pago);

        $validated = $request->validate([
            'id_cliente'    => 'required|exists:clientes,id_cliente',
            'id_membresia'  => 'required|exists:membresias,id_membresia',
            'monto'         => 'bail|required|numeric|decimal:0,2|gt:0',
            // La fecha del pago no se edita: se conserva la del registro original.
            // Métodos: solo Efectivo y QR (los históricos con transferencia no se tocan).
            'metodo_pago'   => 'required|in:efectivo,QR',
            'observaciones' => 'nullable|string',
            'imagen_qr'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        // Un pago ligado a una membresía no cambia de cliente ni de plan.
        if ($pago->id_membresia_cliente
            && ((int) $validated['id_cliente'] !== (int) $pago->id_cliente
                || (int) $validated['id_membresia'] !== (int) $pago->id_membresia)) {
            return back()->withErrors(['id_cliente' => 'Este pago pertenece a una membresía: no se puede cambiar su cliente ni su plan.']);
        }

        // El monto cobrado solo lo corrige el Administrador.
        if (! $request->user()->hasRole('Administrador')
            && round((float) $validated['monto'], 2) !== round((float) $pago->monto, 2)) {
            return back()->withErrors(['monto' => 'Solo el Administrador puede cambiar el monto de un pago.']);
        }

        if ($request->hasFile('imagen_qr')) {
            if ($pago->imagen_qr) {
                Storage::disk('privado')->delete($pago->imagen_qr);
            }
            $validated['imagen_qr'] = $request->file('imagen_qr')->store('qrs', 'privado');
        }

        $pago->update($validated);

        return redirect()->route('pagos.index')->with('success', 'Pago actualizado correctamente.');
    }

    /**
     * Al eliminar un pago, qué le pasa a la membresía depende de CUÁL de sus
     * pagos se borra (Pago en 2 Cuotas, Etapa 3 — hoy una membresía tiene
     * como máximo 2: la cuota inicial que la activó, y opcionalmente el
     * saldo). Se distinguen por orden cronológico (id_pago), no hace falta
     * un campo "tipo" nuevo:
     *
     *   - Se borra el PRIMER pago (el único, o la cuota inicial): sin él no
     *     hay nada acreditado — vuelve a pendiente_pago TOTAL, limpiando
     *     saldo_pendiente/fecha_limite_saldo (si quedara un pago de saldo
     *     posterior sin borrar también, es un caso fuera de flujo normal:
     *     un operador borrando pagos fuera de orden — no se intenta adivinar
     *     nada ahí, mismo criterio "vuelve a cero" de siempre).
     *   - Se borra el SEGUNDO pago (el del saldo): se deshace SOLO eso — el
     *     pago inicial y la membresía siguen en pie. El saldo vuelve a ser
     *     exactamente lo que ese pago cubría, y el estado vuelve a lo que
     *     correspondía según la fecha límite (activa si todavía no se había
     *     cumplido, suspendida_saldo si ya estaba vencida).
     */
    public function destroy(Pago $pago)
    {
        $this->authorize('delete', $pago);

        try {
            DB::transaction(function () use ($pago) {
            if ($pago->id_membresia_cliente) {
                $membresiaCliente = MembresiaCliente::find($pago->id_membresia_cliente);

                if ($membresiaCliente) {
                    $primerPago = $membresiaCliente->pagos()->orderBy('id_pago')->first();
                    $esElPagoInicial = $primerPago && $primerPago->id_pago === $pago->id_pago;

                    if ($esElPagoInicial) {
                        $hayPagoDeSaldo = $membresiaCliente->pagos()
                            ->where('id_pago', '!=', $pago->id_pago)
                            ->exists();

                        if ($hayPagoDeSaldo) {
                            throw new \RuntimeException('saldo_primero');
                        }

                        $membresiaCliente->update([
                            'estado'             => MembresiaCliente::ESTADO_PENDIENTE,
                            'saldo_pendiente'    => null,
                            'fecha_limite_saldo' => null,
                        ]);
                    } else {
                        $seguiaVigenteElPlazo = $membresiaCliente->fecha_limite_saldo === null
                            || $membresiaCliente->fecha_limite_saldo->toDateString() >= now()->toDateString();

                        $membresiaCliente->update([
                            'saldo_pendiente' => $pago->monto,
                            'estado'          => $seguiaVigenteElPlazo
                                ? MembresiaCliente::ESTADO_ACTIVA
                                : MembresiaCliente::ESTADO_SUSPENDIDA_SALDO,
                        ]);
                    }
                }
            }

            $pago->delete();
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'saldo_primero') {
                return back()->with('error', 'Primero eliminá el pago del saldo. No se puede borrar el pago inicial mientras quede el segundo pago.');
            }

            throw $e;
        }

        return redirect()->route('pagos.index')
            ->with('success', 'Pago eliminado correctamente.');
    }
}
