<?php

/*
|--------------------------------------------------------------------------
| Módulo de trámite documentario
|--------------------------------------------------------------------------
| Rutas del módulo, con prefijo /tramite (ver RouteServiceProvider).
| Las vistas viven en resources/views/tramite y usan Metronic 8.3.3 (public/assets-tramite).
*/

use App\Http\Controllers\Tramite\PreviewCorreoController;
use Illuminate\Support\Facades\Route;

// Vistas de muestra de los layouts y los correos, solo en entorno local.
if (app()->environment('local')) {
    Route::view('/preview/personal', 'tramite.preview.personal')->name('tramite.preview.personal');
    Route::view('/preview/estudiante', 'tramite.preview.estudiante')->name('tramite.preview.estudiante');
    Route::get('/preview/correos/{correo}', PreviewCorreoController::class)
        ->whereIn('correo', PreviewCorreoController::CORREOS)
        ->name('tramite.preview.correo');
}
