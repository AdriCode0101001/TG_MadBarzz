<?php

use App\Http\Controllers\AdministradorController;
use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\AsistenciaManualController;
use App\Http\Controllers\AsistenciaQrController;
use App\Http\Controllers\AvisoController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\CalendarioMusculoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ClientePortalController;
use App\Http\Controllers\ContenidoHomeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DescuentoController;
use App\Http\Controllers\EjercicioController;
use App\Http\Controllers\EntrenadorController;
use App\Http\Controllers\GrupoMuscularController;
use App\Http\Controllers\HorarioEntrenadorController;
use App\Http\Controllers\HuellaController;
use App\Http\Controllers\ImagenHomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LoginLockoutController;
use App\Http\Controllers\MembresiaClienteController;
use App\Http\Controllers\MembresiaController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromocionController;
use App\Http\Controllers\QrPagoController;
use App\Http\Controllers\RecepcionistaController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\RutinaController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VentanaEnrolamientoController;
use App\Models\Membresia;
use App\Models\Sede;
use App\Services\ContenidoHomeService;
use App\Services\EntrenadorPublicoService;
use App\Services\HorarioEntrenadorPublicoService;
use App\Services\ImagenHomeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// -----------------------------------------------------------------------
// Página de inicio pública: home real en diseño GymOn dark. La home vieja
// (welcome.blade.php) queda sin usar pero sin borrar, por si hace falta
// volver atrás — ningún route apunta a ella.
// -----------------------------------------------------------------------
Route::get('/', function () {
    $contenidoHome = new ContenidoHomeService;
    $waLink = $contenidoHome->whatsappLink();
    $membresias = Membresia::orderBy('precio')->get();

    // Horario real de entrenadores (Parte 2): arma la grilla pública a
    // partir de lo que el Admin cargó en el panel privado. Sin caché — lee
    // la BD en cada visita. "Sede Principal" (id 1): la home pública
    // todavía no distingue entre sedes.
    $horarioServicio = new HorarioEntrenadorPublicoService;
    $diasHorario = HorarioEntrenadorPublicoService::DIAS;
    $franjasHorario = $horarioServicio->franjas();
    $idSedePrincipal = (int) (Sede::orderBy('id_sede')->value('id_sede') ?: 1);
    $gridHorario = $horarioServicio->grid($idSedePrincipal);

    // Imágenes de contenido de la home (hero, servicios, CTA, etc.): las que
    // el Admin subió desde "Imágenes de la Home", o el placeholder de
    // siempre si todavía no cargó nada para esa clave.
    $imagenesHome = new ImagenHomeService;

    // Entrenadores activos con foto real (o null si no tienen), para el
    // marquee de la home. Mismo criterio de sede que el horario (Sede
    // Principal, id 1) — se actualiza solo al agregar/editar/desactivar un
    // entrenador o cambiarle la foto, sin tocar código.
    $entrenadoresPublicos = (new EntrenadorPublicoService)->activos($idSedePrincipal);

    return view('welcome-gymon', compact('waLink', 'contenidoHome', 'membresias', 'diasHorario', 'franjasHorario', 'gridHorario', 'imagenesHome', 'entrenadoresPublicos'));
})->name('home');

// Foto pública de un entrenador (home): sin auth a propósito, ver
// EntrenadorController::fotoPublica.
Route::get('entrenadores/{entrenador}/foto', [EntrenadorController::class, 'fotoPublica'])->name('entrenadores.foto_publica');

// Páginas legales (Grupo 3, parte 1): públicas, contenido leído en vivo
// desde docs/BORRADOR_*.md — ver LegalController.
Route::get('/privacidad', [LegalController::class, 'privacidad'])->name('legal.privacidad');
Route::get('/terminos', [LegalController::class, 'terminos'])->name('legal.terminos');

// Telegram confirma el chat del cliente. Sin sesión: la pide el bot, no el navegador.
Route::post('/telegram/webhook', TelegramWebhookController::class)->name('telegram.webhook');

// -----------------------------------------------------------------------
// Redirects de compatibilidad: estas URLs eran de la home vieja o de la
// vista previa mientras el diseño GymOn dark no era la parte pública real.
// Ahora que "/" y "/login" YA muestran ese diseño, quedan como
// alias en vez de borrarlas (por si alguien las tiene guardadas).
// -----------------------------------------------------------------------
Route::redirect('/public', '/', 301); // home vieja (layouts.public / welcome.blade.php, ya eliminadas)
Route::redirect('/preview-gymon', '/', 301);
Route::redirect('/preview-registro', '/login', 301);
Route::redirect('/preview-login-registro', '/login', 301);

// -----------------------------------------------------------------------
// Autenticación (Breeze): login/logout/password viven SOLO en
// routes/auth.php (requerido al final de este archivo) — ahí están
// envueltas en el middleware 'guest'/'auth' correcto. No duplicar acá.
// -----------------------------------------------------------------------

// -----------------------------------------------------------------------
// Dashboard — dispatcher y vistas por rol
// -----------------------------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        if (Auth::user()->hasRole('Cliente')) {
            return redirect()->route('dashboard.cliente');
        }

        return redirect()->route('dashboard.index');
    })->name('dashboard');

    // El panel del personal lista datos de clientes: nunca con solo 'auth'.
    Route::get('/dashboard/index', [DashboardController::class, 'index'])->name('dashboard.index')->middleware('role:Administrador,Recepcionista,Entrenador');
    // 'verified': SOLO en la del cliente. Es la que ve justo después de
    // loguearse/registrarse, así que es el punto en el que Laravel debe
    // desviarlo a "Verificá tu correo" si todavía no confirmó — el resto del
    // personal (index/entrenador) no lleva esta restricción.
    Route::get('/dashboard/cliente', [DashboardController::class, 'cliente'])->name('dashboard.cliente')->middleware('verified');
    Route::get('/dashboard/entrenador', [DashboardController::class, 'entrenador'])->name('dashboard.entrenador')->middleware('role:Administrador,Entrenador');
});

// -----------------------------------------------------------------------
// Perfil de usuario (cualquier rol autenticado)
// -----------------------------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy')->middleware('throttle:6,1');
});

// Foto de perfil servida desde el disco privado (solo usuarios logueados)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('usuario/{user}/foto', [UserController::class, 'foto'])->name('usuario.foto');
});

// -----------------------------------------------------------------------
// NOTA DE SEGURIDAD (hallazgo 4.1 de la auditoría, corregido): acá existía
// una ruta genérica GET /archivos/privados/{path} que servía CUALQUIER
// archivo del disco 'privado' verificando solo que el usuario estuviera
// logueado (auth), sin chequear que el archivo le perteneciera — cualquier
// Cliente podía potencialmente descargar comprobantes de pago o fotos de
// perfil de OTROS si conocía/adivinaba la ruta. Se eliminó por ser código
// muerto (no la usaba ninguna vista ni controlador) e inseguro. Las
// descargas legítimas de archivos privados YA tienen su propia ruta con
// verificación de propiedad: PagoController::comprobante()/miComprobante()
// (comprobantes), QrPagoController::imagen() (QR de pago),
// EntrenadorController/UserController (fotos de perfil).
// -----------------------------------------------------------------------

// -----------------------------------------------------------------------
// Solo Administrador
// -----------------------------------------------------------------------
Route::middleware(['auth', 'role:Administrador'])->group(function () {
    // 'show' de roles: el método existe pero es un stub vacío heredado del
    // scaffold de Laravel (nunca se implementó, sin vista, sin link a él en
    // ningún lado) — devuelve null y no arma una respuesta válida.
    Route::resource('roles', RolController::class)->except(['show']);
    // 'show': ninguno de estos 4 tiene controller method ni vista propia
    // (nunca los usó ningún link del panel — confirmado sin referencias en
    // todo el código) — Route::resource() lo registra por defecto y, sin
    // excluirlo, la URL quedaba viva pero tiraba 500 (BadMethodCallException)
    // ante cualquiera que la visitara a mano. La pantalla de detalle real es
    // "Editar" (ya cargada) o, para Clientes, clientes.show (ese sí existe).
    // CUENTAS DE ACCESO: estas pantallas cambian correo y contraseña de
    // cualquiera (incluido el propio Admin, "Mi perfil"), así que además
    // piden volver a escribir la contraseña (password.confirm). Toda pantalla
    // nueva que toque cuentas tiene que ir DENTRO de este grupo.
    Route::middleware('password.confirm')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::resource('administradores', AdministradorController::class)->except(['show']);
        Route::resource('entrenadores', EntrenadorController::class)->except(['show']);
        Route::resource('recepcionistas', RecepcionistaController::class)->except(['show']);

        // Tokens del agente biométrico: dan acceso a las huellas de una sede.
        Route::get('tokens-agente', [AgentTokenController::class, 'index'])->name('agent_tokens.index');
        Route::post('tokens-agente/{agent_token}/renovar', [AgentTokenController::class, 'renovar'])->name('agent_tokens.renovar');
        Route::post('tokens-agente/{agent_token}/regenerar', [AgentTokenController::class, 'regenerar'])->name('agent_tokens.regenerar');
    });
    Route::resource('personas', PersonaController::class)->except(['show']);
    // 'parameters': Laravel singulariza mal "promociones" (asume inglés y le
    // queda "promocione", visible antes en `route:list`) — el método
    // edit/update/destroy(Promocion $promocion) del controlador espera
    // literalmente "$promocion", así que el binding implícito no encontraba
    // coincidencia por NOMBRE y el contenedor terminaba inyectando un
    // Promocion vacío sin persistir (nunca un 404, nunca el registro real)
    // en vez de resolverlo — "Editar" quedaba en blanco y tiraba 500 al
    // armar la URL de guardar, y Actualizar/Borrar operaban sobre ese
    // modelo vacío en lugar de la promoción real. Forzar el nombre lo
    // arregla en los tres a la vez.
    Route::resource('promociones', PromocionController::class)
        ->except(['show'])
        ->parameters(['promociones' => 'promocion']);

    // GESTIÓN del catálogo (crear/editar/borrar tipos de membresía y
    // descuentos): SOLO Admin. El listado (index) es de solo lectura
    // para todo el personal (ver grupo de los tres roles más abajo).
    Route::resource('membresias', MembresiaController::class)->except(['index', 'show']);
    Route::resource('descuentos', DescuentoController::class)->except(['index', 'show']);

    // Catálogo de grupos musculares (base del futuro calendario de rutinas):
    // SOLO Admin gestiona. El listado (index) es de solo lectura para todo
    // el personal (ver grupo de los tres roles más abajo).
    Route::resource('grupos_musculares', GrupoMuscularController::class)
        ->except(['index', 'show'])
        ->parameters(['grupos_musculares' => 'grupo_muscular']);

    // Calendario mensual de grupos musculares (Etapa 2 del módulo de
    // rutinas): SOLO Admin por ahora. Entrenador y Cliente lo consumirán
    // en etapas siguientes (aún no tienen ninguna ruta de lectura aquí).
    Route::get('calendario-musculos', [CalendarioMusculoController::class, 'index'])->name('calendario_musculos.index');
    Route::put('calendario-musculos/dia/{fecha}', [CalendarioMusculoController::class, 'asignarDia'])
        ->where('fecha', '\d{4}-\d{2}-\d{2}')
        ->name('calendario_musculos.dia');
    Route::post('calendario-musculos/patron', [CalendarioMusculoController::class, 'aplicarPatron'])->name('calendario_musculos.patron');

    // Horario semanal BASE de entrenadores (Parte 1: solo gestión). El
    // listado (index) es de solo lectura para Recepcionista/Entrenador
    // también (ver grupo de los tres roles más abajo) — solo Admin puede
    // guardar. Guardado GENERAL: la grilla entera se arma en pantalla sin
    // persistir nada, y este único endpoint guarda las 84 casillas juntas.
    Route::post('horarios-entrenadores/guardar', [HorarioEntrenadorController::class, 'guardar'])
        ->name('horarios_entrenadores.guardar');

    // Catálogo de ejercicios (importado del dataset externo): listado de
    // solo lectura para verificar la importación. Armar rutinas con esto es
    // una etapa posterior; por ahora, solo el Administrador lo ve.
    Route::get('ejercicios', [EjercicioController::class, 'index'])->name('ejercicios.index');

    // GESTIÓN DE PERSONAL (entrenadores y recepcionistas): SOLO
    // Administrador, y va más arriba, en el grupo "CUENTAS DE ACCESO".
    // Recepcionista y Entrenador siguen gestionando CLIENTES y PAGOS.

    // Borrado de huellas dactilares (Grupo 2 / Etapa 3 de la auditoría de
    // privacidad): dato biométrico, derecho al olvido — solo Admin, y la
    // protección real es este middleware de ruta, no el botón oculto en la
    // vista. Ver HuellaController (borrado REAL con forceDelete()).
    Route::delete('clientes/{cliente}/huellas/{huella}', [HuellaController::class, 'destroy'])->name('clientes.huellas.destroy');
    Route::delete('clientes/{cliente}/huellas', [HuellaController::class, 'destroyTodas'])->name('clientes.huellas.destroy_todas');

    // QR de pago único del gimnasio: solo el Administrador lo configura/reemplaza
    Route::get('configuracion/qr-pago', [QrPagoController::class, 'edit'])->name('qr_pago.edit');
    Route::post('configuracion/qr-pago', [QrPagoController::class, 'update'])->name('qr_pago.update');

    // Imágenes de contenido de la home pública (hero, servicios, CTA, etc.):
    // solo el Administrador las sube/reemplaza. Disco 'public' (a diferencia
    // del QR de pago, estas SÍ deben ser accesibles por URL directa desde
    // welcome-gymon.blade.php). Sin subir nada, la home sigue usando los
    // placeholders de siempre (ver ImagenHomeService).
    Route::get('configuracion/imagenes-home', [ImagenHomeController::class, 'index'])->name('configuracion.imagenes_home.index');
    Route::post('configuracion/imagenes-home/{clave}', [ImagenHomeController::class, 'update'])->name('configuracion.imagenes_home.update');

    // Textos y enlaces editables de la home (publicación de Instagram, redes,
    // contacto, WhatsApp): solo el Administrador. Sin ruta de borrado a
    // propósito — la publicación de Instagram siempre tiene que existir.
    Route::get('configuracion/contenido-home', [ContenidoHomeController::class, 'edit'])->name('configuracion.contenido_home.edit');
    Route::post('configuracion/contenido-home', [ContenidoHomeController::class, 'update'])->name('configuracion.contenido_home.update');

    // Bitácora de Auditoría (Etapa 3): historial de activity_log, solo lectura,
    // exclusivo del Administrador — la protección real es este middleware de
    // ruta, el ítem del menú (oculto para otros roles) es solo cosmético.
    Route::get('bitacora', [BitacoraController::class, 'index'])->name('bitacora.index');

    // Bloqueos de login (bloqueo progresivo por intentos fallidos): solo
    // ver/desbloquear, exclusivo del Administrador. El bloqueo real lo
    // aplica LoginRequest/LoginLockoutService para CUALQUIER rol que falle
    // el login — esto es solo la consola para liberarlo manualmente.
    Route::resource('login_lockouts', LoginLockoutController::class)->only(['index']);
    // Desbloquear pide confirmar la contraseña: si no, una sesión robada
    // borraba su propio bloqueo y seguía adivinando en /confirm-password.
    Route::delete('login_lockouts/{login_lockout}', [LoginLockoutController::class, 'destroy'])
        ->middleware('password.confirm')
        ->name('login_lockouts.destroy');
});

// -----------------------------------------------------------------------
// Administrador + Recepcionista
// -----------------------------------------------------------------------
Route::middleware(['auth', 'role:Administrador,Recepcionista'])->group(function () {
    // (La gestión de personal —entrenadores/recepcionistas— pasó al grupo
    // "Solo Administrador".)

    // Una notificación es un envío ya hecho (registro de un WhatsApp/email
    // mandado) — no hay "editar" un mensaje que ya se envió. 'show',
    // 'edit', 'update' y 'destroy' se excluyen: NotificacionController
    // nunca tuvo esos métodos (ni vistas propias) y nada los enlaza —
    // dejarlos registrados los deja vivos como 500 en espera.
    Route::resource('notificaciones', NotificacionController::class)
        ->only(['index', 'create', 'store']);
    Route::get('/notificaciones/enviar', [NotificacionController::class, 'showForm'])->name('notificaciones.form');
    Route::post('/notificaciones/enviar', [NotificacionController::class, 'sendWhatsapp'])->name('notificaciones.sendWhatsapp');

    // Avisos: distinto de "Notificaciones" (WhatsApp a un cliente puntual) —
    // un aviso se crea UNA vez y queda dirigido a TODOS los clientes; lo ven
    // en su portal (campanita, Etapa 2, todavía no construida). Sin 'edit'/
    // 'update': igual que el QR de pago, "reemplazar" no aplica acá — se
    // retira (soft delete) y se manda uno nuevo si hace falta corregir algo.
    Route::resource('avisos', AvisoController::class)->only(['index', 'create', 'store', 'destroy']);

    // Autorizar que el agente biométrico grabe o reemplace la huella de UN
    // cliente durante 15 minutos. Sin esto, la API rechaza el enrolamiento.
    Route::post('clientes/{cliente}/enrolamiento', [VentanaEnrolamientoController::class, 'store'])->name('clientes.enrolamiento.abrir');
    Route::delete('clientes/{cliente}/enrolamiento', [VentanaEnrolamientoController::class, 'destroy'])->name('clientes.enrolamiento.cerrar');

    // Registro MANUAL de asistencia (último recurso si fallan huella y QR).
    // Solo Administrador y Recepcionista; el Entrenador no.
    Route::post('clientes/{cliente}/asistencia-manual', [AsistenciaManualController::class, 'store'])->name('clientes.asistencia_manual');

    // El Entrenador no borra clientes ni edita/borra pagos (solo registra)
    Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->name('clientes.destroy');
    Route::resource('pagos', PagoController::class)->only(['edit', 'update', 'destroy']);

    // Corregir o borrar una membresía asignada: el Entrenador NO (podía
    // cambiar de plan sin cobrar).
    Route::resource('membresia_cliente', MembresiaClienteController::class)->only(['edit', 'update', 'destroy']);
});

// -----------------------------------------------------------------------
// Administrador + Recepcionista + Entrenador
// -----------------------------------------------------------------------
Route::middleware(['auth', 'role:Administrador,Recepcionista,Entrenador'])->group(function () {
    Route::get('asistencias-qr', [AsistenciaQrController::class, 'index'])->name('asistencias.qr');
    Route::post('asistencias-qr', [AsistenciaQrController::class, 'registrar'])->name('asistencias.qr.registrar');

    // Imagen del QR de pago (disco privado): la ven quienes cobran (Registrar Pago)
    Route::get('qr-pago/imagen', [QrPagoController::class, 'imagen'])->name('qr_pago.imagen');

    // Membresías de Clientes: acá SOLO el listado (editar/borrar tienen
    // permisos más estrictos, ver grupos de arriba). Asignar una
    // membresía nueva ya no existe como flujo suelto — la ÚNICA forma de
    // dársela a un cliente es "Registrar Pago" (crea la asignación y su pago
    // vinculado en un solo paso, dejándola activa de inmediato).
    // 'show' también se excluye: nunca tuvo vista propia (nada la enlaza) y,
    // sin 'create' registrada como ruta estática, /membresia_cliente/create
    // caería en el comodín {membresia_cliente} de 'show' y rompería.
    Route::resource('membresia_cliente', MembresiaClienteController::class)->only(['index']);

    // Clientes: los tres roles ven/crean/editan (borrar: Admin + Recepcionista)
    Route::resource('clientes', ClienteController::class)->except(['destroy']);

    // NOTA DE SEGURIDAD (hallazgo 8.4 de la auditoría, corregido): acá
    // existía Route::resource('asistencias', AsistenciaController::class),
    // con un flujo de registro de asistencia por huella digital en TEXTO
    // PLANO (Cliente::where('huella_digital', $request->huella_digital)),
    // sin límite de intentos ni validación de formato — un resabio de ANTES
    // del agente biométrico C# actual. Se eliminó: estaba desconectado del
    // menú (el enlace estaba comentado en layouts/private.blade.php),
    // ningún cliente tenía huella_digital poblado, y los flujos reales de
    // asistencia (QR vía AsistenciaQrController, agente C# vía
    // BiometriaController::registrarAsistencia — ambos con
    // AsistenciaService) son totalmente independientes de este código.
    // "Mis Asistencias" del cliente (misAsistencias, más abajo) no depende
    // de nada de esto tampoco.

    // Pagos: los tres roles registran (editar/borrar: Admin + Recepcionista)
    Route::resource('pagos', PagoController::class)->only(['index', 'create', 'store', 'show']);
    // Comprobante de pago (imagen privada): solo personal, nunca URL pública
    Route::get('pagos/{pago}/comprobante', [PagoController::class, 'comprobante'])->name('pagos.comprobante');
    // Pago en 2 Cuotas (Etapa 3): registrar el pago del SALDO pendiente de
    // una membresía. Mismos roles que "Registrar Pago" — es el mismo flujo.
    Route::post('pagos/saldo/{membresiaCliente}', [PagoController::class, 'pagarSaldo'])->name('pagos.saldo');

    // Catálogo en SOLO LECTURA para todo el personal (gestión: solo Admin)
    Route::get('membresias', [MembresiaController::class, 'index'])->name('membresias.index');
    Route::get('descuentos', [DescuentoController::class, 'index'])->name('descuentos.index');
    Route::get('grupos_musculares', [GrupoMuscularController::class, 'index'])->name('grupos_musculares.index');

    // Horario semanal de entrenadores: solo lectura para Recepcionista y
    // Entrenador (les sirve para saber quién cubre cada franja); guardar
    // cambios sigue siendo exclusivo del Administrador (ver grupo de arriba).
    Route::get('horarios-entrenadores', [HorarioEntrenadorController::class, 'index'])->name('horarios_entrenadores.index');
});

// -----------------------------------------------------------------------
// Rutinas (Etapa 3 del módulo de rutinas): el Entrenador arma SU rutina
// para un día del calendario; el Admin arma la suya y puede borrar la de
// cualquiera. La Recepcionista, por ahora, no arma rutinas.
// -----------------------------------------------------------------------
Route::middleware(['auth', 'role:Administrador,Entrenador'])->group(function () {
    Route::get('rutinas', [RutinaController::class, 'index'])->name('rutinas.index');
    Route::get('rutinas/dia/{fecha}', [RutinaController::class, 'edit'])
        ->where('fecha', '\d{4}-\d{2}-\d{2}')
        ->name('rutinas.edit');
    Route::put('rutinas/dia/{fecha}', [RutinaController::class, 'update'])
        ->where('fecha', '\d{4}-\d{2}-\d{2}')
        ->name('rutinas.update');
    Route::get('rutinas/{rutina}', [RutinaController::class, 'show'])->whereNumber('rutina')->name('rutinas.show');
    Route::delete('rutinas/{rutina}', [RutinaController::class, 'destroy'])->whereNumber('rutina')->name('rutinas.destroy');
});

// -----------------------------------------------------------------------
// Rutas exclusivas del Cliente (su propio historial + Telegram)
// 'verified': todo el portal del cliente (membresía, rutina, pagos,
// asistencias, carnet, Telegram) requiere correo verificado. Un cliente
// auto-registrado sin verificar puede loguearse, pero cualquiera de estas
// rutas lo manda a la pantalla "Verificá tu correo" en vez de mostrarle
// contenido — no hay acceso parcial al portal.
// -----------------------------------------------------------------------
Route::middleware(['auth', 'role:Cliente', 'verified'])->group(function () {
    Route::get('mis-asistencias', [AsistenciaController::class, 'misAsistencias'])->name('asistencias.mis');
    Route::get('mis-pagos', [PagoController::class,       'misPagos'])->name('pagos.mis-pagos');
    Route::get('mis-pagos/{pago}/comprobante', [PagoController::class, 'miComprobante'])->name('pagos.mis.comprobante');
    Route::get('mi-membresia', [ClientePortalController::class, 'miMembresia'])->name('portal.membresia');
    Route::get('mi-rutina', [ClientePortalController::class, 'miRutina'])->name('portal.rutina');

    Route::get('/portal/carnet/descargar', [ClientePortalController::class, 'descargarCarnet'])->name('portal.carnet.descargar');

    Route::post('/portal/telegram/vincular', [ClientePortalController::class, 'vincularTelegram'])->name('portal.telegram.vincular');
    Route::delete('/portal/telegram/desvincular', [ClientePortalController::class, 'desvincularTelegram'])->name('portal.telegram.desvincular');

    // Campanita de Avisos (Etapa 3): marca TODOS los no leídos del cliente
    // logueado como leídos. Se llama por fetch() al abrir la campanita
    // (layouts/private.blade.php) — mismo grupo/middleware que el resto del
    // portal, así que Admin/Recepcionista/Entrenador reciben 403 acá igual.
    Route::post('/portal/avisos/marcar-leidos', [ClientePortalController::class, 'marcarAvisosLeidos'])->name('portal.avisos.marcar_leidos');

    // Web Push (Etapa 1, solo backend — el botón real es la Etapa 2): guardar
    // y borrar la suscripción del navegador/dispositivo actual. Mismo grupo
    // que el resto del portal, así que solo Cliente puede llamarlas.
    Route::post('/portal/push/suscribir', [ClientePortalController::class, 'guardarSuscripcionPush'])->name('portal.push.suscribir');
    Route::post('/portal/push/desuscribir', [ClientePortalController::class, 'eliminarSuscripcionPush'])->name('portal.push.desuscribir');
});

// -----------------------------------------------------------------------
// Reportes — solo Administrador
// -----------------------------------------------------------------------
Route::prefix('reportes')->name('reportes.')->middleware(['auth', 'role:Administrador'])->group(function () {
    Route::get('clientes-estado', [ReporteController::class, 'clientesEstado'])->name('clientes.estado');
    Route::get('clientes-estado/pdf', [ReporteController::class, 'exportClientesEstadoPDF'])->name('clientes.estado.pdf');
    Route::get('clientes-nuevos', [ReporteController::class, 'clientesNuevos'])->name('clientes.nuevos');
    Route::get('clientes-nuevos/pdf', [ReporteController::class, 'exportClientesNuevosPDF'])->name('clientes.nuevos.pdf');
    Route::get('clientes-membresia-vencida', [ReporteController::class, 'clientesMembresiaVencida'])->name('clientes.membresia_vencida');
    Route::get('clientes-membresia-vencida/pdf', [ReporteController::class, 'exportClientesMembresiaVencidaPDF'])->name('clientes.membresia_vencida.pdf');
    Route::get('pagos-por-mes', [ReporteController::class, 'pagosPorMes'])->name('pagos.mes');
    Route::get('pagos-por-mes/pdf', [ReporteController::class, 'exportPagosPorMesPDF'])->name('pagos.mes.pdf');
});

// -----------------------------------------------------------------------
// Push notifications: se rehará correctamente en una fase posterior.
// -----------------------------------------------------------------------

require __DIR__.'/auth.php';
