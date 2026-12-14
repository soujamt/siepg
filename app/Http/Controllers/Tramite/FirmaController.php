<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Models\Tramite\Firma;
use App\Services\Tramite\AlmacenDocumentos;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Muestra la imagen de la firma de un responsable, desde el disco privado del módulo. Solo la ve Administración
 * (->can('tramite.administrar') en la ruta) y no se guarda en la caché del navegador.
 */
class FirmaController extends Controller
{
    public function __invoke(Firma $firma): StreamedResponse
    {
        $disco = Storage::disk(AlmacenDocumentos::DISCO);
        abort_unless($disco->exists($firma->ruta), 404);

        return $disco->response($firma->ruta, 'firma.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
