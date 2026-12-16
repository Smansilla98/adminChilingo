<?php

use App\Http\Controllers\Api\V1\AccesosController;
use App\Http\Controllers\Api\V1\AgendaController;
use App\Http\Controllers\Api\V1\AlumnoController;
use App\Http\Controllers\Api\V1\ArchivoController;
use App\Http\Controllers\Api\V1\ArchivoGestionController;
use App\Http\Controllers\Api\V1\AsistenciaController;
use App\Http\Controllers\Api\V1\AuditoriaController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BecaController;
use App\Http\Controllers\Api\V1\BibliotecaController;
use App\Http\Controllers\Api\V1\BloqueController;
use App\Http\Controllers\Api\V1\CompraController;
use App\Http\Controllers\Api\V1\ComprobanteController;
use App\Http\Controllers\Api\V1\CuotaController;
use App\Http\Controllers\Api\V1\EventoController;
use App\Http\Controllers\Api\V1\FacturacionController;
use App\Http\Controllers\Api\V1\GastoController;
use App\Http\Controllers\Api\V1\InicioController;
use App\Http\Controllers\Api\V1\InventarioController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificacionController;
use App\Http\Controllers\Api\V1\PagoController;
use App\Http\Controllers\Api\V1\PartituraController;
use App\Http\Controllers\Api\V1\PersonaController;
use App\Http\Controllers\Api\V1\ProfesorController;
use App\Http\Controllers\Api\V1\RecordatorioController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Controllers\Api\V1\SedeController;
use App\Http\Controllers\Api\V1\SeguimientoController;
use App\Http\Controllers\Api\V1\ShowController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Controllers\Api\V1\VillaGesellController;
use App\Http\Controllers\DisenoEditorController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 — ver docs/API.md
*/

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
// Un alumno ya cargado crea su cuenta desde la app (DNI + fecha de nacimiento) y queda adentro.
Route::post('auth/registro', [AuthController::class, 'registro'])->middleware('throttle:6,1')->name('auth.registro');
// === Equipo C: recuperar contraseña (sin sesión) ===
Route::post('auth/recuperar', [AuthController::class, 'recuperar'])->middleware('throttle:recuperar-clave')->name('auth.recuperar');
Route::post('auth/recuperar/confirmar', [AuthController::class, 'recuperarConfirmar'])->middleware('throttle:recuperar-clave')->name('auth.recuperar.confirmar');
// === Fin Equipo C: recuperar contraseña ===
Route::get('salud', fn () => response()->json(['ok' => true, 'version' => 'v1', 'hora' => now()->toIso8601String()]))->name('salud');

// Archivo histórico: lectura del material publicado, sin cuenta (docs/ARCHIVO_HISTORICO.md).
Route::prefix('archivo')->name('archivo.')->middleware('throttle:90,1')->group(function () {
    Route::get('/', [ArchivoController::class, 'index'])->name('index');
    Route::get('timeline', [ArchivoController::class, 'linea'])->name('timeline');
    Route::get('capitulos', [ArchivoController::class, 'capitulos'])->name('capitulos');
    Route::get('capitulos/{slug}', [ArchivoController::class, 'capitulo'])->name('capitulo');
    Route::get('eventos', [ArchivoController::class, 'acontecimientos'])->name('eventos');
    Route::get('eventos/{slug}', [ArchivoController::class, 'acontecimiento'])->name('evento');
    Route::get('fotos', [ArchivoController::class, 'fotos'])->name('fotos');
    Route::get('fotos/{foto}', [ArchivoController::class, 'foto'])->name('foto');
    Route::get('personas', [ArchivoController::class, 'personas'])->name('personas');
});

Route::middleware(['auth:sanctum', 'activo', 'clave', 'throttle:api'])->group(function () {
    Route::post('auth/refresh', [AuthController::class, 'refresh'])->name('auth.refresh');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('auth/clave', [AuthController::class, 'cambiarClave'])->middleware('throttle:10,1')->name('auth.clave');
    // Eliminar la propia cuenta (requisito de Google Play). Pide la contraseña actual.
    Route::delete('auth/cuenta', [AuthController::class, 'eliminarCuenta'])->middleware('throttle:6,1')->name('auth.cuenta.destroy');

    Route::get('me', MeController::class)->name('me');
    Route::get('inicio', InicioController::class)->name('inicio');

    // Sedes
    Route::get('sedes', [SedeController::class, 'index'])->name('sedes.index');
    Route::get('sedes/catalogo', [SedeController::class, 'catalogo'])->name('sedes.catalogo');
    Route::post('sedes', [SedeController::class, 'store'])->middleware('permiso:sedes.manage')->name('sedes.store');
    Route::get('sedes/{sede}', [SedeController::class, 'show'])->whereNumber('sede')->middleware('permiso:sedes.view')->name('sedes.show');
    Route::put('sedes/{sede}', [SedeController::class, 'update'])->whereNumber('sede')->middleware('permiso:sedes.manage')->name('sedes.update');
    Route::delete('sedes/{sede}', [SedeController::class, 'destroy'])->whereNumber('sede')->middleware('permiso:sedes.delete')->name('sedes.destroy');
    Route::get('bloques', [BloqueController::class, 'index'])->name('bloques.index');
    Route::get('bloques/catalogo', [BloqueController::class, 'catalogo'])->name('bloques.catalogo');
    Route::post('bloques', [BloqueController::class, 'store'])->middleware('permiso:bloques.manage')->name('bloques.store');
    Route::get('bloques/{bloque}', [BloqueController::class, 'show'])->whereNumber('bloque')->name('bloques.show');
    Route::put('bloques/{bloque}', [BloqueController::class, 'update'])->whereNumber('bloque')->middleware('permiso:bloques.manage')->name('bloques.update');
    Route::delete('bloques/{bloque}', [BloqueController::class, 'destroy'])->whereNumber('bloque')->middleware('permiso:bloques.delete')->name('bloques.destroy');
    Route::post('bloques/{bloque}/horarios', [BloqueController::class, 'agregarHorario'])->whereNumber('bloque')->middleware('permiso:bloques.manage')->name('bloques.horarios.store');
    Route::delete('bloque-horarios/{horario}', [BloqueController::class, 'quitarHorario'])->whereNumber('horario')->middleware('permiso:bloques.manage')->name('bloques.horarios.destroy');
    Route::get('bloques/{bloque}/alumnos', [BloqueController::class, 'alumnos'])->name('bloques.alumnos');

    Route::get('bloques/{bloque}/asistencia', [AsistenciaController::class, 'planilla'])->name('asistencia.planilla');
    Route::post('bloques/{bloque}/asistencia', [AsistenciaController::class, 'guardar'])->name('asistencia.guardar');
    Route::get('bloques/{bloque}/asistencia/matriz', [AsistenciaController::class, 'matriz'])->name('asistencia.matriz');
    Route::put('bloques/{bloque}/asistencia/matriz', [AsistenciaController::class, 'guardarMatriz'])->name('asistencia.matriz.guardar');
    Route::delete('asistencias/{asistencia}', [AsistenciaController::class, 'destroy'])->whereNumber('asistencia')->name('asistencias.destroy');

    // Personas (ficha central) y becas
    Route::get('personas', [PersonaController::class, 'index'])->name('personas.index');
    Route::post('personas', [PersonaController::class, 'store'])->middleware('permiso:personas.create')->name('personas.store');
    Route::get('personas/{persona}', [PersonaController::class, 'show'])->name('personas.show');
    Route::post('personas/{persona}/acceso-app', [PersonaController::class, 'darAccesoApp'])->middleware('throttle:20,1')->name('personas.acceso-app');
    Route::put('personas/{persona}', [PersonaController::class, 'update'])->middleware('permiso:personas.update')->name('personas.update');
    Route::post('personas/{persona}/fusionar', [PersonaController::class, 'fusionar'])->middleware('permiso:personas.merge')->name('personas.fusionar');
    Route::post('personas/{persona}/becas', [BecaController::class, 'store'])->middleware('permiso:becas.manage')->name('becas.store');
    Route::get('becas', [BecaController::class, 'index'])->name('becas.index');
    Route::get('becas/{beca}', [BecaController::class, 'show'])->name('becas.show');
    Route::put('becas/{beca}', [BecaController::class, 'update'])->middleware('permiso:becas.manage')->name('becas.update');
    // Profesores (plantel docente)
    Route::get('profesores/catalogo', [ProfesorController::class, 'catalogo'])->name('profesores.catalogo');
    Route::get('profesores/usuarios-disponibles', [ProfesorController::class, 'usuariosDisponibles'])->name('profesores.usuarios');
    Route::get('profesores', [ProfesorController::class, 'index'])->middleware('permiso:profesores.view')->name('profesores.index');
    Route::post('profesores', [ProfesorController::class, 'store'])->middleware('permiso:profesores.create')->name('profesores.store');
    Route::get('profesores/{profesor}', [ProfesorController::class, 'show'])->whereNumber('profesor')->name('profesores.show');
    Route::put('profesores/{profesor}', [ProfesorController::class, 'update'])->whereNumber('profesor')->middleware('permiso:profesores.update')->name('profesores.update');
    Route::delete('profesores/{profesor}', [ProfesorController::class, 'destroy'])->whereNumber('profesor')->middleware('permiso:profesores.delete')->name('profesores.destroy');

    // Comprobantes de cuota: gestión y envío propio del alumno
    Route::get('comprobantes/opciones', [ComprobanteController::class, 'opciones'])->name('comprobantes.opciones');
    Route::get('comprobantes/{comprobante}', [ComprobanteController::class, 'show'])->whereNumber('comprobante')->name('comprobantes.show');
    Route::get('comprobantes/{comprobante}/archivo', [ComprobanteController::class, 'archivo'])->whereNumber('comprobante')->name('comprobantes.archivo');
    Route::middleware(['permiso:comprobantes.view', 'modulo:comprobantes'])->group(function () {
        Route::get('comprobantes', [ComprobanteController::class, 'index'])->name('comprobantes.index');
        Route::post('comprobantes', [ComprobanteController::class, 'store'])->middleware('permiso:comprobantes.create')->name('comprobantes.store');
        Route::post('comprobantes/{comprobante}/visto', [ComprobanteController::class, 'visto'])->whereNumber('comprobante')->name('comprobantes.visto');
        Route::post('comprobantes/{comprobante}/aprobar', [ComprobanteController::class, 'aprobar'])->whereNumber('comprobante')->middleware('permiso:comprobantes.approve')->name('comprobantes.aprobar');
    });
    Route::get('mi/comprobantes', [ComprobanteController::class, 'mios'])->name('mi.comprobantes');
    Route::post('mi/comprobantes', [ComprobanteController::class, 'enviarPropio'])->middleware('throttle:10,1')->name('mi.comprobantes.store');

    Route::get('alumnos', [AlumnoController::class, 'index'])->name('alumnos.index');
    Route::get('alumnos/exportar', [AlumnoController::class, 'exportar'])->middleware(['permiso:alumnos.export', 'throttle:10,1'])->name('alumnos.exportar');
    Route::post('alumnos/importar', [AlumnoController::class, 'importar'])->middleware('permiso:alumnos.import')->name('alumnos.importar');
    Route::get('alumnos/catalogo', [AlumnoController::class, 'catalogo'])->name('alumnos.catalogo');
    Route::post('alumnos', [AlumnoController::class, 'store'])->middleware('permiso:alumnos.create')->name('alumnos.store');
    Route::get('alumnos/{alumno}', [AlumnoController::class, 'show'])->whereNumber('alumno')->name('alumnos.show');
    Route::put('alumnos/{alumno}', [AlumnoController::class, 'update'])->whereNumber('alumno')->middleware('permiso:alumnos.update')->name('alumnos.update');
    Route::delete('alumnos/{alumno}', [AlumnoController::class, 'destroy'])->whereNumber('alumno')->middleware('permiso:alumnos.delete')->name('alumnos.destroy');
    Route::get('alumnos/{alumno}/seguimiento', [SeguimientoController::class, 'index'])->whereNumber('alumno')->name('seguimiento.index');
    Route::post('seguimiento', [SeguimientoController::class, 'store'])->middleware('permiso:seguimiento.create')->name('seguimiento.store');
    Route::delete('seguimiento/{observacion}', [SeguimientoController::class, 'destroy'])->whereNumber('observacion')->middleware('permiso:seguimiento.create')->name('seguimiento.destroy');
    Route::get('alumnos/{alumno}/estado-cuenta', [AlumnoController::class, 'estadoCuenta'])->name('alumnos.estado-cuenta');
    Route::get('mi/estado-cuenta', [AlumnoController::class, 'miEstadoCuenta'])->name('mi.estado-cuenta');
    Route::get('mi/cobro', [\App\Http\Controllers\Api\V1\CobroController::class, 'show'])->name('mi.cobro');
    Route::post('mi/cobro/mercadopago', [\App\Http\Controllers\Api\V1\CobroController::class, 'mercadoPago'])->middleware('throttle:10,1')->name('mi.cobro.mercadopago');
    Route::get('config/avisos', [\App\Http\Controllers\Api\V1\ConfigAvisosController::class, 'show'])->middleware('permiso:notificaciones.send')->name('config.avisos');
    Route::put('config/avisos', [\App\Http\Controllers\Api\V1\ConfigAvisosController::class, 'update'])->middleware('permiso:notificaciones.send')->name('config.avisos.update');
    Route::post('config/avisos/enviar-cuotas-nuevas', [\App\Http\Controllers\Api\V1\ConfigAvisosController::class, 'enviarCuotasNuevas'])->middleware(['permiso:notificaciones.send', 'throttle:4,1'])->name('config.avisos.enviar');

    // Cuotas
    Route::get('cuotas/catalogo', [CuotaController::class, 'catalogo'])->name('cuotas.catalogo');
    Route::get('cuotas', [CuotaController::class, 'index'])->name('cuotas.index');
    Route::post('cuotas', [CuotaController::class, 'store'])->middleware('permiso:cuotas.create')->name('cuotas.store');
    Route::get('cuotas/{cuota}', [CuotaController::class, 'show'])->whereNumber('cuota')->name('cuotas.show');
    Route::put('cuotas/{cuota}', [CuotaController::class, 'update'])->whereNumber('cuota')->middleware('permiso:cuotas.update')->name('cuotas.update');
    Route::delete('cuotas/{cuota}', [CuotaController::class, 'destroy'])->whereNumber('cuota')->middleware('permiso:cuotas.delete')->name('cuotas.destroy');
    // Facturación mensual y cierre de mes
    Route::middleware('permiso:facturacion.view')->group(function () {
        Route::get('facturacion', [FacturacionController::class, 'index'])->name('facturacion.index');
        Route::get('facturacion/catalogo', [FacturacionController::class, 'catalogo'])->name('facturacion.catalogo');
        Route::get('facturacion/cierre-mes', [FacturacionController::class, 'cierreMes'])->name('facturacion.cierre');
        Route::get('facturacion/{facturacion}', [FacturacionController::class, 'show'])->whereNumber('facturacion')->name('facturacion.show');
        Route::post('facturacion', [FacturacionController::class, 'store'])->middleware('permiso:facturacion.manage')->name('facturacion.store');
        Route::put('facturacion/{facturacion}', [FacturacionController::class, 'update'])->whereNumber('facturacion')->middleware('permiso:facturacion.manage')->name('facturacion.update');
    });

    // Compras
    Route::middleware('permiso:compras.view')->group(function () {
        Route::get('compras/catalogo', [CompraController::class, 'catalogo'])->name('compras.catalogo');
        Route::get('compras/plan', [CompraController::class, 'plan'])->name('compras.plan');
        Route::get('compras', [CompraController::class, 'index'])->name('compras.index');
        Route::get('compras/{orden}', [CompraController::class, 'show'])->whereNumber('orden')->name('compras.show');
        // Cambio de estado: aprobar/rechazar/recibir exige compras.approve y el resto compras.create (CompraService).
        Route::post('compras/{orden}/estado', [CompraController::class, 'estado'])->whereNumber('orden')->middleware('permiso:compras.create|compras.approve')->name('compras.estado');
        Route::middleware('permiso:compras.create')->group(function () {
            Route::post('compras', [CompraController::class, 'store'])->name('compras.store');
            Route::put('compras/{orden}', [CompraController::class, 'update'])->whereNumber('orden')->name('compras.update');
            Route::delete('compras/{orden}', [CompraController::class, 'destroy'])->whereNumber('orden')->name('compras.destroy');
        });
    });

    // Gira a Villa Gesell
    Route::middleware(['permiso:villa_gesell.manage', 'modulo:admin.villa_gesell'])->prefix('villa-gesell')->name('villa-gesell.')->group(function () {
        Route::get('/', [VillaGesellController::class, 'resumen'])->name('resumen');
        Route::put('config', [VillaGesellController::class, 'actualizarConfig'])->name('config');
        Route::get('catalogo', [VillaGesellController::class, 'catalogo'])->name('catalogo');
        Route::get('inscriptos', [VillaGesellController::class, 'inscriptos'])->name('inscriptos.index');
        Route::get('inscriptos/nueva', [VillaGesellController::class, 'nuevaInscripcion'])->name('inscriptos.nueva');
        Route::post('inscriptos', [VillaGesellController::class, 'inscribir'])->name('inscriptos.store');
        Route::get('inscriptos/{inscripto}', [VillaGesellController::class, 'verInscripto'])->whereNumber('inscripto')->name('inscriptos.show');
        Route::put('inscriptos/{inscripto}', [VillaGesellController::class, 'actualizarInscripcion'])->whereNumber('inscripto')->name('inscriptos.update');
        Route::delete('inscriptos/{inscripto}', [VillaGesellController::class, 'eliminarInscripcion'])->whereNumber('inscripto')->name('inscriptos.destroy');
        Route::get('alumnos-disponibles', [VillaGesellController::class, 'alumnosDisponibles'])->name('alumnos-disponibles');
        Route::post('alumnos-rapidos', [VillaGesellController::class, 'alumnoRapido'])->name('alumnos-rapidos');
        Route::post('profesores-rapidos', [VillaGesellController::class, 'profesorRapido'])->name('profesores-rapidos');
        Route::post('bloques-rapidos', [VillaGesellController::class, 'bloqueRapido'])->name('bloques-rapidos');
        Route::get('calendario', [VillaGesellController::class, 'calendario'])->name('calendario');
        Route::post('dias/generar', [VillaGesellController::class, 'generarDias'])->name('dias.generar');
        Route::put('dias/{dia}', [VillaGesellController::class, 'actualizarDia'])->whereNumber('dia')->name('dias.update');
        Route::post('dias/{dia}/slots', [VillaGesellController::class, 'generarTocadas'])->whereNumber('dia')->name('dias.slots');
        Route::post('dias/{dia}/tocadas', [VillaGesellController::class, 'agregarTocada'])->whereNumber('dia')->name('tocadas.store');
        Route::put('tocadas/{tocada}', [VillaGesellController::class, 'actualizarTocada'])->whereNumber('tocada')->name('tocadas.update');
        Route::delete('tocadas/{tocada}', [VillaGesellController::class, 'eliminarTocada'])->whereNumber('tocada')->name('tocadas.destroy');
        Route::get('gastos', [VillaGesellController::class, 'gastos'])->name('gastos.index');
        Route::post('gastos', [VillaGesellController::class, 'guardarGasto'])->name('gastos.store');
        Route::put('gastos/{gasto}', [VillaGesellController::class, 'guardarGasto'])->whereNumber('gasto')->name('gastos.update');
        Route::delete('gastos/{gasto}', [VillaGesellController::class, 'eliminarGasto'])->whereNumber('gasto')->name('gastos.destroy');
        Route::get('insumos', [VillaGesellController::class, 'insumos'])->name('insumos.index');
        Route::post('insumos', [VillaGesellController::class, 'guardarInsumo'])->name('insumos.store');
        Route::put('insumos/{insumo}', [VillaGesellController::class, 'guardarInsumo'])->whereNumber('insumo')->name('insumos.update');
        Route::delete('insumos/{insumo}', [VillaGesellController::class, 'eliminarInsumo'])->whereNumber('insumo')->name('insumos.destroy');
    });

    // Diseño: la misma API JSON que usa el editor web (DisenoEditorController + DisenoPolicy)
    Route::middleware(['permiso:disenos.manage', 'modulo:admin.disenos', 'throttle:300,1'])->prefix('disenos')->name('disenos.')->group(function () {
        Route::get('/', [DisenoEditorController::class, 'index'])->name('index');
        Route::post('/', [DisenoEditorController::class, 'store'])->name('store');
        Route::get('plantillas', [DisenoEditorController::class, 'templates'])->name('plantillas');
        Route::get('plantillas/{id}', [DisenoEditorController::class, 'template'])->name('plantilla');
        Route::get('marca', [DisenoEditorController::class, 'marca'])->name('marca');
        Route::post('marca/kit', [DisenoEditorController::class, 'kitStore'])->middleware('throttle:30,1')->name('kit.store');
        Route::delete('marca/kit/{kit}', [DisenoEditorController::class, 'kitDestroy'])->whereNumber('kit')->name('kit.destroy');
        Route::post('imagenes', [DisenoEditorController::class, 'upload'])->middleware('throttle:60,1')->name('imagenes');
        Route::get('{diseno}', [DisenoEditorController::class, 'show'])->whereNumber('diseno')->name('show');
        Route::put('{diseno}', [DisenoEditorController::class, 'update'])->whereNumber('diseno')->name('update');
        Route::delete('{diseno}', [DisenoEditorController::class, 'destroy'])->whereNumber('diseno')->name('destroy');
        Route::post('{diseno}/paginas', [DisenoEditorController::class, 'storePage'])->whereNumber('diseno')->name('paginas.store');
        Route::post('paginas/{pagina}/duplicar', [DisenoEditorController::class, 'duplicatePage'])->whereNumber('pagina')->name('paginas.duplicar');
        Route::put('paginas/{pagina}', [DisenoEditorController::class, 'updatePage'])->whereNumber('pagina')->name('paginas.update');
        Route::delete('paginas/{pagina}', [DisenoEditorController::class, 'destroyPage'])->whereNumber('pagina')->name('paginas.destroy');
    });

    // Biblioteca (consulta y publicación para todos; moderación con permiso)
    Route::get('biblioteca', [BibliotecaController::class, 'index'])->name('biblioteca.index');
    Route::get('biblioteca/catalogo', [BibliotecaController::class, 'catalogo'])->name('biblioteca.catalogo');
    Route::post('biblioteca', [BibliotecaController::class, 'store'])->middleware('throttle:10,1')->name('biblioteca.store');
    Route::get('biblioteca/{item}', [BibliotecaController::class, 'show'])->whereNumber('item')->name('biblioteca.show');
    Route::get('biblioteca/{item}/archivo', [BibliotecaController::class, 'archivo'])->whereNumber('item')->name('biblioteca.archivo');
    Route::post('biblioteca/{item}/visibilidad', [BibliotecaController::class, 'visibilidad'])->whereNumber('item')->middleware('permiso:biblioteca.admin')->name('biblioteca.visibilidad');
    Route::delete('biblioteca/{item}', [BibliotecaController::class, 'destroy'])->whereNumber('item')->middleware('permiso:biblioteca.admin')->name('biblioteca.destroy');

    // Reportes
    Route::middleware('permiso:reportes.view')->group(function () {
        Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('reportes/excel', [ReporteController::class, 'excel'])->middleware('throttle:10,1')->name('reportes.excel');
        Route::get('reportes/imprimible', [ReporteController::class, 'imprimible'])->middleware('throttle:10,1')->name('reportes.imprimible');
        Route::get('reportes/profesores', [ReporteController::class, 'profesores'])->name('reportes.profesores');
    });

    // Tablero de dirección (Equipo G)
    Route::get('direccion', [\App\Http\Controllers\Api\V1\DireccionController::class, 'index'])->middleware('permiso:reportes.direccion')->name('api.direccion.index');

    // Gastos
    Route::get('gastos/catalogo', [GastoController::class, 'catalogo'])->name('gastos.catalogo');
    Route::get('gastos', [GastoController::class, 'index'])->name('gastos.index');
    Route::post('gastos', [GastoController::class, 'store'])->middleware('permiso:gastos.create')->name('gastos.store');
    Route::get('gastos/{gasto}', [GastoController::class, 'show'])->whereNumber('gasto')->name('gastos.show');
    Route::put('gastos/{gasto}', [GastoController::class, 'update'])->whereNumber('gasto')->middleware('permiso:gastos.update')->name('gastos.update');
    Route::delete('gastos/{gasto}', [GastoController::class, 'destroy'])->whereNumber('gasto')->middleware('permiso:gastos.delete')->name('gastos.destroy');
    Route::post('gastos/{gasto}/decision', [GastoController::class, 'decidir'])->whereNumber('gasto')->middleware('permiso:gastos.approve')->name('gastos.decidir');

    // Pagos
    Route::get('pagos/cuotas-para-cobrar', [PagoController::class, 'cuotasParaCobrar'])->name('pagos.cuotas');
    Route::get('pagos/cuotas/{cuota}/alumnos', [PagoController::class, 'alumnosParaCuota'])->whereNumber('cuota')->name('pagos.alumnos-cuota');
    Route::get('mi/pagos-docente', [PagoController::class, 'misPagosDocente'])->name('mi.pagos-docente');
    Route::get('pagos', [PagoController::class, 'index'])->name('pagos.index');
    Route::post('pagos', [PagoController::class, 'store'])->middleware('permiso:pagos.create')->name('pagos.store');
    Route::get('pagos/{pago}', [PagoController::class, 'show'])->whereNumber('pago')->name('pagos.show');
    Route::put('pagos/{pago}', [PagoController::class, 'update'])->whereNumber('pago')->middleware('permiso:pagos.update')->name('pagos.update');
    Route::post('pagos/{pago}/anular', [PagoController::class, 'anular'])->whereNumber('pago')->name('pagos.anular');
    Route::get('pagos/{pago}/comprobante', [PagoController::class, 'comprobante'])->whereNumber('pago')->name('pagos.comprobante');

    // Eventos y shows
    Route::get('eventos/catalogo', [EventoController::class, 'catalogo'])->middleware('permiso:eventos.view')->name('eventos.catalogo');
    Route::get('eventos', [EventoController::class, 'index'])->name('eventos.index');
    Route::post('eventos', [EventoController::class, 'store'])->middleware('permiso:eventos.create')->name('eventos.store');
    Route::get('eventos/{evento}', [EventoController::class, 'show'])->whereNumber('evento')->name('eventos.show');
    Route::put('eventos/{evento}', [EventoController::class, 'update'])->whereNumber('evento')->middleware('permiso:eventos.update')->name('eventos.update');
    Route::delete('eventos/{evento}', [EventoController::class, 'destroy'])->whereNumber('evento')->middleware('permiso:eventos.delete')->name('eventos.destroy');
    Route::get('shows', [ShowController::class, 'index'])->middleware('permiso:shows.view')->name('shows.index');
    Route::post('shows', [ShowController::class, 'store'])->middleware('permiso:shows.manage')->name('shows.store');
    Route::get('shows/{show}', [ShowController::class, 'show'])->whereNumber('show')->middleware('permiso:shows.view')->name('shows.show');
    Route::put('shows/{show}', [ShowController::class, 'update'])->whereNumber('show')->middleware('permiso:shows.manage')->name('shows.update');
    Route::delete('shows/{show}', [ShowController::class, 'destroy'])->whereNumber('show')->middleware('permiso:shows.manage')->name('shows.destroy');
    Route::get('calendario', [AgendaController::class, 'calendario'])->name('calendario');

    Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
    Route::get('inventario/catalogos', [InventarioController::class, 'catalogos'])->name('inventario.catalogos');
    Route::get('inventario/codigo/{codigo}', [InventarioController::class, 'porCodigo'])->where('codigo', '.+')->name('inventario.codigo');
    Route::post('inventario', [InventarioController::class, 'store'])->name('inventario.store');
    Route::get('inventario/{item}', [InventarioController::class, 'show'])->whereNumber('item')->name('inventario.show');
    Route::put('inventario/{item}', [InventarioController::class, 'update'])->whereNumber('item')->name('inventario.update');
    Route::delete('inventario/{item}', [InventarioController::class, 'destroy'])->whereNumber('item')->middleware('permiso:inventario.delete')->name('inventario.destroy');
    Route::post('inventario/{item}/movimientos', [InventarioController::class, 'movimiento'])->whereNumber('item')->name('inventario.movimiento');

    Route::get('partituras', [PartituraController::class, 'index'])->name('partituras.index');
    Route::post('partituras', [PartituraController::class, 'store'])->middleware('permiso:partituras.admin')->name('partituras.store');
    Route::get('partituras/muestras', [PartituraController::class, 'muestras'])->name('partituras.muestras');
    Route::get('partituras/muestras/{archivo}', [PartituraController::class, 'muestra'])->where('archivo', '[a-z0-9_]+\.wav')->name('partituras.muestra');
    Route::get('partituras/{slug}/archivo', [PartituraController::class, 'archivo'])->name('partituras.archivo');
    Route::post('partituras/{slug}/archivo', [PartituraController::class, 'subirArchivo'])->middleware('permiso:partituras.admin')->name('partituras.archivo.subir');
    Route::get('partituras/{slug}/versiones', [PartituraController::class, 'versiones'])->name('partituras.versiones');
    Route::get('partituras/{slug}/versiones/{numero}', [PartituraController::class, 'version'])->whereNumber('numero')->name('partituras.version');
    // Editar la partitura y el texto del toque: misma regla que la web (EdicionPrograma, partituras.edit o admin).
    Route::put('partituras/{slug}/score', [PartituraController::class, 'guardarScore'])->name('partituras.score');
    Route::put('partituras/{slug}', [PartituraController::class, 'update'])->name('partituras.update');
    Route::delete('partituras/{slug}', [PartituraController::class, 'destroy'])->middleware('permiso:partituras.admin')->name('partituras.destroy');
    Route::get('partituras/{slug}', [PartituraController::class, 'show'])->name('partituras.show');
    // === Equipo E: grabación de referencia, exportación y transcripción ===
    // Subir/ajustar/transcribir: EdicionPrograma::puedeEditar en el controlador (misma regla que la web).
    Route::get('partituras-transcriptor', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'estado'])->name('partituras.transcriptor');
    Route::get('partituras/{slug}/exportar/{formato}', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'exportar'])->whereIn('formato', ['midi', 'musicxml'])->name('partituras.exportar');
    Route::get('partituras/{slug}/audio/{archivo}', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'audio'])->where('archivo', '[0-9]+-[a-z0-9]{16}\.(mp3|wav|m4a|ogg)')->name('partituras.audio');
    Route::post('partituras/{slug}/audio', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'subirAudio'])->middleware('throttle:20,1')->name('partituras.audio.subir');
    // === Equipo E: videos multipista (lectura y edición para la app) ===
    Route::get('partituras/{slug}/video/{archivo}', [\App\Http\Controllers\Api\V1\PartituraVideosController::class, 'ver'])
        ->where('archivo', '[0-9]+-[a-z0-9]{16}\\.(mp4|webm|mov)')
        ->name('partituras.video');
    Route::post('partituras/{slug}/videos', [\App\Http\Controllers\Api\V1\PartituraVideosController::class, 'store'])->middleware('throttle:10,1')->name('partituras.videos.store');
    Route::put('partituras/{slug}/videos/{id}', [\App\Http\Controllers\Api\V1\PartituraVideosController::class, 'update'])->where('id', 'v[a-z0-9]{8}')->name('partituras.videos.update');
    Route::post('partituras/{slug}/videos/{id}/mover', [\App\Http\Controllers\Api\V1\PartituraVideosController::class, 'mover'])->where('id', 'v[a-z0-9]{8}')->name('partituras.videos.mover');
    Route::delete('partituras/{slug}/videos/{id}', [\App\Http\Controllers\Api\V1\PartituraVideosController::class, 'destroy'])->where('id', 'v[a-z0-9]{8}')->name('partituras.videos.destroy');
    Route::put('partituras/{slug}/ficha', [PartituraController::class, 'guardarFicha'])->middleware('permiso:partituras.admin')->name('partituras.ficha');
    Route::put('partituras/{slug}/audio/inicio', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'ajustarInicio'])->name('partituras.audio.inicio');
    Route::post('partituras/{slug}/transcripciones', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'transcribir'])->middleware('throttle:20,1')->name('partituras.transcribir');
    Route::get('partituras/{slug}/transcripciones/{id}', [\App\Http\Controllers\Api\V1\PartituraGrabacionController::class, 'transcripcion'])->whereNumber('id')->name('partituras.transcripcion');

    Route::get('recordatorios/chat', [RecordatorioController::class, 'chat'])->name('recordatorios.chat');
    Route::post('recordatorios/whatsapp', [RecordatorioController::class, 'whatsapp'])->middleware('permiso:notificaciones.send')->name('recordatorios.whatsapp');
    Route::post('recordatorios/mail', [RecordatorioController::class, 'mail'])->middleware('permiso:notificaciones.send')->name('recordatorios.mail');

    Route::get('notificaciones', [NotificacionController::class, 'index'])->name('notificaciones.index');
    Route::post('notificaciones/leer-todas', [NotificacionController::class, 'leerTodas'])->name('notificaciones.leer-todas');
    Route::post('notificaciones/{id}/leer', [NotificacionController::class, 'leer'])->name('notificaciones.leer');
    Route::post('dispositivos', [NotificacionController::class, 'registrarDispositivo'])->name('dispositivos.store');
    Route::delete('dispositivos', [NotificacionController::class, 'quitarDispositivo'])->name('dispositivos.destroy');

    // Auditoría (solo lectura)
    Route::middleware('permiso:auditoria.view')->group(function () {
        Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::get('auditoria/catalogo', [AuditoriaController::class, 'catalogo'])->name('auditoria.catalogo');
        Route::get('auditoria/{auditoria}', [AuditoriaController::class, 'show'])->whereNumber('auditoria')->name('auditoria.show');
    });

    Route::get('roles', [AccesosController::class, 'guia'])->name('roles.guia');
    Route::get('accesos/catalogo', [AccesosController::class, 'catalogo'])->name('accesos.catalogo');
    Route::get('usuarios/catalogo', [UsuarioController::class, 'catalogo'])->name('usuarios.catalogo');
    Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
    Route::post('usuarios', [UsuarioController::class, 'store'])->middleware('permiso:usuarios.create')->name('usuarios.store');
    Route::get('usuarios/{usuario}', [UsuarioController::class, 'show'])->whereNumber('usuario')->name('usuarios.show');
    Route::put('usuarios/{usuario}', [UsuarioController::class, 'update'])->whereNumber('usuario')->middleware('permiso:usuarios.update')->name('usuarios.update');
    Route::post('usuarios/{usuario}/estado', [UsuarioController::class, 'estado'])->whereNumber('usuario')->middleware('permiso:usuarios.update')->name('usuarios.estado');
    Route::post('usuarios/{usuario}/resetear-acceso', [UsuarioController::class, 'resetear'])->whereNumber('usuario')->middleware('permiso:usuarios.update')->name('usuarios.resetear');
    Route::post('usuarios/{usuario}/asignaciones', [AccesosController::class, 'asignar'])->name('usuarios.asignar');
    Route::delete('usuarios/{usuario}/asignaciones/{asignacion}', [AccesosController::class, 'quitar'])->name('usuarios.quitar');

    // Archivo histórico: aportes (cualquier cuenta) y gestión (archivo.*)
    Route::prefix('archivo')->name('archivo.')->group(function () {
        Route::get('catalogo', [ArchivoController::class, 'catalogo'])->name('catalogo');
        Route::get('imagen/{foto}/{ancho}', [ArchivoController::class, 'imagen'])->whereNumber('foto')->whereIn('ancho', ['400', '800', '1200', '2048'])->name('imagen');
        Route::get('aportes', [ArchivoController::class, 'misAportes'])->name('aportes.index');
        Route::post('aportes', [ArchivoController::class, 'aportar'])->middleware('throttle:120,1')->name('aportes.store');
        Route::get('aportes/{foto}', [ArchivoController::class, 'aporte'])->whereNumber('foto')->name('aportes.show');
        Route::put('aportes/{foto}', [ArchivoController::class, 'actualizarAporte'])->whereNumber('foto')->name('aportes.update');
        Route::post('aportes/{foto}/enviar', [ArchivoController::class, 'enviarAporte'])->whereNumber('foto')->name('aportes.enviar');
        Route::delete('aportes/{foto}', [ArchivoController::class, 'eliminarAporte'])->whereNumber('foto')->name('aportes.destroy');

        Route::middleware('permiso:archivo.view|archivo.manage|archivo.moderate')->prefix('gestion')->name('gestion.')->group(function () {
            Route::get('resumen', [ArchivoGestionController::class, 'resumen'])->name('resumen');
            Route::get('moderacion', [ArchivoGestionController::class, 'moderacion'])->name('moderacion');
            Route::get('personas', [ArchivoGestionController::class, 'personas'])->name('personas');
            Route::get('fotos', [ArchivoGestionController::class, 'fotos'])->name('fotos.index');
            Route::post('fotos', [ArchivoGestionController::class, 'subir'])->middleware('throttle:240,1')->name('fotos.store');
            Route::post('fotos/lote', [ArchivoGestionController::class, 'lote'])->name('fotos.lote');
            Route::post('fotos/orden', [ArchivoGestionController::class, 'ordenar'])->name('fotos.orden');
            Route::get('fotos/{foto}', [ArchivoGestionController::class, 'foto'])->whereNumber('foto')->name('fotos.show');
            Route::put('fotos/{foto}', [ArchivoGestionController::class, 'actualizar'])->whereNumber('foto')->name('fotos.update');
            Route::post('fotos/{foto}/imagen', [ArchivoGestionController::class, 'reemplazar'])->whereNumber('foto')->name('fotos.imagen');
            Route::post('fotos/{foto}/estado', [ArchivoGestionController::class, 'estado'])->whereNumber('foto')->name('fotos.estado');
            Route::delete('fotos/{foto}', [ArchivoGestionController::class, 'eliminar'])->whereNumber('foto')->name('fotos.destroy');
            Route::get('capitulos', [ArchivoGestionController::class, 'capitulos'])->name('capitulos.index');
            Route::post('capitulos', [ArchivoGestionController::class, 'guardarCapitulo'])->name('capitulos.store');
            Route::put('capitulos/{capitulo}', [ArchivoGestionController::class, 'guardarCapitulo'])->whereNumber('capitulo')->name('capitulos.update');
            Route::delete('capitulos/{capitulo}', [ArchivoGestionController::class, 'eliminarCapitulo'])->whereNumber('capitulo')->name('capitulos.destroy');
            Route::get('eventos', [ArchivoGestionController::class, 'acontecimientos'])->name('eventos.index');
            Route::post('eventos', [ArchivoGestionController::class, 'guardarAcontecimiento'])->name('eventos.store');
            Route::get('eventos/{acontecimiento}', [ArchivoGestionController::class, 'acontecimiento'])->whereNumber('acontecimiento')->name('eventos.show');
            Route::put('eventos/{acontecimiento}', [ArchivoGestionController::class, 'guardarAcontecimiento'])->whereNumber('acontecimiento')->name('eventos.update');
            Route::delete('eventos/{acontecimiento}', [ArchivoGestionController::class, 'eliminarAcontecimiento'])->whereNumber('acontecimiento')->name('eventos.destroy');
        });
    });

    // === Equipo F: Comunidad (difusión, shows y ensayos, préstamos) ===
    Route::middleware('permiso:difusion.send')->prefix('difusiones')->name('difusiones.')->group(function () {
        Route::get('catalogo', [\App\Http\Controllers\Api\V1\DifusionController::class, 'catalogo'])->name('catalogo');
        Route::get('/', [\App\Http\Controllers\Api\V1\DifusionController::class, 'index'])->name('index');
        Route::post('vista-previa', [\App\Http\Controllers\Api\V1\DifusionController::class, 'vistaPrevia'])->middleware('throttle:60,1')->name('vista-previa');
        Route::post('/', [\App\Http\Controllers\Api\V1\DifusionController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('{difusion}', [\App\Http\Controllers\Api\V1\DifusionController::class, 'show'])->whereNumber('difusion')->name('show');
        Route::post('{difusion}/cancelar', [\App\Http\Controllers\Api\V1\DifusionController::class, 'cancelar'])->whereNumber('difusion')->name('cancelar');
    });
    Route::get('shows/plan-catalogo', [\App\Http\Controllers\Api\V1\ShowPlanController::class, 'catalogo'])->middleware('permiso:shows.view')->name('shows.plan-catalogo');
    Route::middleware('permiso:shows.view')->group(function () {
        $plan = \App\Http\Controllers\Api\V1\ShowPlanController::class;
        Route::get('shows/{show}/convocados', [$plan, 'convocados'])->whereNumber('show')->name('shows.convocados');
        Route::put('shows/{show}/asistencia', [$plan, 'asistencia'])->whereNumber('show')->name('shows.asistencia');
        Route::put('shows/{show}/logistica', [$plan, 'logistica'])->whereNumber('show')->name('shows.logistica');
        Route::put('shows/{show}/temas', [$plan, 'temas'])->whereNumber('show')->name('shows.temas');
        Route::put('shows/{show}/instrumentos', [$plan, 'instrumentos'])->whereNumber('show')->name('shows.instrumentos');
        Route::post('shows/{show}/ensayos', [$plan, 'crearEnsayo'])->whereNumber('show')->name('shows.ensayos.store');
        Route::get('show-ensayos/{ensayo}', [$plan, 'verEnsayo'])->whereNumber('ensayo')->name('shows.ensayos.show');
        Route::put('show-ensayos/{ensayo}', [$plan, 'actualizarEnsayo'])->whereNumber('ensayo')->name('shows.ensayos.update');
        Route::delete('show-ensayos/{ensayo}', [$plan, 'eliminarEnsayo'])->whereNumber('ensayo')->name('shows.ensayos.destroy');
        Route::put('show-ensayos/{ensayo}/asistencia', [$plan, 'asistenciaEnsayo'])->whereNumber('ensayo')->name('shows.ensayos.asistencia');
    });
    Route::get('mi/shows', [\App\Http\Controllers\Api\V1\MiShowController::class, 'index'])->name('mi.shows');
    Route::get('mi/shows/{show}', [\App\Http\Controllers\Api\V1\MiShowController::class, 'show'])->whereNumber('show')->name('mi.shows.show');
    Route::post('mi/shows/{show}/confirmacion', [\App\Http\Controllers\Api\V1\MiShowController::class, 'confirmar'])->whereNumber('show')->middleware('throttle:30,1')->name('mi.shows.confirmar');
    Route::get('inventario/prestamos', [\App\Http\Controllers\Api\V1\PrestamoController::class, 'index'])->middleware('permiso:inventario.view')->name('inventario.prestamos.index');
    Route::post('inventario/{item}/prestamos', [\App\Http\Controllers\Api\V1\PrestamoController::class, 'store'])->whereNumber('item')->middleware('permiso:inventario.update')->name('inventario.prestamos.store');
    Route::post('inventario/prestamos/{prestamo}/devolucion', [\App\Http\Controllers\Api\V1\PrestamoController::class, 'devolver'])->whereNumber('prestamo')->middleware('permiso:inventario.update')->name('inventario.prestamos.devolucion');
    Route::get('mi/prestamos', [\App\Http\Controllers\Api\V1\PrestamoController::class, 'mios'])->name('mi.prestamos');
    // === Fin Equipo F ===
    // === Equipo C: cuentas, preinscripción, legajo y ciclo lectivo (con sesión) ===
    Route::post('personas/{persona}/codigo-alta', [\App\Http\Controllers\Api\V1\CuentasController::class, 'codigoAlta'])->middleware('throttle:20,1')->name('personas.codigo-alta');
    Route::middleware('permiso:usuarios.permissions')->group(function () {
        Route::get('configuracion/cuentas', [\App\Http\Controllers\Api\V1\CuentasController::class, 'ajustes'])->name('configuracion.cuentas');
        Route::put('configuracion/cuentas', [\App\Http\Controllers\Api\V1\CuentasController::class, 'guardarAjustes'])->name('configuracion.cuentas.update');
    });
    // Bandeja de preinscripciones (app).
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('preinscripciones', [\App\Http\Controllers\Api\V1\PreinscripcionController::class, 'index'])->name('preinscripciones.api.index');
    });
    Route::middleware('permiso:alumnos.create')->group(function () {
        Route::post('preinscripciones/{preinscripcion}/aprobar', [\App\Http\Controllers\Api\V1\PreinscripcionController::class, 'aprobar'])->name('preinscripciones.api.aprobar');
        Route::post('preinscripciones/{preinscripcion}/rechazar', [\App\Http\Controllers\Api\V1\PreinscripcionController::class, 'rechazar'])->name('preinscripciones.api.rechazar');
    });
    // Legajo de menor (app): la carga del apto es POST multipart.
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('personas/{persona}/legajo', [\App\Http\Controllers\Api\V1\LegajoMenorController::class, 'show'])->name('personas.legajo.api');
        Route::get('personas/{persona}/legajo/apto', [\App\Http\Controllers\Api\V1\LegajoMenorController::class, 'apto'])->name('personas.legajo.apto.api');
    });
    Route::middleware('permiso:alumnos.update')->group(function () {
        Route::post('personas/{persona}/legajo', [\App\Http\Controllers\Api\V1\LegajoMenorController::class, 'update'])->name('personas.legajo.update.api');
    });
    // Ciclo lectivo y reinscripción (app y administración).
    Route::get('mi/reinscripcion', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'miReinscripcion'])->name('mi.reinscripcion');
    Route::post('mi/reinscripcion', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'confirmar'])->name('mi.reinscripcion.confirmar');
    // Calendario de ciclos: lectura para cualquier cuenta logueada (no tiene datos personales).
    Route::get('ciclos-lectivos', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'index'])->name('ciclos.api.index');
    Route::get('ciclos-lectivos/{ciclo}/calendario', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'calendario'])->whereNumber('ciclo')->name('ciclos.api.calendario');
    Route::middleware('permiso:alumnos.view')->group(function () {
        Route::get('ciclos-lectivos/{ciclo}/reinscripciones', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'reinscripciones'])->name('ciclos.api.reinscripciones');
    });
    Route::middleware('permiso:alumnos.update')->group(function () {
        Route::post('ciclos-lectivos', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'store'])->name('ciclos.api.store');
        Route::post('reinscripciones/{reinscripcion}/baja', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'baja'])->name('reinscripciones.api.baja');
    });
    // Montos y cuotas del ciclo (escritura).
    Route::middleware('permiso:cuotas.update')->group(function () {
        Route::post('ciclos-lectivos/{ciclo}/montos', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'montos'])->whereNumber('ciclo')->name('ciclos.api.montos');
    });
    Route::middleware('permiso:cuotas.create')->group(function () {
        Route::post('ciclos-lectivos/{ciclo}/cuotas', [\App\Http\Controllers\Api\V1\CicloLectivoController::class, 'cuotas'])->name('ciclos.api.cuotas');
    });
    // === Fin Equipo C (con sesión) ===
    // === Equipo D: app móvil ===
    // Asistencia propia del alumno (porcentaje por bloque y mes, últimas clases y horario semanal).
    Route::get('mi/asistencia', \App\Http\Controllers\Api\V1\MiAsistenciaController::class)->name('mi.asistencia');
    // Administración: cerrar sesiones de la app de otra cuenta (celular perdido, cambio de dueño).
    Route::delete('usuarios/{usuario}/sesiones/{sesion}', [\App\Http\Controllers\Api\V1\SesionesUsuarioController::class, 'cerrar'])->whereNumber(['usuario', 'sesion'])->name('usuarios.sesiones.destroy');
    Route::delete('usuarios/{usuario}/sesiones', [\App\Http\Controllers\Api\V1\SesionesUsuarioController::class, 'cerrarTodas'])->whereNumber('usuario')->name('usuarios.sesiones.destroy-todas');
    // === Equipo B: Finanzas ===
    Route::post('gastos/{gasto}/restaurar', [GastoController::class, 'restaurar'])->withTrashed()->whereNumber('gasto')->middleware('permiso:gastos.delete')->name('gastos.restaurar');
    Route::middleware(['permiso:villa_gesell.manage', 'modulo:admin.villa_gesell'])->prefix('villa-gesell')->name('villa-gesell.')->group(function () {
        Route::get('gastos/papelera', [VillaGesellController::class, 'papeleraGastos'])->name('gastos.papelera');
        Route::post('gastos/{gasto}/restaurar', [VillaGesellController::class, 'restaurarGasto'])->withTrashed()->whereNumber('gasto')->name('gastos.restaurar');
    });
    Route::post('cuotas/lote/vista-previa', [\App\Http\Controllers\Api\V1\CuotaLoteController::class, 'vistaPrevia'])->name('cuotas.lote.vista-previa');
    Route::post('cuotas/lote', [\App\Http\Controllers\Api\V1\CuotaLoteController::class, 'generar'])->name('cuotas.lote.generar');
    Route::get('morosos', [\App\Http\Controllers\Api\V1\MorosoController::class, 'index'])->name('morosos.index');
    Route::post('morosos/recordatorios', [\App\Http\Controllers\Api\V1\MorosoController::class, 'recordarMasivo'])->name('morosos.recordatorios');
    Route::post('morosos/{alumno}/recordatorio', [\App\Http\Controllers\Api\V1\MorosoController::class, 'recordar'])->whereNumber('alumno')->name('morosos.recordar');
    Route::get('pagos/{pago}/recibo', [\App\Http\Controllers\Api\V1\PagoController::class, 'recibo'])->whereNumber('pago')->name('pagos.recibo');
    Route::get('comprobantes/{comprobante}/pdf', [\App\Http\Controllers\Api\V1\ComprobanteController::class, 'pdf'])->whereNumber('comprobante')->middleware('permiso:comprobantes.view')->name('comprobantes.pdf');
    Route::get('liquidaciones/{liquidacion}/recibo.pdf', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'reciboPdf'])->whereNumber('liquidacion')->middleware('throttle:20,1')->name('liquidaciones.recibo.pdf');
    // === Fin Equipo B ===
    // === Equipo G: progreso por toque, liquidación docente y tablero de dirección ===
    Route::get('mi/progreso', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'mio'])->name('mi.progreso');
    Route::get('mi/liquidaciones', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'mias'])->name('mi.liquidaciones');
    // Gestión de liquidaciones (administración, Equipo G tanda 5)
    Route::middleware('permiso:liquidaciones.view')->prefix('gestion/liquidaciones')->name('api.liquidaciones.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'index'])->name('index');
        Route::middleware('permiso:liquidaciones.manage')->group(function () {
            Route::post('/generar', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'generar'])->name('generar');
            Route::post('/{liquidacion}/aprobar', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'aprobar'])->whereNumber('liquidacion')->name('aprobar');
            Route::post('/{liquidacion}/pagar', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'pagar'])->whereNumber('liquidacion')->name('pagar');
        });
    });
    Route::get('liquidaciones/{liquidacion}', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'show'])->whereNumber('liquidacion')->name('liquidaciones.show');
    Route::get('liquidaciones/{liquidacion}/recibo', [\App\Http\Controllers\Api\V1\LiquidacionController::class, 'recibo'])->whereNumber('liquidacion')->middleware('throttle:20,1')->name('liquidaciones.recibo');
    Route::middleware('permiso:seguimiento.view')->prefix('progreso')->name('progreso.')->group(function () {
        Route::get('bloques', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'bloques'])->name('bloques');
        Route::get('bloques/{bloque}', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'bloque'])->whereNumber('bloque')->name('bloque');
        Route::get('alumnos/{alumno}', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'alumno'])->whereNumber('alumno')->name('alumno');
        Route::get('reporte', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'reporte'])->name('reporte');
        Route::middleware('permiso:seguimiento.create')->group(function () {
            Route::post('bloques/{bloque}/estado', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'estado'])->whereNumber('bloque')->name('estado');
            Route::post('evaluaciones', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'evaluacion'])->name('evaluaciones');
            Route::post('promociones/{promocion}/confirmar', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'confirmar'])->whereNumber('promocion')->name('promociones.confirmar');
            Route::post('promociones/{promocion}/descartar', [\App\Http\Controllers\Api\V1\ProgresoController::class, 'descartar'])->whereNumber('promocion')->name('promociones.descartar');
        });
    });
});
