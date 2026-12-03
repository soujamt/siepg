<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Mail\Tramite\ConstanciaListaMail;
use App\Mail\Tramite\CorreoTramite;
use App\Mail\Tramite\ExpedienteAnuladoMail;
use App\Mail\Tramite\ExpedienteObservadoMail;
use App\Models\Persona;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;

/**
 * Muestra los correos del módulo con datos de ejemplo, para revisar su diseño en el navegador.
 * Solo existe en local (ver routes/tramite.php) y no toca la base de datos.
 */
class PreviewCorreoController extends Controller
{
    public const CORREOS = ['observado', 'observado-recepcion', 'lista', 'anulado'];

    public function __invoke(string $correo): CorreoTramite
    {
        $expediente = $this->expedienteDeEjemplo();

        $mail = match ($correo) {
            'observado' => new ExpedienteObservadoMail($expediente, $this->area(Area::COORDINACION, 'Coordinación Académica'),
                'El récord académico adjunto no corresponde al semestre 2026-I. Adjunta el récord actualizado que genera SIEPG en tu plataforma.'),
            'observado-recepcion' => new ExpedienteObservadoMail($expediente, $this->area(Area::SECRETARIA, 'Secretaría Académica'),
                'La solicitud no tiene tu firma. Fírmala y vuelve a adjuntarla en PDF.'),
            'lista' => new ConstanciaListaMail($expediente),
            'anulado' => new ExpedienteAnuladoMail($expediente,
                'Pediste una constancia de egresado, pero aún no culminas el plan de estudios. Solicita una constancia de estudios.'),
            default => abort(404),
        };

        return $mail->enVistaPrevia();
    }

    private function expedienteDeEjemplo(): Expediente
    {
        $expediente = new Expediente(['codigo' => 'EXP-2026-0124']);
        $expediente->setRelation('tipo', new Tipo(['nombre' => 'Constancia de egresado']));
        $expediente->setRelation('persona', new Persona(['nombre' => 'ANA MARÍA', 'nombre_completo' => 'ANA MARÍA TORRES RÍOS']));
        $expediente->setRelation('constancia', new Constancia(['numero' => '039-2026-EPG']));

        return $expediente;
    }

    private function area(string $codigo, string $nombre): Area
    {
        return new Area(['codigo' => $codigo, 'nombre' => $nombre]);
    }
}
