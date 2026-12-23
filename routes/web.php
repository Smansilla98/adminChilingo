<?php

use App\Http\Controllers\AccesosController;
use App\Http\Controllers\AlumnoController;
use App\Http\Controllers\AparienciaController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AyudaController;
use App\Http\Controllers\BecaController;
use App\Http\Controllers\BibliotecaAdminController;
use App\Http\Controllers\BibliotecaPublicController;
use App\Http\Controllers\BloqueController;
use App\Http\Controllers\BloqueHorarioController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\CobroCuotaController;
use App\Http\Controllers\ComprobanteCuotaAlumnoGestionController;
use App\Http\Controllers\ComprobanteCuotaAlumnoPublicController;
use App\Http\Controllers\ComunidadAgendaController;
use App\Http\Controllers\ContextoController;
use App\Http\Controllers\CuotaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscografiaController;
use App\Http\Controllers\DisenoEditorController;
use App\Http\Controllers\EstadoSistemaController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\FacturacionMensualController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\HubSearchController;
use App\Http\Controllers\InventarioItemController;
use App\Http\Controllers\InventarioPublicoController;
use App\Http\Controllers\MedioDisenoController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\MiCuotaController;
use App\Http\Controllers\NotificacionWebController;
use App\Http\Controllers\OperativoController;
use App\Http\Controllers\OrdenCompraController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PartituraController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\PlanComprasController;
use App\Http\Controllers\ProfesorController;
use App\Http\Controllers\ProfesorPagoCuotaController;
use App\Http\Controllers\ProgramaController;
use App\Http\Controllers\ProgramaEdicionController;
use App\Http\Controllers\ProgramaGestionController;
use App\Http\Controllers\ProgramaPartiturasController;
use App\Http\Controllers\RecordatorioChatbotController;
use App\Http\Controllers\RecordatorioMailController;
use App\Http\Controllers\RecordatorioWhatsAppController;
use App\Http\Controllers\RecuperarClaveController;
use App\Http\Controllers\RegistroAlumnoController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\SaludController;
use App\Http\Controllers\SedeController;
use App\Http\Controllers\SedesMapaController;
use App\Http\Controllers\SeguimientoPedagogicoController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\TwilioWhatsAppStatusController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VillaGesellCalendarioController;
use App\Http\Controllers\VillaGesellController;
use App\Http\Controllers\VillaGesellGastoController;
use App\Http\Controllers\VillaGesellInscriptoController;
use App\Http\Controllers\VillaGesellInsumoController;
use App\Models\Bloque;
use Illuminate\Support\Facades\Route;

// Carga pública de comprobante de cuota (sin sesión)
Route::prefix('pagar-cuota')->middleware('throttle:20,1')->group(function () {
    Route::get('/comprobante', [ComprobanteCuotaAlumnoPublicController::class, 'create'])->name('comprobante-cuota-public.create');
    Route::post('/comprobante', [ComprobanteCuotaAlumnoPublicController::class, 'store'])->middleware('throttle:6,1')->name('comprobante-cuota-public.store');
    Route::get('/api/periodos', [ComprobanteCuotaAlumnoPublicController::class, 'apiPeriodos'])->name('comprobante-cuota-public.api.periodos');
    Route::get('/api/bloques', [ComprobanteCuotaAlumnoPublicController::class, 'apiBloques'])->name('comprobante-cuota-public.api.bloques');
    Route::get('/api/alumnos', [ComprobanteCuotaAlumnoPublicController::class, 'apiAlumnos'])->middleware('throttle:comprobante-publico-dni')->name('comprobante-cuota-public.api.alumnos');
    Route::get('/api/alumno-otros-bloques', [ComprobanteCuotaAlumnoPublicController::class, 'apiOtrosBloquesAlumno'])->middleware('throttle:12,1')->name('comprobante-cuota-public.api.alumno-otros-bloques');
});

Route::get('/agenda', [ComunidadAgendaController::class, 'index'])->middleware('throttle:60,1')->name('comunidad.agenda');
Route::get('/tambor/{codigo}', [InventarioPublicoController::class, 'show'])
    ->middleware('throttle:40,1')
    ->where('codigo', '[A-Za-z0-9._-]{2,40}')
    ->name('inventario.publico');

// Archivos de Diseño en el disco persistente, con las URL de siempre (ver MediosDiseno).
Route::get('/storage/disenos/{path}', MedioDisenoController::class)
    ->where('path', '.*')
    ->middleware('throttle:600,1')
    ->name('disenos.medio');

Route::post('/webhooks/mercadopago', MercadoPagoWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.mercadopago');
Route::post('/webhooks/twilio/whatsapp-status', TwilioWhatsAppStatusController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.twilio.whatsapp-status');

Route::get('/salud', SaludController::class)->name('salud');

Route::view('/privacidad', 'legal.privacy')
    ->middleware('throttle:60,1')
    ->name('privacy');

// Eliminar la cuenta: página pública para la ficha de Google Play (cómo hacerlo, qué se borra y qué se conserva)
// y pedido a administración para quien no puede entrar.
Route::get('/eliminar-cuenta', [\App\Http\Controllers\EliminarCuentaController::class, 'info'])
    ->middleware('throttle:60,1')
    ->name('cuenta.eliminar.info');
Route::post('/eliminar-cuenta', [\App\Http\Controllers\EliminarCuentaController::class, 'solicitar'])
    ->middleware('throttle:eliminar-cuenta')
    ->name('cuenta.eliminar.solicitud');

// Biblioteca pública (sin login)
Route::prefix('biblioteca')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [BibliotecaPublicController::class, 'index'])->name('biblioteca.index');
    Route::get('/subir', [BibliotecaPublicController::class, 'create'])->name('biblioteca.create');
    Route::post('/', [BibliotecaPublicController::class, 'store'])->middleware('throttle:10,1')->name('biblioteca.store');
    Route::get('/{bibliotecaItem}/archivo', [BibliotecaPublicController::class, 'archivo'])->name('biblioteca.archivo')->whereNumber('bibliotecaItem');
    Route::get('/{bibliotecaItem}/miniatura', [BibliotecaPublicController::class, 'miniatura'])->name('biblioteca.miniatura')->whereNumber('bibliotecaItem');
    Route::get('/{bibliotecaItem}', [BibliotecaPublicController::class, 'show'])->name('biblioteca.show')->whereNumber('bibliotecaItem');
});

require __DIR__.'/archivo.php';

// Programa y partituras públicos (lectura, como la biblioteca)
Route::prefix('programa')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [ProgramaController::class, 'index'])->name('programa.index');
    Route::get('/partituras', [ProgramaPartiturasController::class, 'partiturasIndex'])->name('programa.partituras.index');
    Route::get('/recursos', [\App\Http\Controllers\ProgramaRecursosController::class, 'index'])->name('programa.recursos.index');
    Route::get('/recursos/{programaRitmo:slug}', [\App\Http\Controllers\ProgramaRecursosController::class, 'show'])->name('programa.recursos.show');
    Route::get('/discografia', [DiscografiaController::class, 'index'])->name('programa.discos.index');
    Route::get('/discografia/{disco}', [DiscografiaController::class, 'show'])->name('programa.discos.show');
    Route::get('/discografia/{disco}/portada', [DiscografiaController::class, 'portada'])->name('programa.discos.portada');
    Route::get('/sedes', SedesMapaController::class)->name('programa.sedes');
    // Estudio: kit de batucada (teclado, pantalla o MIDI), mezclador, metrónomo y reproductor.
    Route::get('/estudio', [\App\Http\Controllers\EstudioController::class, 'index'])->name('programa.estudio');
    // Material de cada toque: pide cuenta; un alumno ve hasta el año que cursa.
    Route::middleware('material')->group(function () {
        Route::get('/toque/{programaRitmo:slug}', [ProgramaController::class, 'showToque'])->name('programa.toque.show');
        Route::get('/toque/{programaRitmo:slug}/archivo', [ProgramaController::class, 'descargarMedio'])->name('programa.toque.archivo');
        Route::get('/toque/{programaRitmo:slug}/parte/{instrumento}', [PartituraController::class, 'parte'])->name('programa.toque.parte');
        Route::get('/toque/{programaRitmo:slug}/estudio', [\App\Http\Controllers\EstudioController::class, 'toque'])->name('programa.toque.estudio');
        Route::get('/toque/{programaRitmo:slug}/editor', [PartituraController::class, 'editor'])->name('programa.toque.editor');
        Route::post('/toque/{programaRitmo:slug}/editor', [PartituraController::class, 'guardar'])
            ->middleware(['throttle:20,1', 'edicion.programa'])
            ->name('programa.toque.editor.guardar');
        Route::post('/toque/{programaRitmo:slug}/editor/borrador', [PartituraController::class, 'guardarBorrador'])
            ->middleware(['throttle:60,1', 'edicion.programa'])
            ->name('programa.toque.editor.borrador');
        Route::delete('/toque/{programaRitmo:slug}/editor/borrador', [PartituraController::class, 'descartarBorrador'])
            ->middleware(['throttle:20,1', 'edicion.programa'])
            ->name('programa.toque.editor.borrador.descartar');
        Route::get('/toque/{programaRitmo:slug}/editor/versiones', [PartituraController::class, 'versiones'])->name('programa.toque.editor.versiones');
        Route::get('/toque/{programaRitmo:slug}/editor/versiones/{numero}', [PartituraController::class, 'version'])->whereNumber('numero')->name('programa.toque.editor.version');
        Route::post('/toque/{programaRitmo:slug}/editor/referencia', [PartituraController::class, 'subirReferencia'])
            ->middleware(['throttle:10,1', 'edicion.programa'])
            ->name('programa.toque.editor.referencia');
        Route::get('/toque/{programaRitmo:slug}/editar', [ProgramaEdicionController::class, 'editToque'])->middleware('edicion.programa')->name('programa.toque.edit');
        Route::match(['put', 'post'], '/toque/{programaRitmo:slug}', [ProgramaEdicionController::class, 'updateToque'])
            ->middleware(['throttle:20,1', 'edicion.programa'])
            ->name('programa.toque.update');
        // === Equipo E: videos multipista (edición con permiso partituras.edit) ===
        Route::post('/toque/{programaRitmo:slug}/videos', [\App\Http\Controllers\PartituraVideosController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('programa.toque.videos.store');
        Route::put('/toque/{programaRitmo:slug}/videos/{id}', [\App\Http\Controllers\PartituraVideosController::class, 'update'])
            ->where('id', 'v[a-z0-9]{8}')
            ->name('programa.toque.videos.update');
        Route::post('/toque/{programaRitmo:slug}/videos/{id}/mover', [\App\Http\Controllers\PartituraVideosController::class, 'mover'])
            ->where('id', 'v[a-z0-9]{8}')
            ->name('programa.toque.videos.mover');
        Route::delete('/toque/{programaRitmo:slug}/videos/{id}', [\App\Http\Controllers\PartituraVideosController::class, 'destroy'])
            ->where('id', 'v[a-z0-9]{8}')
            ->name('programa.toque.videos.destroy');
        // === Equipo E: grabación de referencia, exportación y transcripción ===
        Route::get('/toque/{programaRitmo:slug}/video/{archivo}', [\App\Http\Controllers\PartituraVideoController::class, 'ver'])
            ->where('archivo', '[0-9]+-[a-z0-9]{16}\\.(mp4|webm|mov)')
            ->name('programa.toque.video');
        Route::get('/toque/{programaRitmo:slug}/audio/{archivo}', [\App\Http\Controllers\PartituraGrabacionController::class, 'audio'])
            ->where('archivo', '[0-9]+-[a-z0-9]{16}\.(mp3|wav|m4a|ogg)')
            ->name('programa.toque.audio');
        Route::get('/toque/{programaRitmo:slug}/exportar/{formato}', [\App\Http\Controllers\PartituraGrabacionController::class, 'exportar'])
            ->whereIn('formato', ['midi', 'musicxml'])
            ->name('programa.toque.exportar');
        Route::post('/toque/{programaRitmo:slug}/editor/audio', [\App\Http\Controllers\PartituraGrabacionController::class, 'subirAudio'])
            ->middleware('throttle:20,1')
            ->name('programa.toque.editor.audio');
        Route::post('/toque/{programaRitmo:slug}/editor/transcripciones', [\App\Http\Controllers\PartituraGrabacionController::class, 'transcribir'])
            ->middleware('throttle:20,1')
            ->name('programa.toque.editor.transcribir');
        Route::get('/toque/{programaRitmo:slug}/editor/transcripciones/{transcripcion}', [\App\Http\Controllers\PartituraGrabacionController::class, 'transcripcion'])
            ->whereNumber('transcripcion')
            ->name('programa.toque.editor.transcripcion');
    });
});

// Muestras: ritmos de referencia pasados a las cuerdas. Ver, escuchar y bajar el MIDI es
// abierto; crear y editar usa el permiso de edición del programa.
Route::prefix('muestras')->name('muestras.')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [\App\Http\Controllers\MuestraController::class, 'index'])->name('index');
    // Desde el estudio: ritmo nuevo como muestra y lectura de una muestra para tocar o editar.
    Route::post('/estudio', [\App\Http\Controllers\EstudioController::class, 'crearMuestra'])->middleware(['throttle:20,1', 'edicion.programa'])->name('estudio.store');
    Route::get('/{muestra:slug}/estudio', [\App\Http\Controllers\EstudioController::class, 'muestra'])->name('estudio');
    Route::post('/', [\App\Http\Controllers\MuestraController::class, 'store'])->middleware(['throttle:20,1', 'edicion.programa'])->name('store');
    Route::get('/{muestra:slug}', [\App\Http\Controllers\MuestraController::class, 'show'])->name('show');
    Route::get('/{muestra:slug}/exportar/{formato}', [\App\Http\Controllers\MuestraController::class, 'exportar'])
        ->whereIn('formato', ['midi', 'musicxml'])
        ->name('exportar');
    Route::get('/{muestra:slug}/editor', [\App\Http\Controllers\MuestraController::class, 'editor'])->middleware('edicion.programa')->name('editor');
    Route::post('/{muestra:slug}/editor', [\App\Http\Controllers\MuestraController::class, 'guardar'])->middleware(['throttle:20,1', 'edicion.programa'])->name('guardar');
    Route::delete('/{muestra:slug}', [\App\Http\Controllers\MuestraController::class, 'destroy'])->middleware('auth')->name('destroy');
});

// Rutas públicas
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
// Registro: solo alumnos que ya están cargados en la escuela (se validan con DNI y fecha
// de nacimiento). Ya no existe un registro abierto que cree cuentas de profesor.
Route::get('/registro', [RegistroAlumnoController::class, 'create'])->name('registro.alumno');
Route::post('/registro', [RegistroAlumnoController::class, 'store'])->middleware('throttle:6,1')->name('registro.alumno.store');
Route::get('/register', fn () => redirect()->route('registro.alumno'))->name('register');
Route::post('/register', fn () => abort(404));
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// === Equipo C: recuperar contraseña (sin sesión) ===
Route::get('/olvide-mi-clave', [RecuperarClaveController::class, 'create'])->name('recuperar.create');
Route::post('/olvide-mi-clave', [RecuperarClaveController::class, 'store'])->middleware('throttle:recuperar-clave')->name('recuperar.store');
Route::get('/olvide-mi-clave/confirmar', [RecuperarClaveController::class, 'confirmarCreate'])->name('recuperar.confirmar');
Route::post('/olvide-mi-clave/confirmar', [RecuperarClaveController::class, 'confirmar'])->middleware('throttle:recuperar-clave')->name('recuperar.confirmar.store');
// === Equipo C: preinscripción pública (lista de espera) ===
Route::get('/inscripcion', [\App\Http\Controllers\PreinscripcionPublicController::class, 'create'])->name('inscripcion.create');
Route::post('/inscripcion/paso/{paso}', [\App\Http\Controllers\PreinscripcionPublicController::class, 'paso'])->whereNumber('paso')->middleware('throttle:preinscripcion')->name('inscripcion.paso');
// === Fin Equipo C: recuperar contraseña ===

/*
|--------------------------------------------------------------------------
| Rutas protegidas
|--------------------------------------------------------------------------
| Cada ruta exige un permiso granular (`permiso:*`). El alcance (sede / bloque)
| de cada registro lo verifican las Policies dentro de los controladores.
*/
// Portada pública: presenta el sistema a quien no inició sesión.
Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : view('landing'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/modulos/{clave}', [\App\Http\Controllers\Modulos\ModuloController::class, 'show'])->where('clave', '[a-z_-]+')->name('modulos.show');
    Route::get('/mi-clave', [\App\Http\Controllers\MiClaveController::class, 'edit'])->name('mi-clave.edit');
    Route::put('/mi-clave', [\App\Http\Controllers\MiClaveController::class, 'update'])->middleware('throttle:10,1')->name('mi-clave.update');
    Route::delete('/mi-cuenta', [\App\Http\Controllers\EliminarCuentaController::class, 'destroy'])->middleware('throttle:6,1')->name('cuenta.eliminar');
    Route::get('/estado-sistema', EstadoSistemaController::class)->name('estado-sistema');
    Route::middleware('permiso:notificaciones.send')->prefix('configuracion/avisos')->name('configuracion.avisos.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ConfigAvisosController::class, 'edit'])->name('edit');
        Route::put('/', [\App\Http\Controllers\ConfigAvisosController::class, 'update'])->name('update');
        Route::post('/enviar-cuotas-nuevas', [\App\Http\Controllers\ConfigAvisosController::class, 'enviarCuotasNuevas'])->middleware('throttle:4,1')->name('enviar');
        Route::post('/probar', [\App\Http\Controllers\ConfigAvisosController::class, 'probar'])->middleware('throttle:10,1')->name('probar');
    });
    Route::get('/estado-sistema/respaldo', [EstadoSistemaController::class, 'respaldo'])->middleware('throttle:6,1')->name('estado-sistema.respaldo');
    Route::post('/contexto', [ContextoController::class, 'cambiar'])->name('contexto.cambiar');

    Route::get('/recordatorios/chat', RecordatorioChatbotController::class)->name('recordatorios.chat');
    Route::post('/recordatorios/whatsapp', [RecordatorioWhatsAppController::class, 'enviar'])->middleware('permiso:notificaciones.send|pagos.view')->name('recordatorios.whatsapp.enviar');
    Route::post('/recordatorios/mail', [RecordatorioMailController::class, 'enviar'])->middleware('permiso:notificaciones.send|pagos.view')->name('recordatorios.mail.enviar');

    // Ayuda (guía de uso)
    Route::get('/ayuda', [AyudaController::class, 'index'])->middleware('modulo:ayuda')->name('ayuda');
    Route::get('/roles', [AyudaController::class, 'roles'])->middleware('modulo:ayuda')->name('roles');
    Route::get('/ayuda/direccion', [AyudaController::class, 'direccion'])->name('ayuda.direccion');

    // Apariencia (preferencia visual por usuario)
    Route::get('/apariencia', [AparienciaController::class, 'edit'])->name('apariencia.edit');
    Route::post('/apariencia', [AparienciaController::class, 'update'])->name('apariencia.update');
    Route::post('/apariencia/restablecer', [AparienciaController::class, 'reset'])->name('apariencia.reset');
    Route::post('/apariencia/tema', [AparienciaController::class, 'tema'])->name('apariencia.tema');

    // Avisos internos (campana de la barra superior)
    Route::post('/notificaciones/leer-todas', [NotificacionWebController::class, 'leerTodas'])->name('notificaciones.leer-todas');
    Route::post('/notificaciones/{id}/leer', [NotificacionWebController::class, 'leer'])->name('notificaciones.leer');

    // Operativo diario
    Route::get('/pendientes', [OperativoController::class, 'pendientes'])->name('operativo.pendientes');
    Route::get('/api/hub-search', HubSearchController::class)->name('hub.search');

    Route::post('/seguimiento', [SeguimientoPedagogicoController::class, 'store'])->middleware('permiso:seguimiento.create')->name('seguimiento.store');
    Route::delete('/seguimiento/{observacionPedagogica}', [SeguimientoPedagogicoController::class, 'destroy'])->middleware('permiso:seguimiento.create')->name('seguimiento.destroy');

    // Calendario
    Route::get('/calendario', [CalendarioController::class, 'index'])->middleware('modulo:calendario')->name('calendario.index');
    Route::get('/calendario/eventos', [CalendarioController::class, 'eventos'])->middleware('modulo:calendario')->name('calendario.eventos');

    // Comprobantes de cuota enviados por alumnos
    Route::middleware(['permiso:comprobantes.view', 'modulo:comprobantes'])->group(function () {
        Route::get('/comprobantes-cuota-alumnos', [ComprobanteCuotaAlumnoGestionController::class, 'index'])->name('comprobantes-cuota-alumnos.index');
        Route::get('/comprobantes-cuota-alumnos/cargar', [ComprobanteCuotaAlumnoGestionController::class, 'create'])->middleware('permiso:comprobantes.create')->name('comprobantes-cuota-alumnos.create');
        Route::post('/comprobantes-cuota-alumnos/cargar', [ComprobanteCuotaAlumnoGestionController::class, 'store'])->middleware('permiso:comprobantes.create')->name('comprobantes-cuota-alumnos.store');
        Route::get('/comprobantes-cuota-alumnos/{id}', [ComprobanteCuotaAlumnoGestionController::class, 'show'])->name('comprobantes-cuota-alumnos.show')->whereNumber('id');
        Route::get('/comprobantes-cuota-alumnos/{id}/comprobante', [ComprobanteCuotaAlumnoGestionController::class, 'comprobante'])->name('comprobantes-cuota-alumnos.comprobante')->whereNumber('id');
        Route::post('/comprobantes-cuota-alumnos/{id}/visto', [ComprobanteCuotaAlumnoGestionController::class, 'marcarVisto'])->name('comprobantes-cuota-alumnos.visto')->whereNumber('id');
        Route::post('/comprobantes-cuota-alumnos/{id}/aprobar-pago', [ComprobanteCuotaAlumnoGestionController::class, 'aprobarYRegistrarPago'])->middleware('permiso:comprobantes.approve')->name('comprobantes-cuota-alumnos.aprobar-pago')->whereNumber('id');
    });

    // Personas (ficha central) y administración de accesos
    Route::get('/personas', [PersonaController::class, 'index'])->middleware('permiso:personas.view')->name('personas.index');
    Route::get('/personas/crear', [PersonaController::class, 'create'])->middleware('permiso:personas.create')->name('personas.create');
    Route::post('/personas', [PersonaController::class, 'store'])->middleware('permiso:personas.create')->name('personas.store');
    Route::get('/personas/{persona}', [PersonaController::class, 'show'])->name('personas.show');
    Route::post('/personas/{persona}/acceso-app', [PersonaController::class, 'darAccesoApp'])->middleware('throttle:20,1')->name('personas.acceso-app');
    Route::get('/personas/{persona}/editar', [PersonaController::class, 'edit'])->middleware('permiso:personas.update')->name('personas.edit');
    Route::put('/personas/{persona}', [PersonaController::class, 'update'])->middleware('permiso:personas.update')->name('personas.update');
    Route::post('/personas/{persona}/fusionar', [PersonaController::class, 'fusionar'])->middleware('permiso:personas.merge')->name('personas.fusionar');
    Route::post('/personas/{persona}/becas', [BecaController::class, 'store'])->middleware('permiso:becas.manage')->name('becas.store');
    Route::put('/becas/{beca}', [BecaController::class, 'update'])->middleware('permiso:becas.manage')->name('becas.update');

    Route::middleware('permiso:usuarios.view')->prefix('usuarios')->name('usuarios.')->group(function () {
        Route::get('/', [UsuarioController::class, 'index'])->name('index');
        Route::get('/crear', [UsuarioController::class, 'create'])->middleware('permiso:usuarios.create')->name('create');
        Route::post('/', [UsuarioController::class, 'store'])->middleware('permiso:usuarios.create')->name('store');
        Route::get('/{usuario}', [UsuarioController::class, 'show'])->name('show');
        Route::put('/{usuario}', [UsuarioController::class, 'update'])->middleware('permiso:usuarios.update')->name('update');
        Route::post('/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])->middleware('permiso:usuarios.update')->name('estado');
        Route::post('/{usuario}/resetear-acceso', [UsuarioController::class, 'resetearAcceso'])->middleware('permiso:usuarios.update')->name('resetear');
        Route::post('/{usuario}/asignaciones', [UsuarioController::class, 'asignar'])->middleware('permiso:usuarios.permissions')->name('asignaciones.store');
        Route::delete('/{usuario}/asignaciones/{asignacion}', [UsuarioController::class, 'quitarAsignacion'])->middleware('permiso:usuarios.permissions')->name('asignaciones.destroy');
    });
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->middleware('permiso:auditoria.view')->name('auditoria.index');

    // Alumnos
    Route::get('/alumnos/import', [AlumnoController::class, 'importForm'])->middleware('permiso:alumnos.import')->name('alumnos.import.form');
    Route::post('/alumnos/import', [AlumnoController::class, 'importStore'])->middleware('permiso:alumnos.import')->name('alumnos.import.store');
    Route::get('/alumnos/export/excel', [AlumnoController::class, 'export'])->middleware('permiso:alumnos.export')->name('alumnos.export');
    Route::resource('alumnos', AlumnoController::class)
        ->middlewareFor(['index', 'show'], 'permiso:alumnos.view')
        ->middlewareFor(['create', 'store'], 'permiso:alumnos.create')
        ->middlewareFor(['edit', 'update'], 'permiso:alumnos.update')
        ->middlewareFor('destroy', 'permiso:alumnos.delete');

    // Bloques / sedes / eventos / shows
    Route::resource('bloques', BloqueController::class)
        ->middlewareFor(['index', 'show'], 'permiso:bloques.view')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'permiso:bloques.manage')
        ->middlewareFor('destroy', 'permiso:bloques.delete');
    Route::post('bloques/{bloque}/horarios', [BloqueHorarioController::class, 'store'])->middleware('permiso:bloques.manage')->name('bloques.horarios.store');
    Route::delete('bloque-horarios/{bloqueHorario}', [BloqueHorarioController::class, 'destroy'])->middleware('permiso:bloques.manage')->name('bloque-horarios.destroy');
    Route::resource('shows', ShowController::class)
        ->middlewareFor(['index', 'show'], 'permiso:shows.view')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permiso:shows.manage');
    Route::resource('sedes', SedeController::class)
        ->middlewareFor(['index', 'show'], 'permiso:sedes.view')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'permiso:sedes.manage')
        ->middlewareFor('destroy', 'permiso:sedes.delete');
    Route::resource('eventos', EventoController::class)
        ->middlewareFor(['index', 'show'], 'permiso:eventos.view')
        ->middlewareFor(['create', 'store'], 'permiso:eventos.create')
        ->middlewareFor(['edit', 'update'], 'permiso:eventos.update')
        ->middlewareFor('destroy', 'permiso:eventos.delete');

    // Asistencias
    Route::post('asistencias/matrix', [AsistenciaController::class, 'matrixUpdate'])->middleware('permiso:asistencias.create|asistencias.update')->name('asistencias.matrix.update');
    Route::post('asistencias', [AsistenciaController::class, 'store'])->middleware('permiso:asistencias.create')->name('asistencias.store');
    Route::resource('asistencias', AsistenciaController::class)->except(['store'])
        ->middlewareFor(['index', 'show'], 'permiso:asistencias.view')
        ->middlewareFor('create', 'permiso:asistencias.create')
        ->middlewareFor(['edit', 'update'], 'permiso:asistencias.update')
        ->middlewareFor('destroy', 'permiso:asistencias.delete');
    // Redirección sin closure (route:cache en producción): /asistencias/bloque/{id} → alta con bloque_id.
    Route::redirect('/asistencias/bloque/{bloque}', '/asistencias/create?bloque_id={bloque}')
        ->middleware('permiso:asistencias.create')->name('asistencias.bloque');

    // Reportes
    Route::middleware('permiso:reportes.view')->group(function () {
        Route::get('/reportes', [ReportesController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/export/excel', [ReportesController::class, 'exportExcel'])->name('reportes.export.excel');
        Route::get('/reportes/export/pdf', [ReportesController::class, 'exportPdf'])->name('reportes.export.pdf');
        Route::get('/reportes/profesores', [ReportesController::class, 'profesores'])->name('reportes.profesores');
        Route::get('/reportes/tendencias', [ReportesController::class, 'tendencias'])->name('reportes.tendencias');
    });

    Route::middleware(['permiso:villa_gesell.manage', 'modulo:admin.villa_gesell'])->prefix('villa-gesell')->name('villa-gesell.')->group(function () {
        Route::get('/', [VillaGesellController::class, 'index'])->name('index');
        Route::put('/config', [VillaGesellController::class, 'updateConfig'])->name('config');
        Route::post('/dias/generar', [VillaGesellController::class, 'generarDias'])->name('dias.generar');
        Route::get('/calendario', [VillaGesellCalendarioController::class, 'index'])->name('calendario');
        Route::put('/dias/{dia}', [VillaGesellCalendarioController::class, 'updateDia'])->name('dias.update');
        Route::post('/dias/{dia}/slots', [VillaGesellCalendarioController::class, 'generarSlots'])->name('dias.slots');
        Route::post('/dias/{dia}/tocadas', [VillaGesellCalendarioController::class, 'storeTocada'])->name('tocadas.store');
        Route::put('/tocadas/{tocada}', [VillaGesellCalendarioController::class, 'updateTocada'])->name('tocadas.update');
        Route::delete('/tocadas/{tocada}', [VillaGesellCalendarioController::class, 'destroyTocada'])->name('tocadas.destroy');
        Route::get('/plan', [VillaGesellGastoController::class, 'plan'])->name('plan');
        Route::post('/alumnos-rapidos', [VillaGesellInscriptoController::class, 'storeAlumnoRapido'])->name('alumnos-rapidos.store');
        Route::post('/profesores-rapidos', [VillaGesellInscriptoController::class, 'storeProfesorRapido'])->name('profesores-rapidos.store');
        Route::post('/bloques-rapidos', [VillaGesellInscriptoController::class, 'storeBloqueRapido'])->name('bloques-rapidos.store');
        Route::resource('inscriptos', VillaGesellInscriptoController::class)->except(['show'])->parameters(['inscriptos' => 'inscripto']);
        Route::resource('insumos', VillaGesellInsumoController::class)->except(['show'])->parameters(['insumos' => 'insumo']);
        Route::resource('gastos', VillaGesellGastoController::class)->except(['show'])->parameters(['gastos' => 'gasto']);
    });

    // La matriz vieja de visibilidad se retiró: los accesos se ven y editan en Usuarios.
    Route::get('/accesos', fn () => redirect()->route('usuarios.index'))->middleware('permiso:usuarios.view')->name('accesos.index');
    // Alta rápida de cuentas (formulario heredado)
    Route::get('/accesos/crear', fn () => redirect()->route('usuarios.create'))->middleware('permiso:usuarios.create')->name('accesos.create');
    Route::post('/accesos/crear', [AccesosController::class, 'store'])->middleware('permiso:usuarios.create')->name('accesos.store');

    // Programa y partituras (administración)
    Route::middleware('permiso:partituras.admin')->group(function () {
        Route::get('/programa/toque/{programaRitmo:slug}/partitura', [ProgramaPartiturasController::class, 'editPartitura'])->name('programa.toque.partitura.edit');
        Route::post('/programa/toque/{programaRitmo:slug}/partitura', [ProgramaPartiturasController::class, 'updatePartitura'])->name('programa.toque.partitura.update');
        Route::post('/programa/partituras/cargar-cuadernillo', [ProgramaPartiturasController::class, 'importarCuadernillo'])->name('programa.partituras.importar-cuadernillo');
        Route::post('/programa/partituras/toques', [ProgramaPartiturasController::class, 'storeToque'])->name('programa.partituras.toques.store');
        Route::get('/programa/seccion/{programaSeccion:slug}/editar', [ProgramaEdicionController::class, 'editSeccion'])->name('programa.seccion.edit');
        Route::put('/programa/seccion/{programaSeccion:slug}', [ProgramaEdicionController::class, 'updateSeccion'])->name('programa.seccion.update');
        Route::get('/programa/discografia/{disco}/editar', [DiscografiaController::class, 'edit'])->name('programa.discos.edit');
        Route::put('/programa/discografia/{disco}', [DiscografiaController::class, 'update'])->name('programa.discos.update');
        Route::get('/programa/gestion', [ProgramaGestionController::class, 'index'])->name('programa.gestion');
        Route::post('/programa/toque/{programaRitmo:slug}/ficha', [\App\Http\Controllers\PartituraFichaController::class, 'guardar'])
            ->name('programa.toque.ficha');
        Route::get('/programa/revision', [\App\Http\Controllers\PartituraRevisionController::class, 'index'])->name('programa.revision');
        Route::post('/programa/revision/{programaRitmo:id}', [\App\Http\Controllers\PartituraRevisionController::class, 'validar'])
            ->whereNumber('programaRitmo')->middleware('throttle:60,1')->name('programa.revision.validar');
        Route::put('/programa/gestion/{programaRitmo:id}', [ProgramaGestionController::class, 'update'])
            ->whereNumber('programaRitmo')
            ->name('programa.gestion.update');
    });

    Route::middleware('permiso:biblioteca.admin')->group(function () {
        Route::get('/biblioteca/admin', [BibliotecaAdminController::class, 'index'])->name('biblioteca.admin.index');
        Route::post('/biblioteca/admin/{bibliotecaItem}/toggle', [BibliotecaAdminController::class, 'toggle'])->name('biblioteca.admin.toggle')->whereNumber('bibliotecaItem');
        Route::delete('/biblioteca/admin/{bibliotecaItem}', [BibliotecaAdminController::class, 'destroy'])->name('biblioteca.admin.destroy')->whereNumber('bibliotecaItem');
    });

    // Profesores
    Route::resource('profesores', ProfesorController::class)
        ->parameters(['profesores' => 'profesor'])
        ->middlewareFor(['index', 'show'], 'permiso:profesores.view')
        ->middlewareFor(['create', 'store'], 'permiso:profesores.create')
        ->middlewareFor(['edit', 'update'], 'permiso:profesores.update')
        ->middlewareFor('destroy', 'permiso:profesores.delete');

    // Diseño: editor OpenDesign (SPA) + su API (resources/opendesign, DisenoEditorController)
    Route::middleware(['permiso:disenos.manage', 'modulo:admin.disenos'])->prefix('disenos')->name('disenos.')->group(function () {
        Route::get('/', [DisenoEditorController::class, 'app'])->name('index');
        Route::get('/design/{id}', [DisenoEditorController::class, 'app'])->whereNumber('id')->name('editor');
        Route::get('/manual-de-marca', [DisenoEditorController::class, 'manual'])->name('manual');

        Route::prefix('api')->name('api.')->middleware('throttle:300,1')->group(function () {
            Route::get('designs', [DisenoEditorController::class, 'index'])->name('index');
            Route::post('designs', [DisenoEditorController::class, 'store'])->name('store');
            Route::get('designs/{diseno}', [DisenoEditorController::class, 'show'])->whereNumber('diseno')->name('show');
            Route::put('designs/{diseno}', [DisenoEditorController::class, 'update'])->whereNumber('diseno')->name('update');
            Route::delete('designs/{diseno}', [DisenoEditorController::class, 'destroy'])->whereNumber('diseno')->name('destroy');
            Route::post('designs/{diseno}/pages', [DisenoEditorController::class, 'storePage'])->whereNumber('diseno')->name('pages.store');
            Route::post('pages/{pagina}/duplicate', [DisenoEditorController::class, 'duplicatePage'])->whereNumber('pagina')->name('pages.duplicate');
            Route::put('pages/{pagina}', [DisenoEditorController::class, 'updatePage'])->whereNumber('pagina')->name('pages.update');
            Route::delete('pages/{pagina}', [DisenoEditorController::class, 'destroyPage'])->whereNumber('pagina')->name('pages.destroy');
            Route::get('templates', [DisenoEditorController::class, 'templates'])->name('templates');
            Route::get('templates/{id}', [DisenoEditorController::class, 'template'])->name('template');
            Route::post('uploads', [DisenoEditorController::class, 'upload'])->middleware('throttle:60,1')->name('uploads');
            Route::get('marca', [DisenoEditorController::class, 'marca'])->name('marca');
            Route::post('marca/kit', [DisenoEditorController::class, 'kitStore'])->middleware('throttle:30,1')->name('kit.store');
            Route::delete('marca/kit/{kit}', [DisenoEditorController::class, 'kitDestroy'])->whereNumber('kit')->name('kit.destroy');
        });
    });

    // Finanzas
    Route::resource('cuotas', CuotaController::class)
        ->middlewareFor(['index', 'show'], 'permiso:cuotas.view')
        ->middlewareFor(['create', 'store'], 'permiso:cuotas.create')
        ->middlewareFor(['edit', 'update'], 'permiso:cuotas.update')
        ->middlewareFor('destroy', 'permiso:cuotas.delete');

    Route::get('/pagos', [PagoController::class, 'index'])->middleware('permiso:pagos.view')->name('pagos.index');
    Route::get('/pagos/crear', [PagoController::class, 'create'])->middleware('permiso:pagos.create')->name('pagos.create');
    Route::post('/pagos', [PagoController::class, 'store'])->middleware('permiso:pagos.create')->name('pagos.store');
    Route::get('/pagos/api/alumnos-por-cuota', [PagoController::class, 'alumnosParaCuota'])->middleware('permiso:pagos.create')->name('pagos.api.alumnos-cuota');
    Route::get('/pagos/{pago}', [PagoController::class, 'show'])->middleware('permiso:pagos.view')->name('pagos.show');
    Route::get('/pagos/{pago}/editar', [PagoController::class, 'edit'])->middleware('permiso:pagos.update')->name('pagos.edit');
    Route::put('/pagos/{pago}', [PagoController::class, 'update'])->middleware('permiso:pagos.update')->name('pagos.update');
    Route::post('/pagos/{pago}/anular', [PagoController::class, 'anular'])->middleware('permiso:pagos.reverse')->name('pagos.anular');
    Route::get('/pagos/{pago}/comprobante', [PagoController::class, 'downloadComprobante'])->middleware('permiso:pagos.view')->name('pagos.comprobante');

    Route::middleware('permiso:facturacion.view')->group(function () {
        Route::get('/facturacion-mensual', [FacturacionMensualController::class, 'index'])->name('facturacion-mensual.index');
        Route::get('/facturacion-mensual/crear', [FacturacionMensualController::class, 'create'])->middleware('permiso:facturacion.manage')->name('facturacion-mensual.create');
        Route::post('/facturacion-mensual', [FacturacionMensualController::class, 'store'])->middleware('permiso:facturacion.manage')->name('facturacion-mensual.store');
        Route::get('/facturacion-mensual/{facturacionMensual}/editar', [FacturacionMensualController::class, 'edit'])->middleware('permiso:facturacion.manage')->name('facturacion-mensual.edit');
        Route::put('/facturacion-mensual/{facturacionMensual}', [FacturacionMensualController::class, 'update'])->middleware('permiso:facturacion.manage')->name('facturacion-mensual.update');
        Route::get('/cierre-de-mes', [OperativoController::class, 'cierreMes'])->name('operativo.cierre-mes');
    });

    Route::resource('gastos', GastoController::class)
        ->middlewareFor(['index', 'show'], 'permiso:gastos.view')
        ->middlewareFor(['create', 'store'], 'permiso:gastos.create')
        ->middlewareFor(['edit', 'update'], 'permiso:gastos.update')
        ->middlewareFor('destroy', 'permiso:gastos.delete');
    Route::post('/gastos/{gasto}/aprobar', [GastoController::class, 'aprobar'])->middleware('permiso:gastos.approve')->name('gastos.aprobar');
    Route::get('/gastos/{gasto}/comprobante', [GastoController::class, 'comprobante'])->middleware('permiso:gastos.view')->name('gastos.comprobante');

    // Inventario y compras
    Route::resource('inventarios', InventarioItemController::class)
        ->middlewareFor(['index', 'show'], 'permiso:inventario.view')
        ->middlewareFor(['create', 'store'], 'permiso:inventario.create')
        ->middlewareFor(['edit', 'update'], 'permiso:inventario.update')
        ->middlewareFor('destroy', 'permiso:inventario.delete');
    Route::post('inventarios/{inventario}/movimientos', [InventarioItemController::class, 'registrarMovimiento'])->middleware('permiso:inventario.update')->name('inventarios.movimientos.store');
    Route::get('/plan-compras', [PlanComprasController::class, 'index'])->middleware('permiso:compras.view')->name('plan-compras.index');
    Route::post('ordenes-compra/{orden}/estado', [OrdenCompraController::class, 'estado'])->whereNumber('orden')->middleware('permiso:compras.create|compras.approve')->name('ordenes-compra.estado');
    Route::resource('ordenes-compra', OrdenCompraController::class)
        ->middlewareFor(['index', 'show'], 'permiso:compras.view')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permiso:compras.create');

    // Espacio docente (las mismas pantallas, acotadas a sus bloques)
    // Alumno: subir el comprobante de su cuota con su cuenta.
    Route::get('/mi-cuota', [MiCuotaController::class, 'create'])->name('alumno.cuota');
    // Alumno: pagar desde el sistema (transferencia al alias o Mercado Pago).
    Route::get('/mi-cuota/pagar', [CobroCuotaController::class, 'index'])->name('alumno.cuota.pagar');
    Route::post('/mi-cuota/pagar', [CobroCuotaController::class, 'store'])->middleware('throttle:10,1')->name('alumno.cuota.pagar.store');
    Route::post('/mi-cuota/pagar/extra', [CobroCuotaController::class, 'extra'])->middleware('throttle:10,1')->name('alumno.cuota.pagar.extra');
    Route::get('/mi-cuota/pagos/{referencia}', [CobroCuotaController::class, 'show'])->name('alumno.cuota.pago');
    Route::post('/mi-cuota/pagos/{referencia}/comprobante', [CobroCuotaController::class, 'comprobante'])->middleware('throttle:10,1')->name('alumno.cuota.pago.comprobante');
    Route::post('/mi-cuota/pagos/{referencia}/cancelar', [CobroCuotaController::class, 'cancelar'])->name('alumno.cuota.pago.cancelar');
    Route::post('/mi-cuota', [MiCuotaController::class, 'store'])->middleware('throttle:10,1')->name('alumno.cuota.store');
    Route::get('/mis-bloques', [BloqueController::class, 'index'])->middleware('permiso:bloques.view')->name('profesor.bloques');
    Route::get('/mis-alumnos', [AlumnoController::class, 'index'])->middleware('permiso:alumnos.view')->name('profesor.alumnos');
    Route::get('/profesor/alumnos/{alumno}', [AlumnoController::class, 'show'])->middleware('permiso:alumnos.view')->name('profesor.alumnos.show');
    Route::get('/profesor/pagos-cuotas', [ProfesorPagoCuotaController::class, 'index'])->middleware('permiso:pagos.view')->name('profesor.pagos-cuotas.index');
    Route::get('/mis-eventos', [EventoController::class, 'index'])->middleware('permiso:eventos.view')->name('profesor.eventos');
    Route::get('/profesor/asistencias/crear', [AsistenciaController::class, 'create'])->middleware('permiso:asistencias.create')->name('profesor.asistencias.create');
    Route::post('/profesor/asistencias', [AsistenciaController::class, 'store'])->middleware('permiso:asistencias.create')->name('profesor.asistencias.store');
    Route::get('/profesor/asistencias/matriz', [AsistenciaController::class, 'index'])->middleware('permiso:asistencias.view')->name('profesor.asistencias.matrix');
    Route::post('/profesor/asistencias/matriz', [AsistenciaController::class, 'matrixUpdate'])->middleware('permiso:asistencias.create|asistencias.update')->name('profesor.asistencias.matrix.update');
    // === Equipo C: cuentas, preinscripción, legajo y ciclo lectivo (con sesión) ===
    Route::post('/personas/{persona}/codigo-alta', [\App\Http\Controllers\CuentasAlumnosController::class, 'codigoAlta'])->middleware('throttle:20,1')->name('personas.codigo-alta');
    Route::middleware('permiso:usuarios.permissions')->prefix('configuracion/cuentas')->name('configuracion.cuentas.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CuentasAlumnosController::class, 'ajustes'])->name('edit');
        Route::put('/', [\App\Http\Controllers\CuentasAlumnosController::class, 'guardarAjustes'])->name('update');
    });
    // Bandeja de preinscripciones: ver, y aprobar o rechazar.
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('/preinscripciones', [\App\Http\Controllers\PreinscripcionController::class, 'index'])->name('preinscripciones.index');
        Route::get('/preinscripciones/{preinscripcion}', [\App\Http\Controllers\PreinscripcionController::class, 'show'])->name('preinscripciones.show');
    });
    Route::middleware('permiso:alumnos.create')->group(function () {
        Route::post('/preinscripciones/{preinscripcion}/aprobar', [\App\Http\Controllers\PreinscripcionController::class, 'aprobar'])->name('preinscripciones.aprobar');
        Route::post('/preinscripciones/{preinscripcion}/rechazar', [\App\Http\Controllers\PreinscripcionController::class, 'rechazar'])->name('preinscripciones.rechazar');
    });
    // Legajo de menor: tutor, uso de imagen y apto médico.
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('/personas/{persona}/legajo', [\App\Http\Controllers\LegajoMenorController::class, 'show'])->name('personas.legajo');
        Route::get('/personas/{persona}/legajo/apto', [\App\Http\Controllers\LegajoMenorController::class, 'apto'])->name('personas.legajo.apto');
    });
    Route::middleware('permiso:alumnos.update')->group(function () {
        Route::put('/personas/{persona}/legajo', [\App\Http\Controllers\LegajoMenorController::class, 'update'])->name('personas.legajo.update');
    });
    // Ciclo lectivo y reinscripción anual: abrir el ciclo, ver quién se reinscribió y dar de baja.
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('/ciclos-lectivos', [\App\Http\Controllers\CicloLectivoController::class, 'index'])->name('ciclos.index');
        Route::get('/ciclos-lectivos/{ciclo}', [\App\Http\Controllers\CicloLectivoController::class, 'show'])->name('ciclos.show');
    });
    Route::middleware('permiso:alumnos.update')->group(function () {
        Route::post('/ciclos-lectivos', [\App\Http\Controllers\CicloLectivoController::class, 'store'])->name('ciclos.store');
        Route::post('/reinscripciones/{reinscripcion}/baja', [\App\Http\Controllers\CicloLectivoController::class, 'baja'])->name('reinscripciones.baja');
    });
    // El alumno se reinscribe desde su cuenta.
    Route::get('/mi-reinscripcion', [\App\Http\Controllers\CicloLectivoController::class, 'miReinscripcion'])->name('mi-reinscripcion.show');
    Route::post('/mi-reinscripcion', [\App\Http\Controllers\CicloLectivoController::class, 'confirmar'])->name('mi-reinscripcion.confirmar');
    // Cuotas del ciclo (marzo a febrero) y calendario académico.
    Route::middleware('permiso:cuotas.create')->group(function () {
        Route::post('/ciclos-lectivos/{ciclo}/cuotas', [\App\Http\Controllers\CicloLectivoController::class, 'generarCuotas'])->name('ciclos.cuotas');
    });
    Route::middleware('permiso:cuotas.update')->group(function () {
        Route::post('/ciclos-lectivos/{ciclo}/montos', [\App\Http\Controllers\CicloLectivoController::class, 'montos'])->name('ciclos.montos');
    });
    // === Fin Equipo C (con sesión) ===
    // === Equipo B: Finanzas ===
    Route::post('/gastos/{gasto}/restaurar', [GastoController::class, 'restaurar'])->withTrashed()->middleware('permiso:gastos.delete')->name('gastos.restaurar');
    Route::post('/villa-gesell/gastos/{gasto}/restaurar', [VillaGesellGastoController::class, 'restaurar'])->withTrashed()->middleware(['permiso:villa_gesell.manage', 'modulo:admin.villa_gesell'])->name('villa-gesell.gastos.restaurar');
    Route::middleware('permiso:cuotas.create')->group(function () {
        Route::get('/cuotas-lote', [\App\Http\Controllers\CuotaLoteController::class, 'create'])->name('cuotas.lote.create');
        Route::post('/cuotas-lote', [\App\Http\Controllers\CuotaLoteController::class, 'store'])->name('cuotas.lote.store');
    });
    Route::middleware('permiso:pagos.view')->group(function () {
        Route::get('/morosos', [\App\Http\Controllers\MorososController::class, 'index'])->name('morosos.index');
    });
    Route::middleware('permiso:notificaciones.send|pagos.view')->group(function () {
        Route::post('/morosos/recordatorios', [\App\Http\Controllers\MorososController::class, 'recordarMasivo'])->name('morosos.recordatorios');
        Route::post('/morosos/{alumno}/recordatorio', [\App\Http\Controllers\MorososController::class, 'recordar'])->whereNumber('alumno')->name('morosos.recordar');
    });
    Route::middleware('permiso:cuotas.update')->group(function () {
        Route::get('/configuracion/reglas-cobro', [\App\Http\Controllers\ReglasCobroController::class, 'edit'])->name('configuracion.reglas-cobro.edit');
        Route::put('/configuracion/reglas-cobro', [\App\Http\Controllers\ReglasCobroController::class, 'update'])->name('configuracion.reglas-cobro.update');
    });
    Route::get('/pagos/{pago}/recibo', [PagoController::class, 'recibo'])->middleware('permiso:pagos.view')->name('pagos.recibo');
    Route::get('/comprobantes-cuota-alumnos/{id}/pdf', [\App\Http\Controllers\ComprobanteCuotaAlumnoGestionController::class, 'pdf'])->whereNumber('id')->middleware('permiso:comprobantes.view')->name('comprobantes-cuota-alumnos.pdf');
    Route::get('/liquidaciones/{liquidacion}/recibo.pdf', [\App\Http\Controllers\LiquidacionDocenteController::class, 'reciboPdf'])->whereNumber('liquidacion')->name('liquidaciones.recibo.pdf');
    // === Fin Equipo B ===

    // === Equipo F: Comunidad (difusión, shows y ensayos, préstamos) ===
    Route::middleware('permiso:difusion.send')->prefix('difusion')->name('difusion.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DifusionController::class, 'index'])->name('index');
        Route::get('/crear', [\App\Http\Controllers\DifusionController::class, 'create'])->name('create');
        Route::post('/vista-previa', [\App\Http\Controllers\DifusionController::class, 'vistaPrevia'])->middleware('throttle:60,1')->name('vista-previa');
        Route::post('/', [\App\Http\Controllers\DifusionController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{difusion}', [\App\Http\Controllers\DifusionController::class, 'show'])->whereNumber('difusion')->name('show');
        Route::post('/{difusion}/cancelar', [\App\Http\Controllers\DifusionController::class, 'cancelar'])->whereNumber('difusion')->name('cancelar');
    });
    Route::middleware('permiso:shows.view')->group(function () {
        $plan = \App\Http\Controllers\ShowPlanController::class;
        Route::post('shows/{show}/asistencia', [$plan, 'asistencia'])->name('shows.asistencia');
        Route::put('shows/{show}/logistica', [$plan, 'logistica'])->name('shows.logistica');
        Route::post('shows/{show}/temas', [$plan, 'agregarTema'])->name('shows.temas.store');
        Route::delete('shows/{show}/temas/{tema}', [$plan, 'quitarTema'])->name('shows.temas.destroy');
        Route::post('shows/{show}/instrumentos', [$plan, 'agregarInstrumento'])->name('shows.instrumentos.store');
        Route::delete('shows/{show}/instrumentos/{instrumento}', [$plan, 'quitarInstrumento'])->name('shows.instrumentos.destroy');
        Route::post('shows/{show}/ensayos', [$plan, 'crearEnsayo'])->name('shows.ensayos.store');
        Route::get('show-ensayos/{ensayo}', [$plan, 'verEnsayo'])->name('shows.ensayos.show');
        Route::post('show-ensayos/{ensayo}/asistencia', [$plan, 'asistenciaEnsayo'])->name('shows.ensayos.asistencia');
        Route::delete('show-ensayos/{ensayo}', [$plan, 'eliminarEnsayo'])->name('shows.ensayos.destroy');
    });
    Route::get('/mis-shows', [\App\Http\Controllers\MiShowController::class, 'index'])->name('alumno.shows');
    Route::post('/mis-shows/{show}/confirmacion', [\App\Http\Controllers\MiShowController::class, 'confirmar'])->middleware('throttle:30,1')->name('alumno.shows.confirmar');
    Route::middleware('permiso:inventario.update')->group(function () {
        Route::post('inventarios/{inventario}/prestamos', [\App\Http\Controllers\PrestamoController::class, 'store'])->whereNumber('inventario')->name('inventarios.prestamos.store');
        Route::post('inventario-prestamos/{prestamo}/devolucion', [\App\Http\Controllers\PrestamoController::class, 'devolver'])->whereNumber('prestamo')->name('inventario-prestamos.devolucion');
    });
    // === Fin Equipo F ===
    // === Equipo G: progreso por toque, liquidación docente y tablero de dirección ===
    Route::middleware('permiso:seguimiento.view')->prefix('progreso')->name('progreso.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ProgresoController::class, 'index'])->name('index');
        Route::get('/reporte', [\App\Http\Controllers\ProgresoController::class, 'reporte'])->name('reporte');
        Route::get('/bloques/{bloque}', [\App\Http\Controllers\ProgresoController::class, 'bloque'])->name('bloque');
        Route::get('/alumnos/{alumno}', [\App\Http\Controllers\ProgresoController::class, 'alumno'])->name('alumno');
        Route::middleware('permiso:seguimiento.create')->group(function () {
            Route::post('/bloques/{bloque}', [\App\Http\Controllers\ProgresoController::class, 'guardar'])->name('bloque.guardar');
            Route::post('/evaluaciones', [\App\Http\Controllers\ProgresoController::class, 'evaluacion'])->name('evaluaciones.store');
            Route::post('/promociones/{promocion}/confirmar', [\App\Http\Controllers\ProgresoController::class, 'confirmar'])->name('promociones.confirmar');
            Route::post('/promociones/{promocion}/descartar', [\App\Http\Controllers\ProgresoController::class, 'descartar'])->name('promociones.descartar');
        });
    });
    Route::middleware('permiso:reportes.direccion')->prefix('direccion')->name('direccion.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TableroDireccionController::class, 'index'])->name('index');
        Route::get('/excel', [\App\Http\Controllers\TableroDireccionController::class, 'excel'])->middleware('throttle:10,1')->name('excel');
        Route::get('/imprimible', [\App\Http\Controllers\TableroDireccionController::class, 'imprimible'])->middleware('throttle:10,1')->name('imprimible');
    });
    Route::get('/mis-liquidaciones', [\App\Http\Controllers\LiquidacionDocenteController::class, 'mias'])->name('liquidaciones.mias');
    Route::get('/liquidaciones/{liquidacion}/recibo', [\App\Http\Controllers\LiquidacionDocenteController::class, 'recibo'])->whereNumber('liquidacion')->name('liquidaciones.recibo');
    Route::middleware('permiso:liquidaciones.view')->prefix('liquidaciones')->name('liquidaciones.')->group(function () {
        Route::get('/', [\App\Http\Controllers\LiquidacionDocenteController::class, 'index'])->name('index');
        Route::get('/{liquidacion}', [\App\Http\Controllers\LiquidacionDocenteController::class, 'show'])->whereNumber('liquidacion')->name('show');
        Route::middleware('permiso:liquidaciones.manage')->group(function () {
            Route::post('/generar', [\App\Http\Controllers\LiquidacionDocenteController::class, 'generar'])->name('generar');
            Route::post('/{liquidacion}/aprobar', [\App\Http\Controllers\LiquidacionDocenteController::class, 'aprobar'])->whereNumber('liquidacion')->name('aprobar');
            Route::post('/{liquidacion}/reabrir', [\App\Http\Controllers\LiquidacionDocenteController::class, 'reabrir'])->whereNumber('liquidacion')->name('reabrir');
            Route::post('/{liquidacion}/pagar', [\App\Http\Controllers\LiquidacionDocenteController::class, 'pagar'])->whereNumber('liquidacion')->name('pagar');
            Route::get('/docentes/{profesor}/valor-hora', [\App\Http\Controllers\LiquidacionDocenteController::class, 'tarifa'])->name('tarifa');
            Route::put('/docentes/{profesor}/valor-hora', [\App\Http\Controllers\LiquidacionDocenteController::class, 'guardarTarifa'])->name('tarifa.update');
            Route::post('/ajustes', [\App\Http\Controllers\LiquidacionDocenteController::class, 'ajuste'])->name('ajustes.store');
            Route::delete('/ajustes/{ajuste}', [\App\Http\Controllers\LiquidacionDocenteController::class, 'eliminarAjuste'])->name('ajustes.destroy');
        });
    });
});
