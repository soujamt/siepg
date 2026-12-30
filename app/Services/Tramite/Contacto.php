<?php

namespace App\Services\Tramite;

/** Dónde está la Escuela y a quién escribirle: lo que se le dice al estudiante en las pantallas y en los correos. */
final class Contacto
{
    /** La mesa de partes, que atiende Secretaría Académica. */
    public const MESA_DE_PARTES = 'mesadepartes_epg@unu.edu.pe';

    /** Donde se manda el comprobante de un pago que no figura en SIEPG. */
    public const CONTABILIDAD = 'contabilidad_epg@unu.edu.pe';

    public const DIRECCION = 'Carretera Federico Basadre km 6.200, Pucallpa';
}
