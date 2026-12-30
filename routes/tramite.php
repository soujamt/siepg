<?php

/*
|--------------------------------------------------------------------------
| Módulo de trámite documentario
|--------------------------------------------------------------------------
| Rutas del módulo, con prefijo /tramite (ver RouteServiceProvider).
| Las vistas viven en resources/views/tramite y usan Metronic 8.3.3 (public/assets-tramite).
|
| /tramite/personal/*    personal de SIEPG que pertenece a un área del trámite (AccesoPersonal)
| /tramite/estudiante/*  estudiantes con sesión en la plataforma (AccesoEstudiante)
| /tramite/cuenta/*      crear una cuenta o cambiar una contraseña olvidada, sin sesión (se llega desde /plataforma/login)
| Lo que cada uno puede ver o hacer lo deciden las políticas de app/Policies/Tramite.
*/

use App\Http\Controllers\Tramite\ConstanciaPdfController;
use App\Http\Controllers\Tramite\CuentaController;
use App\Http\Controllers\Tramite\DocumentoController;
use App\Http\Controllers\Tramite\EstudianteController;
use App\Http\Controllers\Tramite\FirmaController;
use App\Http\Controllers\Tramite\InformePdfController;
use App\Http\Controllers\Tramite\PersonalController;
use App\Http\Controllers\Tramite\PreviewCorreoController;
use App\Http\Controllers\Tramite\VentanillaController;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use Illuminate\Support\Facades\Route;

Route::middleware(AccesoPersonal::class)->prefix('personal')->name('tramite.personal.')->group(function () {
    Route::get('/', [PersonalController::class, 'inicio'])->name('inicio');
    Route::get('/recepcion', [PersonalController::class, 'recepcion'])->can('tramite.recepcion')->name('recepcion');
    Route::get('/evaluacion', [PersonalController::class, 'evaluacion'])->can('tramite.evaluacion')->name('evaluacion');
    Route::get('/expedientes', [PersonalController::class, 'expedientes'])->can('viewAny', Expediente::class)->name('expedientes');
    Route::get('/expedientes/{expediente}', [PersonalController::class, 'expediente'])->can('view', 'expediente')->name('expediente');
    Route::get('/ventanilla', VentanillaController::class)->can('viewAny', Expediente::class)->name('ventanilla');
    Route::get('/constancias', [PersonalController::class, 'constancias'])->can('tramite.reportes')->name('constancias');
    Route::get('/constancias/{constancia}/pdf', ConstanciaPdfController::class)->can('imprimir', 'constancia')->name('constancia.pdf');
    Route::get('/informes/{informe}/pdf', InformePdfController::class)->can('view', 'informe')->name('informe.pdf');
    Route::get('/reportes', [PersonalController::class, 'reportes'])->can('tramite.reportes')->name('reportes');
    Route::get('/tipos', [PersonalController::class, 'tipos'])->can('viewAny', Tipo::class)->name('tipos');
    Route::get('/tipos/nuevo', [PersonalController::class, 'nuevoTipo'])->can('create', Tipo::class)->name('tipos.nuevo');
    Route::get('/tipos/{tipo}/editar', [PersonalController::class, 'editarTipo'])->can('update', 'tipo')->name('tipos.editar');
    Route::get('/areas', [PersonalController::class, 'areas'])->can('tramite.administrar')->name('areas');
    Route::get('/areas/agregar', [PersonalController::class, 'agregarPersona'])->can('tramite.administrar')->name('areas.agregar');
    Route::get('/areas/{area}/firma', [PersonalController::class, 'firma'])->can('tramite.administrar')->name('areas.firma');
    Route::get('/firmas/{firma}', FirmaController::class)->can('tramite.administrar')->name('firma');
    Route::get('/documentos/{documento}', DocumentoController::class)->can('view', 'documento')->name('documento');
    Route::post('/salir', [PersonalController::class, 'salir'])->name('salir');
});

Route::middleware(AccesoEstudiante::class)->prefix('estudiante')->name('tramite.estudiante.')->group(function () {
    Route::get('/', [EstudianteController::class, 'inicio'])->name('inicio');
    Route::get('/nueva', [EstudianteController::class, 'nueva'])->can('create', Expediente::class)->name('nueva');
    Route::get('/expedientes/{expediente}', [EstudianteController::class, 'expediente'])->can('view', 'expediente')->name('expediente');
    Route::get('/documentos/{documento}', DocumentoController::class)->can('view', 'documento')->name('documento');
    Route::post('/salir', [EstudianteController::class, 'salir'])->name('salir');
});

Route::prefix('cuenta')->name('tramite.cuenta.')->group(function () {
    Route::middleware('auth.plataforma.redirect.sesion')->group(function () {
        Route::get('/nueva', [CuentaController::class, 'nueva'])->name('nueva');
        Route::get('/confirmar', [CuentaController::class, 'confirmar'])->name('confirmar');
        Route::get('/olvide', [CuentaController::class, 'olvide'])->name('olvide');
    });
    // Con la sesión abierta también: el enlace puede ser de otra cuenta
    Route::get('/clave/{token}', [CuentaController::class, 'clave'])->name('clave');
});

// Vistas de muestra de los layouts y los correos, solo en entorno local.
if (app()->environment('local')) {
    Route::view('/preview/personal', 'tramite.preview.personal')->name('tramite.preview.personal');
    Route::view('/preview/estudiante', 'tramite.preview.estudiante')->name('tramite.preview.estudiante');
    Route::get('/preview/correos/{correo}', PreviewCorreoController::class)
        ->whereIn('correo', PreviewCorreoController::CORREOS)
        ->name('tramite.preview.correo');
}
