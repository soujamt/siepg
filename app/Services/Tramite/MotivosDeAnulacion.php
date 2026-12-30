<?php

namespace App\Services\Tramite;

use App\Models\Tramite\Expediente;

/**
 * Los motivos de siempre para anular un expediente. Cada uno escribe el texto que leerá el estudiante, dicho para él, y quien anula
 * lo puede cambiar. Ninguno viene elegido: el texto que se envía sale de una decisión, no de lo que ya estaba puesto.
 */
final class MotivosDeAnulacion
{
    /** @return array<string, array{0: string, 1: string}> clave => [cómo lo ve la oficina, lo que escribe] */
    public static function de(Expediente $expediente): array
    {
        $pedido = Pedido::pendiente($expediente);

        return array_filter([
            'no-la-necesita' => ['Ya no la necesita', 'Nos pediste anularla porque ya no la necesitas.'],
            // Con número, ya está hecha: lo común es que tenga un error. Sin él, que la haya pedido de más
            'error' => $expediente->constancia ? ['Salió con un error', 'Tu constancia salió con un dato equivocado y hay que hacerla de nuevo.'] : null,
            'repetida' => $expediente->constancia ? null : ['La pidió dos veces', 'La pediste dos veces. Seguimos con tu otra solicitud.'],
            'sin-corregir' => match (true) {
                $pedido === null => null,
                $pedido->soloFisico() => ['No entregó lo que se le pidió', 'No recibimos los documentos que te pedimos el '.$pedido->cuando()->format('d/m/Y').'.'],
                default => ['No la corrigió', 'No recibimos la corrección que te pedimos el '.$pedido->cuando()->format('d/m/Y').'.'],
            },
            'otro' => ['Otro motivo', ''],
        ]);
    }

    /** @return array<string, array{0: string, 1: string}> para cerrar una cuenta nueva (CuentaNueva), que anula también sus solicitudes */
    public static function deCuenta(): array
    {
        return [
            'de-otro' => ['El récord es de otra persona', 'El récord académico que adjuntaste es de otra persona, así que no pudimos comprobar que estos datos sean tuyos.'],
            'no-figura' => ['No figura en la Escuela', 'No encontramos que hayas estudiado en la Escuela de Posgrado con estos datos.'],
            'otro' => ['Otro motivo', ''],
        ];
    }
}
