<?php

namespace App\Services\Tramite;

use App\Models\Programa;
use App\Models\Tramite\Constancia;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * PDF de la constancia que Secretaría imprime para la firma del director. Se arma al momento con los datos
 * del expediente y no se guarda: la constancia válida es la firmada en papel.
 *
 * Formato provisional hasta que Secretaría Académica entregue los oficiales. El encabezado y el cierre están en
 * tramite/pdf/constancia.blade.php, y el texto de cada tipo en tramite/pdf/textos/{código del tipo}.blade.php;
 * un tipo nuevo sin texto propio usa textos/general.blade.php.
 */
class ConstanciaPdf
{
    private const ID_GENERO_FEMENINO = 2;

    private const ID_TIPO_DOCUMENTO_DNI = 1;

    private const PROGRAMA_DOCTORADO = 2;

    public function pdf(Constancia $constancia): DocumentoPdf
    {
        return Pdf::loadView('tramite.pdf.constancia', $this->datos($constancia))->setPaper('a4');
    }

    /** El HTML del PDF, para revisar el texto sin generar el archivo. */
    public function vista(Constancia $constancia): View
    {
        return view('tramite.pdf.constancia', $this->datos($constancia));
    }

    /** "constancia-001-2026-epg.pdf" */
    public static function nombreArchivo(Constancia $constancia): string
    {
        return 'constancia-'.strtolower($constancia->numero).'.pdf';
    }

    /** @return array<string, mixed> */
    private function datos(Constancia $constancia): array
    {
        $constancia->loadMissing([
            'expediente.tipo',
            'expediente.persona',
            'expediente.admitido.programa_proceso.admision',
            'expediente.admitido.programa_proceso.programa_plan.programa',
        ]);
        $expediente = $constancia->expediente;
        $persona = $expediente->persona;
        $proceso = $expediente->admitido?->programa_proceso;
        $femenino = (int) $persona->id_genero === self::ID_GENERO_FEMENINO;
        $o = $femenino ? 'a' : 'o';

        $documento = ((int) $persona->id_tipo_documento === self::ID_TIPO_DOCUMENTO_DNI ? 'DNI' : 'documento de identidad')
            ." N° {$persona->numero_documento}";
        $codigo = $expediente->admitido?->admitido_codigo;
        $vistaTexto = "tramite.pdf.textos.{$expediente->tipo->codigo}";

        return [
            'constancia' => $constancia,
            'expediente' => $expediente,
            'titulo' => mb_strtoupper($expediente->tipo->nombre),
            'texto' => view()->exists($vistaTexto) ? $vistaTexto : 'tramite.pdf.textos.general',
            'estudiante' => mb_strtoupper(trim("{$persona->apellido_paterno} {$persona->apellido_materno}").", {$persona->nombre}"),
            'identificacion' => "identificad{$o} con {$documento}".($codigo ? " y código de matrícula N° {$codigo}" : ''),
            'programa' => self::programa($proceso?->programa_plan?->programa),
            'admision' => $proceso?->admision ? self::admision($proceso->admision->admision) : null,
            'o' => $o,
            'interesado' => $femenino ? 'de la interesada' : 'del interesado',
            'fecha' => 'Pucallpa, '.($expediente->emitido_at ?? $constancia->created_at)->locale('es')->isoFormat('LL'),
        ];
    }

    /**
     * El programa con sus artículos, para escribir "estudiante de la MAESTRÍA EN ..." o "del DOCTORADO EN ...".
     * SIEPG guarda el subprograma y la mención en mayúsculas y sin tildes.
     *
     * @return array{nombre: string, de: string, en: string, a: string}
     */
    private static function programa(?Programa $programa): array
    {
        if ($programa === null) {
            return ['nombre' => 'SU PROGRAMA DE POSGRADO', 'de' => 'de', 'en' => 'en', 'a' => 'a'];
        }

        $doctorado = (int) $programa->programa_tipo === self::PROGRAMA_DOCTORADO;
        $nombre = ($doctorado ? 'DOCTORADO EN ' : 'MAESTRÍA EN ').mb_strtoupper(trim($programa->subprograma));

        if ($programa->mencion) {
            $nombre .= ' CON MENCIÓN EN '.mb_strtoupper(trim($programa->mencion));
        }

        return $doctorado
            ? ['nombre' => $nombre, 'de' => 'del', 'en' => 'en el', 'a' => 'al']
            : ['nombre' => $nombre, 'de' => 'de la', 'en' => 'en la', 'a' => 'a la'];
    }

    /** "ADMISION 2026 - 2" → "Admisión 2026 - II" */
    private static function admision(string $admision): string
    {
        return preg_replace('/^Admision\b/u', 'Admisión', formatearAdmisionVisual(Str::title(mb_strtolower(trim($admision)))));
    }
}
