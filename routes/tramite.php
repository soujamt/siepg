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
| Lo que cada uno puede ver o hacer lo deciden las políticas de app/Policies/Tramite.
*/

use App\Http\Controllers\Tramite\DocumentoController;
use App\Http\Controllers\Tramite\PreviewCorreoController;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use Illuminate\Support\Facades\Route;

Route::middleware(AccesoPersonal::class)->prefix('personal')->name('tramite.personal.')->group(function () {
    Route::get('/documentos/{documento}', DocumentoController::class)->can('view', 'documento')->name('documento');
});

Route::middleware(AccesoEstudiante::class)->prefix('estudiante')->name('tramite.estudiante.')->group(function () {
    Route::get('/documentos/{documento}', DocumentoController::class)->can('view', 'documento')->name('documento');
});

// Vistas de muestra de los layouts y los correos, solo en entorno local.
if (app()->environment('local')) {
    Route::view('/preview/personal', 'tramite.preview.personal')->name('tramite.preview.personal');
    Route::view('/preview/estudiante', 'tramite.preview.estudiante')->name('tramite.preview.estudiante');
    Route::get('/preview/correos/{correo}', PreviewCorreoController::class)
        ->whereIn('correo', PreviewCorreoController::CORREOS)
        ->name('tramite.preview.correo');
}
