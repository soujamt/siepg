<?php

namespace App\Services\Tramite;

use App\Models\Matricula;
use App\Models\Programa;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Constancia;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * PDF de la constancia que Secretaría imprime para la firma del director. Se arma al momento con los datos
 * del expediente y no se guarda: la constancia válida es la firmada en papel.
 *
 * Las cuatro constancias tienen el formato de la de no adeudo que entregó la EPG (tramite/pdf/constancia.blade.php);
 * solo cambia el texto de cada tipo, que Administración edita en el tipo (PlantillaConstancia).
 * La firma es a mano: abajo va el nombre del director que registró Administración (Ajuste).
 */
class ConstanciaPdf
{
    private const ID_GENERO_FEMENINO = 2;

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

    /**
     * La constancia con un texto y una estudiante ficticia, para la vista previa del editor de tipos: el HTML del PDF
     * con las imágenes como URL, para mostrarlo en un iframe, y la marca MUESTRA.
     */
    public function ejemplo(string $nombreTipo, string $plantilla): string
    {
        $anio = now()->year;
        $html = view('tramite.pdf.constancia', [
            'titulo' => mb_strtoupper($nombreTipo),
            'parrafo' => PlantillaConstancia::html($plantilla, PlantillaConstancia::ejemplo()),
            'numero' => sprintf('C%d-0000', $anio),
            'interesado' => 'de la interesada',
            'fecha' => self::fecha(now()),
            // Si Administración aún no registra al director, se ve dónde irá su nombre
            'director' => ['nombre' => self::director()['nombre'] ?? 'Nombre del director'] + self::director(),
            'muestra' => true,
        ])->render();

        return str_replace(public_path().DIRECTORY_SEPARATOR, url('/').'/', $html);
    }

    /** "constancia-c2026-0003.pdf" */
    public static function nombreArchivo(Constancia $constancia): string
    {
        return 'constancia-'.strtolower($constancia->numero).'.pdf';
    }

    /** "Pucallpa, 3 de diciembre del 2026", como en la constancia de no adeudo de la EPG. */
    public static function fecha(\DateTimeInterface $fecha): string
    {
        return 'Pucallpa, '.Carbon::instance($fecha)->locale('es')->isoFormat('D [de] MMMM [del] YYYY');
    }

    /** "2026 - 2" o "ADMISION 2025 - I" → "2026-II" o "2025-I". */
    public static function periodo(?string $texto): ?string
    {
        if ($texto === null || ! preg_match('/(\d{4})\s*-\s*([IVX]+|\d+)\b/iu', $texto, $partes)) {
            return null;
        }

        $parte = ctype_digit($partes[2]) ? (convertirNumeroARomano($partes[2]) ?? $partes[2]) : mb_strtoupper($partes[2]);

        return "{$partes[1]}-{$parte}";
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
        $admitido = $expediente->admitido;
        $femenino = (int) $persona->id_genero === self::ID_GENERO_FEMENINO;
        $programa = self::programa($admitido?->programa_proceso?->programa_plan?->programa);

        // Último semestre en que se matriculó, para la constancia de matrícula
        $semestre = $admitido ? Matricula::query()
            ->where('id_admitido', $admitido->id_admitido)
            ->where('matricula_estado', 1)
            ->orderByDesc('matricula_fecha_creacion')
            ->value('matricula_proceso') : null;

        return [
            'titulo' => mb_strtoupper($expediente->tipo->nombre),
            'parrafo' => PlantillaConstancia::html($expediente->tipo->textoConstancia(), [
                'estudiante' => mb_strtoupper(trim("{$persona->apellido_paterno} {$persona->apellido_materno}").", {$persona->nombre}"),
                'codigo' => $admitido?->admitido_codigo,
                'programa' => ['nombre' => $programa['nombre'], 'articulo' => $programa['articulo']],
                'femenino' => $femenino,
                'semestre' => self::periodo($semestre),
                'admision' => self::periodo($admitido?->programa_proceso?->admision?->admision),
            ]),
            'numero' => $constancia->numero,
            'interesado' => $femenino ? 'de la interesada' : 'del interesado',
            'fecha' => self::fecha($expediente->emitido_at ?? $constancia->created_at),
            'director' => self::director(),
            'muestra' => false,
        ];
    }

    /** @return array{nombre: ?string, cargo: string} */
    private static function director(): array
    {
        return ['nombre' => Ajuste::valor(Ajuste::DIRECTOR_NOMBRE), 'cargo' => Ajuste::cargoDelDirector()];
    }

    /**
     * El programa con sus artículos, para escribir "estudiante de la MAESTRÍA EN ..." o "del DOCTORADO EN ...".
     * SIEPG guarda el subprograma y la mención en mayúsculas y sin tildes.
     *
     * @return array{nombre: string, articulo: string, de: string, en: string, a: string}
     */
    public static function programa(?Programa $programa): array
    {
        if ($programa === null) {
            return ['nombre' => 'SU PROGRAMA DE POSGRADO', 'articulo' => 'su', 'de' => 'de', 'en' => 'en', 'a' => 'a'];
        }

        $doctorado = (int) $programa->programa_tipo === self::PROGRAMA_DOCTORADO;
        $nombre = ($doctorado ? 'DOCTORADO EN ' : 'MAESTRÍA EN ').mb_strtoupper(trim($programa->subprograma));

        if ($programa->mencion) {
            $nombre .= ' CON MENCIÓN EN '.mb_strtoupper(trim($programa->mencion));
        }

        return $doctorado
            ? ['nombre' => $nombre, 'articulo' => 'el', 'de' => 'del', 'en' => 'en el', 'a' => 'al']
            : ['nombre' => $nombre, 'articulo' => 'la', 'de' => 'de la', 'en' => 'en la', 'a' => 'a la'];
    }
}
