<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Models\Tramite\Documento;
use App\Services\Tramite\AlmacenDocumentos;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Muestra en el navegador un PDF adjunto, desde el disco privado del módulo.
 * El permiso lo da DocumentoPolicy::view en la ruta (->can('view', 'documento')).
 */
class DocumentoController extends Controller
{
    public function __invoke(Documento $documento, AlmacenDocumentos $almacen): StreamedResponse
    {
        return $almacen->ver($documento);
    }
}
