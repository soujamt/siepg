<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\SerieCorrelativo;
use App\Models\Matricula;
use App\Models\Programa;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Informe;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * PDF de la constancia que Secretaría imprime para la firma del director. Se arma al momento con los datos
 * del expediente y no se guarda: la constancia válida es la firmada en papel.
 *
 * Las constancias son iguales al Word de la Oficina de Posgrado (tramite/pdf/constancia.blade.php), con sus
 * fuentes (FuentesConstancia) y su título en WordArt (TituloConstancia); solo cambian el título, el número y el
 * texto de cada tipo, que Administración edita en el tipo (PlantillaConstancia). El director firma y pone su
 * sello a mano en el espacio libre, como en el formato de la Oficina.
 */
class ConstanciaPdf
{
    private const ID_GENERO_FEMENINO = 2;

    private const PROGRAMA_DOCTORADO = 2;

    public function __construct(private readonly FuentesConstancia $fuentes)
    {
    }

    public function pdf(Constancia $constancia): DocumentoPdf
    {
        $pdf = Pdf::loadView('tramite.pdf.constancia', $this->datos($constancia))->setPaper('a4');
        // Solo las letras que usa: Carlito entera pesa 600 KB
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);
        $this->fuentes->preparar($pdf->getDomPDF());

        return $pdf;
    }

    /** El HTML del PDF, para revisar el texto sin generar el archivo. */
    public function vista(Constancia $constancia): View
    {
        return view('tramite.pdf.constancia', $this->datos($constancia));
    }

    /**
     * Cómo saldrá la constancia del expediente con lo que escribió Secretaría, antes de generarla: con el número
     * que le tocaría y la marca MUESTRA. No guarda nada ni reserva el número.
     *
     * @param  array<string, string>  $aMano  lo de PlantillaConstancia::A_MANO, como lo guarda FlujoExpediente::emitir
     */
    public function vistaPrevia(Expediente $expediente, array $aMano): string
    {
        $anio = (int) now()->year;
        $correlativo = Constancia::siguienteCorrelativo($anio);
        $constancia = (new Constancia())->forceFill([
            'anio' => $anio,
            'correlativo' => $correlativo,
            'numero' => SerieCorrelativo::Constancia->formatear($anio, $correlativo, $expediente->tipo->siglaDelNumero()),
            'datos' => array_intersect_key($aMano, PlantillaConstancia::A_MANO),
        ]);
        $constancia->setRelation('expediente', $expediente);

        return $this->enElNavegador(view('tramite.pdf.constancia', $this->datos($constancia, true))->render());
    }

    /**
     * El párrafo de la constancia del expediente con lo que Secretaría escribe a mano señalado con <mark>, para enseñarlo al lado
     * del campo («Así lo dirá la constancia»). Lo que falta dice «falta la fecha» o «falta el ciclo».
     *
     * @param  array<string, string>  $aMano  lo de PlantillaConstancia::A_MANO
     */
    public function frase(Expediente $expediente, array $aMano): string
    {
        $texto = $expediente->tipo->textoConstancia();
        // Letras de uso privado: pasan sin cambiar por e() y por la plantilla, y después se cambian por la marca. Sin guion bajo, que
        // en la plantilla abre una negrita
        $marcas = array_map(fn (string $clave) => "\u{E000}".str_replace('_', '-', $clave)."\u{E001}", array_combine($claves = PlantillaConstancia::aMano($texto), $claves));
        $html = PlantillaConstancia::html($texto, $marcas + $this->datosDelTexto($expediente, $aMano));

        foreach ($marcas as $clave => $marca) {
            $dice = $clave === 'ciclo' ? ($aMano['ciclo'] ?? null) : self::fechaDelRecord($aMano[$clave] ?? null);
            $html = str_replace($marca, '<mark data-frase-dato="'.$clave.'"'.(filled($dice) ? '' : ' class="falta"').'>'
                .e(filled($dice) ? $dice : ($clave === 'ciclo' ? 'falta el ciclo' : 'falta la fecha')).'</mark>', $html);
        }

        return $html;
    }

    /**
     * Lo que dice la constancia con un texto y una estudiante ficticia, para la vista previa del editor de tipos (x-tramite.hoja):
     * lleva el número que sigue y la fecha de hoy.
     *
     * @return array{titulo: list<array>, numero: string, suscribe: string, parrafo: string, interesado: string, fecha: string}
     */
    public function ejemplo(string $nombreTipo, string $plantilla, string $sigla = ''): array
    {
        $anio = (int) now()->year;
        $numero = SerieCorrelativo::Constancia->formatear($anio, Constancia::siguienteCorrelativo($anio), $sigla);

        return [
            'titulo' => TituloConstancia::lineas([mb_strtoupper($nombreTipo), "N°{$numero}"], $this->fuentes->impact()),
            'numero' => $numero,
            'suscribe' => self::suscribe(),
            // «N.°» no se separa de su número. En el PDF no va: dompdf justifica mal la línea con más etiquetas
            'parrafo' => preg_replace('/N\.° [^\s<,]+/u', '<span class="text-nowrap">$0</span>', PlantillaConstancia::html($plantilla, PlantillaConstancia::ejemplo())),
            'interesado' => 'de la interesada',
            'fecha' => self::fecha(now()),
        ];
    }

    /** "constancia-cna816.pdf" */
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
    private function datos(Constancia $constancia, bool $muestra = false): array
    {
        $expediente = $constancia->loadMissing('expediente.tipo')->expediente;
        $texto = $this->datosDelTexto($expediente, (array) $constancia->datos);
        $titulo = mb_strtoupper($expediente->tipo->nombre);

        return [
            'titulo' => $titulo,
            'numero' => $constancia->numero,
            'tituloImagen' => $this->tituloImagen($titulo, (string) $constancia->numero),
            'suscribe' => self::suscribe(),
            'parrafo' => PlantillaConstancia::html($expediente->tipo->textoConstancia(), $texto),
            'interesado' => $texto['femenino'] ? 'de la interesada' : 'del interesado',
            'fecha' => self::fecha($expediente->emitido_at ?? $constancia->created_at ?? now()),
            'muestra' => $muestra,
        ];
    }

    /**
     * Los datos que van entre corchetes en el texto del tipo (PlantillaConstancia::html), tomados de SIEPG y de lo que se escribió a mano.
     *
     * @param  array<string, string>  $aMano
     * @return array<string, mixed>
     */
    private function datosDelTexto(Expediente $expediente, array $aMano): array
    {
        $expediente->loadMissing([
            'tipo',
            'persona',
            'informes',
            'admitido.programa_proceso.admision',
            ...Estudios::USA,
        ]);
        $persona = $expediente->persona;
        $estudios = $expediente->estudios();
        $programa = self::programa($estudios->programa);

        // Último semestre en que se matriculó, para la constancia de matrícula
        $semestre = $estudios->admitido ? Matricula::query()
            ->where('id_admitido', $estudios->admitido->id_admitido)
            ->where('matricula_estado', 1)
            ->orderByDesc('matricula_fecha_creacion')
            ->value('matricula_proceso') : null;

        return [
            'estudiante' => mb_strtoupper(trim("{$persona->apellido_paterno} {$persona->apellido_materno}").", {$persona->nombre}"),
            'codigo' => $estudios->codigo(),
            'programa' => ['nombre' => $programa['nombre'], 'articulo' => $programa['articulo']],
            'femenino' => (int) $persona->id_genero === self::ID_GENERO_FEMENINO,
            'semestre' => self::periodo($semestre),
            'admision' => $estudios->ingreso(),
            'informe' => self::referenciaInforme($expediente->informes->where('clase', ClaseInforme::NoAdeudo)->last()),
            'fecha_matricula' => self::fechaDelRecord($aMano['fecha_matricula'] ?? null),
            'fecha_egreso' => self::fechaDelRecord($aMano['fecha_egreso'] ?? null),
            'ciclo' => $aMano['ciclo'] ?? null,
        ];
    }

    /** El título en dos líneas, como el WordArt del Word: "CONSTANCIA DE EGRESADO" y "N°CE815". */
    private function tituloImagen(string $titulo, string $numero): string
    {
        return TituloConstancia::uri([$titulo, "N°{$numero}"], $this->fuentes->impact());
    }

    /**
     * "EL QUE SUSCRIBE, DIRECTOR (e) DE LA ESCUELA DE POSGRADO DE LA UNIVERSIDAD NACIONAL DE UCAYALI.", con el cargo
     * que registró Administración (Ajuste); si es directora, "LA QUE SUSCRIBE, DIRECTORA ...".
     */
    public static function suscribe(): string
    {
        $cargo = trim(Ajuste::cargoDelDirector(), " \t.");
        $quien = preg_match('/^directora\b/iu', $cargo) ? 'LA QUE' : 'EL QUE';
        $cargo = preg_replace('/\s*\(E\)/u', ' (e)', mb_strtoupper($cargo));

        if (! str_contains($cargo, 'UNIVERSIDAD')) {
            $cargo .= ' DE LA UNIVERSIDAD NACIONAL DE UCAYALI';
        }

        return "{$quien} SUSCRIBE, {$cargo}.";
    }

    /** El informe de Contabilidad como lo cita la Oficina de Posgrado: "001/JBDP" del 2026 → "001-2026-JBDP". */
    public static function referenciaInforme(?Informe $informe): ?string
    {
        if ($informe === null) {
            return null;
        }

        return preg_match('/^(\d+)\/(.+)$/u', $informe->numero, $partes) ? "{$partes[1]}-{$informe->anio}-{$partes[2]}" : $informe->numero;
    }

    /** "2026-08-04" → "04 de agosto del 2026", como las fechas del récord en las constancias de la Oficina. */
    public static function fechaDelRecord(?string $fecha): ?string
    {
        if (blank($fecha)) {
            return null;
        }

        $dia = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $fecha), null, false);

        // Sin fechas que se desbordan (2026-02-30 → marzo)
        return $dia && $dia->format('Y-m-d') === $fecha ? $dia->locale('es')->isoFormat('DD [de] MMMM [del] YYYY') : null;
    }

    /** Las imágenes como URL, para ver el HTML del PDF en un iframe. */
    private function enElNavegador(string $html): string
    {
        return str_replace(public_path().DIRECTORY_SEPARATOR, url('/').'/', $html);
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
        $nombre = Texto::conTildes($nombre);

        return $doctorado
            ? ['nombre' => $nombre, 'articulo' => 'el', 'de' => 'del', 'en' => 'en el', 'a' => 'al']
            : ['nombre' => $nombre, 'articulo' => 'la', 'de' => 'de la', 'en' => 'en la', 'a' => 'a la'];
    }
}
