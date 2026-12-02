<?php

/*
|--------------------------------------------------------------------------
| Módulo de trámite documentario
|--------------------------------------------------------------------------
| Rutas del módulo, con prefijo /tramite (ver RouteServiceProvider).
| Las vistas viven en resources/views/tramite y usan Metronic 8.3.3 (public/assets-tramite).
*/

use Illuminate\Support\Facades\Route;

// Vistas de muestra de los layouts, solo en entorno local.
if (app()->environment('local')) {
    Route::view('/preview/personal', 'tramite.preview.personal')->name('tramite.preview.personal');
    Route::view('/preview/estudiante', 'tramite.preview.estudiante')->name('tramite.preview.estudiante');
}
