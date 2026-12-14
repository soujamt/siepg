<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Models\Tramite\Informe;
use App\Services\Tramite\Informes;
use Illuminate\Http\Response;

/**
 * Abre en el navegador el PDF de un informe, tal como se guardó al generarlo.
 * El permiso lo da InformePolicy::view en la ruta (->can('view', 'informe')).
 */
class InformePdfController extends Controller
{
    public function __invoke(Informe $informe, Informes $informes): Response
    {
        return response($informes->contenido($informe), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$informe->nombreArchivo().'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
