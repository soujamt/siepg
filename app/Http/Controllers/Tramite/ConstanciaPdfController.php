<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Models\Tramite\Constancia;
use App\Services\Tramite\ConstanciaPdf;
use Illuminate\Http\Response;

/**
 * Abre en el navegador el PDF de la constancia, para imprimirlo.
 * El permiso lo da ConstanciaPolicy::imprimir en la ruta (->can('imprimir', 'constancia')).
 */
class ConstanciaPdfController extends Controller
{
    public function __invoke(Constancia $constancia, ConstanciaPdf $pdf): Response
    {
        return $pdf->pdf($constancia)->stream(ConstanciaPdf::nombreArchivo($constancia));
    }
}
