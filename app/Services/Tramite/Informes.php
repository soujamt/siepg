<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\SerieCorrelativo;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Correlativo;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Firma;
use App\Models\Tramite\Informe;
use App\Models\Usuario;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Informes que el sistema genera en la ruta del expediente (ClaseInforme): Contabilidad al revisar los pagos y
 * Coordinación Académica para Dirección. El texto sale de los datos del expediente; quien lo genera puede cambiar
 * el número, la fecha y algunos párrafos (EDITABLES).
 *
 * Lo firma el responsable del área (Area::responsable), aunque lo genere otra persona; si el área no tiene
 * responsable, quien lo genera. Si el firmante tiene su firma cargada (Firma), sale firmado; si no, con el espacio
 * para firmar a mano. El PDF se guarda en el disco privado al confirmarse el paso, y ya no cambia.
 *
 * Dos formatos:
 *   - Contabilidad (tramite.pdf.informe-contable): el de los informes del Área contable, Nº 270 y 239. El número
 *     lleva las iniciales de quien firma (271/JBDP) y el de deuda, el cuadro de pagos por ciclo (CuadroDeuda);
 *   - Coordinación (tramite.pdf.informe): el del Informe Nº 657 que entregó Coordinación.
 */
final class Informes
{
    public const CARPETA = 'informes';

    public const MAXIMO_NUMERO = 9999;

    /** Adonde se envía el comprobante de un pago que no figura, según el informe de deuda del Área contable. */
    public const CORREO_CONTABILIDAD = 'contabilidad_epg@unu.edu.pe';

    /** Lo que dice el informe de Contabilidad bajo el nombre de quien lo firma. */
    public const AREA_CONTABLE = 'Área contable – Escuela de Posgrado';

    /** Campos que se pueden cambiar en el formulario, por clase. El número y la fecha, siempre. */
    public const EDITABLES = [
        'no_adeudo' => ['para', 'asunto', 'analisis', 'conclusion'],
        'deuda' => [],
        'direccion' => ['recomendacion'],
    ];

    private const LARGOS = ['para' => 255, 'asunto' => 255, 'analisis' => 3000, 'conclusion' => 1500, 'recomendacion' => 1500];

    private const ID_GENERO_FEMENINO = 2;

    /**
     * Lo que propone el formulario: el siguiente número del año, la fecha de hoy y el texto armado con los datos
     * del expediente. En el de deuda, el análisis y la conclusión salen del cuadro de pagos que se llene.
     *
     * @return array<string, string|bool>
     */
    public function borrador(Expediente $expediente, ClaseInforme $clase): array
    {
        $anio = (int) now()->year;
        $propuesto = (string) $this->propuesto($clase, $anio);

        return ['correlativo' => $propuesto, 'propuesto' => $propuesto, 'fecha' => now()->toDateString(), 'confirmado' => false]
            + array_intersect_key($this->plantilla($expediente, $clase), array_flip(self::EDITABLES[$clase->value]));
    }

    /**
     * Siguiente número libre del año para los informes del área. Solo se reserva al generar el informe.
     */
    public function propuesto(ClaseInforme $clase, int $anio): int
    {
        return $this->siguienteDelArea(Area::query()->where('codigo', $clase->codigoArea())->firstOrFail(), $anio);
    }

    /** Siguiente número libre del año del área: salta los que ya se usaron. */
    public function siguienteDelArea(Area $area, ?int $anio = null): int
    {
        $anio ??= (int) now()->year;
        $numero = (int) DB::table('tramite_correlativo')
            ->where('serie', SerieCorrelativo::informeDe($area->codigo)->value)
            ->where('anio', $anio)
            ->value('ultimo') + 1;

        while ($this->numeroUsado($area, $anio, $numero)) {
            $numero++;
        }

        return $numero;
    }

    /**
     * Administración fija con qué número sigue el área este año, para continuar la numeración que llevaban en Word.
     *
     * @throws TramiteException si el número no es válido o ya se usó
     */
    public function fijarSiguiente(Area $area, int $numero, ?int $anio = null): void
    {
        $anio ??= (int) now()->year;
        $serie = SerieCorrelativo::informeDe($area->codigo);

        if ($numero < 1 || $numero > self::MAXIMO_NUMERO) {
            throw new TramiteException('El número debe ser un entero entre 1 y '.self::MAXIMO_NUMERO.'.');
        }

        if ($this->numeroUsado($area, $anio, $numero)) {
            throw new TramiteException("El número {$numero} ya se usó este año en {$area->nombre}. Elige uno libre.");
        }

        Correlativo::fijar($serie, $anio, $numero - 1);
    }

    /**
     * "/JBDP" o "-2026-COORD-EPG": lo que sigue al número en el formulario. En Contabilidad son las iniciales de
     * quien firmará: el responsable o, si no hay, quien genera el informe.
     */
    public function sufijo(ClaseInforme $clase, Usuario $elaborador, ?int $anio = null): string
    {
        $area = Area::query()->where('codigo', $clase->codigoArea())->firstOrFail();

        return SerieCorrelativo::informeDe($area->codigo)->sufijo($anio ?? (int) now()->year, $this->inicialesDelNumero($area, $this->firmante($area, $elaborador)));
    }

    /** "Nº 271/JBDP": cómo saldrá el siguiente informe del área, para Administración. */
    public function siguienteNumeroDelArea(Area $area): string
    {
        $anio = (int) now()->year;
        $firmante = $area->responsable && (int) $area->responsable->usuario_estado === 1 ? $area->responsable : null;
        $iniciales = $firmante ? $this->inicialesDelNumero($area, $firmante) : '';

        return SerieCorrelativo::informeDe($area->codigo)->formatear($anio, $this->siguienteDelArea($area, $anio), $iniciales);
    }

    /**
     * Genera el informe. Se llama dentro de la transacción del paso (FlujoExpediente), con el expediente bloqueado:
     * si el paso falla, el número se devuelve. El PDF se guarda después, con guardarPdf().
     *
     * @param  array<string, mixed>  $datos  lo del formulario: correlativo, propuesto, fecha, confirmado y los EDITABLES
     * @param  CuadroDeuda|null  $cuadro  los pagos por ciclo, en el de deuda
     *
     * @throws TramiteException si un dato no es válido o el número ya se usó
     */
    public function crear(
        Expediente $expediente,
        ClaseInforme $clase,
        Usuario $elaborador,
        array $datos = [],
        ?Evaluacion $revision = null,
        ?CuadroDeuda $cuadro = null,
    ): Informe {
        $area = Area::query()->where('codigo', $clase->codigoArea())->firstOrFail();
        $fecha = $this->fecha($datos['fecha'] ?? null, $expediente);
        $anio = $fecha->year;

        if ($clase === ClaseInforme::Direccion && ! filter_var($datos['confirmado'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new TramiteException('Confirma que el estudiante no tiene documentos administrativos pendientes de regularizar.');
        }

        if ($clase === ClaseInforme::Deuda && $cuadro === null) {
            throw new TramiteException('Llena el cuadro de pagos por ciclo del informe de deuda.');
        }

        $texto = $this->plantilla($expediente, $clase, $cuadro);
        foreach (self::EDITABLES[$clase->value] as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue; // sin formulario, queda lo que propone el sistema
            }
            $valor = trim((string) $datos[$campo]);
            if ($valor === '') {
                throw new TramiteException('Completa el campo «'.$this->nombreDelCampo($campo).'» del informe.');
            }
            if (mb_strlen($valor) > self::LARGOS[$campo]) {
                throw new TramiteException('El campo «'.$this->nombreDelCampo($campo).'» del informe es muy largo: como mucho '.self::LARGOS[$campo].' caracteres.');
            }
            $texto[$campo] = $valor;
        }

        $firmante = $this->firmante($area, $elaborador);
        $iniciales = $this->inicialesDelNumero($area, $firmante);
        $correlativo = $this->correlativo($clase, $area, $anio, $datos, $iniciales);
        $serie = SerieCorrelativo::informeDe($clase->codigoArea());

        return Informe::create($texto + [
            'id_tramite_expediente' => $expediente->id_tramite_expediente,
            'id_tramite_area' => $area->id_tramite_area,
            'id_tramite_evaluacion' => $revision?->id_tramite_evaluacion,
            'clase' => $clase->value,
            'anio' => $anio,
            'correlativo' => $correlativo,
            'numero' => $serie->formatear($anio, $correlativo, $iniciales),
            'fecha' => $fecha->toDateString(),
            'monto_deuda' => $cuadro?->total(),
            'cuadro' => $cuadro?->filas(),
            'firmado_por' => $firmante->id_usuario,
            'firmante_nombre' => mb_substr($this->nombreConGrado($firmante), 0, 255),
            'firmante_documento' => $this->documento($firmante),
            'firmante_cargo' => mb_substr($this->cargo($area, $firmante), 0, 255),
            'con_firma' => $this->firmaDe($firmante) !== null,
            'elaborado_por' => $elaborador->id_usuario,
        ]);
    }

    /** Arma y guarda el PDF del informe. Devuelve su ruta en el disco privado: informes/2026/271-jbdp.pdf. */
    public function guardarPdf(Informe $informe): string
    {
        $ruta = self::CARPETA.'/'.$informe->anio.'/'.$informe->slug().'.pdf';

        $pdf = Pdf::loadView($this->plantillaPdf($informe->clase), $this->datos($informe))->setPaper('a4');
        $this->disco()->put($ruta, $pdf->output());
        $informe->forceFill(['ruta_pdf' => $ruta])->save();

        return $ruta;
    }

    /** El PDF guardado; si aún no está (falló al guardarlo), lo arma y lo guarda ahora. */
    public function contenido(Informe $informe): string
    {
        $ruta = $informe->ruta_pdf;

        if ($ruta === null || ! $this->disco()->exists($ruta)) {
            $ruta = $this->guardarPdf($informe);
        }

        return $this->disco()->get($ruta);
    }

    /** El HTML del PDF, para revisar el texto sin generar el archivo. */
    public function vista(Informe $informe): View
    {
        return view($this->plantillaPdf($informe->clase), $this->datos($informe));
    }

    /**
     * Cómo quedaría el informe con lo que lleva escrito el formulario, sin guardarlo ni reservar el número. Es el
     * HTML del PDF con las imágenes como URL, para mostrarlo en un iframe.
     *
     * @param  array<string, mixed>  $datos
     */
    public function vistaPrevia(
        Expediente $expediente,
        ClaseInforme $clase,
        Usuario $elaborador,
        array $datos,
        ?CuadroDeuda $cuadro = null,
    ): string {
        $area = Area::query()->where('codigo', $clase->codigoArea())->firstOrFail();
        $fecha = rescue(fn () => $this->fecha($datos['fecha'] ?? null, $expediente), CarbonImmutable::today(), false);
        $correlativo = filter_var($datos['correlativo'] ?? null, FILTER_VALIDATE_INT) ?: $this->propuesto($clase, $fecha->year);
        $texto = $this->plantilla($expediente, $clase, $cuadro);

        foreach (self::EDITABLES[$clase->value] as $campo) {
            $valor = trim((string) ($datos[$campo] ?? ''));
            $texto[$campo] = $valor !== '' ? mb_substr($valor, 0, self::LARGOS[$campo]) : $texto[$campo];
        }

        $firmante = $this->firmante($area, $elaborador);
        $informe = (new Informe())->forceFill($texto + [
            'clase' => $clase->value,
            'anio' => $fecha->year,
            'numero' => SerieCorrelativo::informeDe($clase->codigoArea())->formatear($fecha->year, (int) $correlativo, $this->inicialesDelNumero($area, $firmante)),
            'fecha' => $fecha,
            'monto_deuda' => $cuadro?->total(),
            'cuadro' => $cuadro?->filas(),
            'firmado_por' => $firmante->id_usuario,
            'firmante_nombre' => $this->nombreConGrado($firmante),
            'firmante_documento' => $this->documento($firmante),
            'firmante_cargo' => $this->cargo($area, $firmante),
            'con_firma' => $this->firmaDe($firmante) !== null,
            'elaborado_por' => $elaborador->id_usuario,
        ]);
        $informe->setRelation('expediente', $expediente);
        $informe->setRelation('area', $area);

        $html = view($this->plantillaPdf($clase), ['muestra' => true] + $this->datos($informe))->render();

        return str_replace(public_path().DIRECTORY_SEPARATOR, url('/').'/', $html);
    }

    /* ------------------------------------------------------------------ Texto */

    /**
     * Texto del informe con los datos del expediente.
     *
     * @return array{para: string, asunto: string, referencia: ?string, antecedentes: string, analisis: string, conclusion: string, recomendacion: string}
     */
    private function plantilla(Expediente $expediente, ClaseInforme $clase, ?CuadroDeuda $cuadro = null): array
    {
        $expediente->loadMissing(['tipo', 'persona', 'admitido.programa_proceso.admision', 'admitido.programa_proceso.programa_plan.programa', 'evaluaciones.area', 'informes']);
        $persona = $expediente->persona;
        $femenino = (int) $persona?->id_genero === self::ID_GENERO_FEMENINO;
        $el = $femenino ? 'la' : 'el';
        $El = ucfirst($el);
        $nombre = Texto::titulo($persona?->nombre_completo);
        $apellidosNombres = mb_strtoupper(trim("{$persona?->apellido_paterno} {$persona?->apellido_materno}").", {$persona?->nombre}");
        $tipo = mb_strtolower(mb_substr($expediente->tipo->nombre, 0, 1)).mb_substr($expediente->tipo->nombre, 1);
        $director = Ajuste::valor(Ajuste::DIRECTOR_NOMBRE);

        if ($clase === ClaseInforme::Direccion) {
            $contabilidad = $expediente->informes->where('clase', ClaseInforme::NoAdeudo)->last();

            return [
                'para' => ($director ? $director."\n" : '').Ajuste::cargoDelDirector(),
                'asunto' => mb_strtoupper($expediente->tipo->nombre).' – '.$apellidosNombres,
                'referencia' => ($contabilidad ? "Informe Nº {$contabilidad->numero} · " : '')."Expediente {$expediente->codigo}",
                'antecedentes' => "Con el expediente {$expediente->codigo}, {$el} estudiante {$nombre} solicita una {$tipo}. "
                    .($contabilidad
                        ? "Con el Informe Nº {$contabilidad->numero}, el Área de Contabilidad informa que no mantiene deuda con la Escuela de Posgrado."
                        : 'El Área de Contabilidad verificó que no mantiene deuda con la Escuela de Posgrado.'),
                'analisis' => "Revisados los registros de esta coordinación, {$el} estudiante no tiene documentos administrativos pendientes de regularizar.",
                'conclusion' => "{$El} estudiante cumple las condiciones para que se le emita la constancia solicitada.",
                'recomendacion' => "Emitir la {$tipo} a favor de {$nombre}.",
            ];
        }

        // Contabilidad, con el texto de los informes del Área contable (Nº 270 sin deuda, Nº 239 con deuda)
        $admitido = $expediente->admitido;
        $programa = $admitido?->programa_proceso?->programa_plan?->programa;
        $delPrograma = $programa ? ' del Programa Académico de '.Texto::titulo(ConstanciaPdf::programa($programa)['nombre']) : '';
        $constancia = Texto::titulo($expediente->tipo->nombre);
        $sra = $femenino ? 'la Sra.' : 'el Sr.';
        $codigo = trim((string) $admitido?->admitido_codigo);
        $ingreso = substr((string) ConstanciaPdf::periodo($admitido?->programa_proceso?->admision?->admision), 0, 4);
        $identificacion = array_filter([
            $codigo !== '' ? ($femenino ? 'identificada' : 'identificado')." con código N.° {$codigo}" : null,
            $ingreso !== '' ? "con año de ingreso {$ingreso}" : null,
        ]);
        $antecedentes = "Mediante el expediente {$expediente->codigo}, {$el} estudiante solicita una {$constancia}{$delPrograma}.";

        if ($clase === ClaseInforme::Deuda) {
            $cuadro ??= CuadroDeuda::guardado([]);
            $conSaldo = $cuadro->conSaldo();
            $detalleSaldo = count($conSaldo) === 1
                ? ' ('.$conSaldo[0]['ciclo'].')'
                : (count($conSaldo) > 1 ? ' ('.implode('; ', array_map(fn (array $f) => $f['ciclo'].': S/ '.number_format($f['saldo'], 2), $conSaldo)).')' : '');

            return [
                'para' => $this->paraDirector($director),
                'asunto' => 'VERIFICACIÓN DE PAGOS EFECTUADOS – '.$apellidosNombres,
                'referencia' => null,
                'antecedentes' => $antecedentes.' En atención a dicho trámite, corresponde verificar el cumplimiento de sus obligaciones económicas con la Escuela de Posgrado.',
                'analisis' => 'De la revisión de los registros administrativos y de la información histórica de pagos disponible en el Área de Contabilidad de la Escuela de Posgrado, '
                    .'se verificaron los pagos de'.($femenino ? ' la Sra.' : 'l Sr.')." {$apellidosNombres}"
                    .($identificacion ? ', '.implode(', ', $identificacion) : '')
                    .'. A continuación, se presentan los pagos realizados por ciclo:',
                'conclusion' => "De acuerdo con la información revisada, {$el} estudiante {$apellidosNombres} mantiene deuda pendiente de S/ "
                    .number_format($cuadro->total(), 2).$detalleSaldo.", por lo que no procede la emisión de la {$constancia} hasta la regularización o verificación de los pagos pendientes.",
                'recomendacion' => 'Se recomienda comunicar a'.($femenino ? ' la' : 'l').' estudiante el resultado de la verificación efectuada. '
                    .'Asimismo, en caso de que exista algún pago realizado que no se encuentre registrado en la base de datos utilizada para el presente informe, '
                    .'se solicita remitir el comprobante correspondiente al correo electrónico '.self::CORREO_CONTABILIDAD
                    .', a fin de proceder con la actualización de los registros y realizar una nueva evaluación para la emisión de la constancia solicitada.',
            ];
        }

        return [
            'para' => $this->paraDirector($director),
            'asunto' => 'CONSTANCIA DE NO ADEUDO',
            'referencia' => null,
            'antecedentes' => $antecedentes,
            'analisis' => 'De la revisión de los registros administrativos y del estado de cuenta de la Escuela de Posgrado, '
                ."se verificó que {$sra} {$apellidosNombres}".($identificacion ? ', '.implode(', ', $identificacion).',' : '')
                .' no registra deuda pendiente por concepto de pensiones de enseñanza.',
            'conclusion' => "{$El} estudiante se encuentra al día en sus obligaciones económicas con la Escuela de Posgrado.",
            'recomendacion' => "Se recomienda dar continuidad al trámite para la emisión de la {$constancia} solicitada.",
        ];
    }

    /** "Dr. DANIEL PRUEBA DIRECTOR\nDirector(e) de la Escuela de Posgrado": el nombre en mayúsculas, como en el Área contable. */
    private function paraDirector(?string $director): string
    {
        return ($director ? self::enMayusculas($director)."\n" : '').Ajuste::cargoDelDirector();
    }

    /** "Bach. Jean Bruce Duran Perez" → "Bach. JEAN BRUCE DURAN PEREZ": el grado queda como está. */
    public static function enMayusculas(string $nombre): string
    {
        $palabras = preg_split('/\s+/u', trim($nombre)) ?: [];
        $grado = [];

        while ($palabras && preg_match('/^\p{L}{1,6}\.$/u', $palabras[0]) && count($palabras) > 1) {
            $grado[] = array_shift($palabras);
        }

        return trim(implode(' ', $grado).' '.mb_strtoupper(implode(' ', $palabras)));
    }

    /** La vista del PDF según quién hace el informe. */
    private function plantillaPdf(ClaseInforme $clase): string
    {
        return $clase === ClaseInforme::Direccion ? 'tramite.pdf.informe' : 'tramite.pdf.informe-contable';
    }

    /** @return array<string, mixed> */
    private function datos(Informe $informe): array
    {
        $informe->loadMissing(['expediente.persona', 'expediente.admitido', 'area', 'elaboradoPor', 'firmadoPor']);
        $firma = $informe->con_firma && $informe->firmadoPor ? $this->firmaDe($informe->firmadoPor) : null;
        $elaborador = $informe->elaboradoPor ? Texto::titulo(Actor::personal($informe->elaboradoPor)->nombre) : '';
        $recomendaciones = $this->parrafos($informe->recomendacion);
        $comunes = [
            'informe' => $informe,
            'expediente' => $informe->expediente,
            'nombreDelAnio' => Ajuste::nombreDelAnio($informe->anio),
            'firma' => $firma,
            'muestra' => false,
        ];

        if ($informe->clase === ClaseInforme::Direccion) {
            return $comunes + [
                'de' => $this->nombreEnDocumentos($informe->area).' – Escuela de Posgrado',
                'secciones' => [
                    'I. ANTECEDENTES' => $this->parrafos($informe->antecedentes),
                    'II. ANÁLISIS' => $this->parrafos($informe->analisis),
                    'III. CONCLUSIÓN' => $this->parrafos($informe->conclusion),
                    (count($recomendaciones) > 1 ? 'IV. RECOMENDACIONES' : 'IV. RECOMENDACIÓN') => $recomendaciones,
                ],
                'fecha' => 'Pucallpa, '.$informe->fecha->locale('es')->isoFormat('D [de] MMMM [de] YYYY'),
                'iniciales' => $this->iniciales($informe->firmante_nombre).'/'.mb_strtolower($this->iniciales($elaborador ?: $informe->firmante_nombre)),
            ];
        }

        // Contabilidad: en negrita el estudiante, su código y los montos, como en los informes del Área contable
        $persona = $informe->expediente?->persona;
        $resaltar = array_values(array_filter([
            $persona ? mb_strtoupper(trim("{$persona->apellido_paterno} {$persona->apellido_materno}").", {$persona->nombre}") : null,
            trim((string) $informe->expediente?->admitido?->admitido_codigo) ?: null,
        ]));
        $html = fn (?string $texto) => array_map(fn (string $p) => $this->resaltar($p, $resaltar), $this->parrafos($texto));
        [$primera, $resto] = array_pad(explode("\n", (string) $informe->para, 2), 2, '');

        return $comunes + [
            'para' => ['nombre' => $resto !== '' ? $primera : null, 'cargo' => $resto !== '' ? $resto : $primera],
            'de' => ['nombre' => self::enMayusculas($informe->firmante_nombre), 'cargo' => self::AREA_CONTABLE],
            'secciones' => [
                'I. ANTECEDENTES' => $html($informe->antecedentes),
                'II. ANÁLISIS' => $html($informe->analisis),
                'III. CONCLUSIONES' => $html($informe->conclusion),
                'IV. RECOMENDACIONES' => $html($informe->recomendacion),
            ],
            'cuadro' => $informe->clase === ClaseInforme::Deuda ? CuadroDeuda::guardado($informe->cuadro)->filas() : [],
            'fecha' => 'Pucallpa, '.$informe->fecha->locale('es')->isoFormat('DD [de] MMMM [del] YYYY'),
            'firmante' => $informe->firmante_nombre,
            'iniciales' => $this->iniciales($elaborador ?: $informe->firmante_nombre),
        ];
    }

    /** El párrafo escapado, con las frases dadas y los montos (S/ 1,068.00) en negrita. */
    private function resaltar(string $parrafo, array $frases): string
    {
        $html = e($parrafo);

        foreach ($frases as $frase) {
            $html = str_replace(e($frase), '<strong>'.e($frase).'</strong>', $html);
        }

        // El monto y el código no se parten al final de una línea (.junto, white-space: nowrap)
        $html = preg_replace('/S\/ (\d[\d,]*(?:\.\d{2})?)/u', '<strong class="junto">S/ $1</strong>', $html);

        return preg_replace('/N\.° (\S+)/u', '<span class="junto">N.° $1</span>', $html);
    }

    /** @return list<string> */
    private function parrafos(?string $texto): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R+/u', (string) $texto) ?: []), fn (string $p) => $p !== ''));
    }

    /* ------------------------------------------------------------------ Reglas */

    /** @param  array<string, mixed>  $datos */
    private function correlativo(ClaseInforme $clase, Area $area, int $anio, array $datos, string $iniciales = ''): int
    {
        $serie = SerieCorrelativo::informeDe($clase->codigoArea());
        $pedido = trim((string) ($datos['correlativo'] ?? ''));

        // Si dejó el que propuso el sistema, toma el siguiente libre (otro pudo usarlo mientras llenaba el formulario)
        if ($pedido === '' || $pedido === trim((string) ($datos['propuesto'] ?? ''))) {
            do {
                $numero = Correlativo::siguiente($serie, $anio);
            } while ($this->numeroUsado($area, $anio, $numero));

            return $numero;
        }

        $numero = filter_var(ltrim($pedido, '0') ?: '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAXIMO_NUMERO]]);

        if ($numero === false) {
            throw new TramiteException('El número del informe debe ser un número entero entre 1 y '.self::MAXIMO_NUMERO.'.');
        }

        if ($this->numeroUsado($area, $anio, $numero)) {
            throw new TramiteException('El Informe Nº '.$serie->formatear($anio, $numero, $iniciales).' ya existe. Usa otro número o deja el que propone el sistema.');
        }

        // Si se adelanta, la numeración sigue desde ese número
        if ($numero >= $this->propuesto($clase, $anio)) {
            Correlativo::fijar($serie, $anio, $numero);
        }

        return $numero;
    }

    private function numeroUsado(Area $area, int $anio, int $numero): bool
    {
        return Informe::query()->where('id_tramite_area', $area->id_tramite_area)->where('anio', $anio)->where('correlativo', $numero)->exists();
    }

    private function fecha(mixed $valor, Expediente $expediente): CarbonImmutable
    {
        if ($valor === null || trim((string) $valor) === '') {
            return CarbonImmutable::today();
        }

        $fecha = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', trim((string) $valor)), null, false);

        if (! $fecha || $fecha->format('Y-m-d') !== trim((string) $valor)) {
            throw new TramiteException('Escribe la fecha del informe.');
        }

        if ($fecha->isAfter(CarbonImmutable::today()) || $fecha->isBefore(CarbonImmutable::parse($expediente->created_at)->startOfDay())) {
            throw new TramiteException('La fecha del informe no puede ser posterior a hoy ni anterior a la solicitud ('.$expediente->created_at->format('d/m/Y').').');
        }

        return $fecha;
    }

    private function nombreDelCampo(string $campo): string
    {
        return ['para' => 'Para', 'asunto' => 'Asunto', 'analisis' => 'Análisis', 'conclusion' => 'Conclusión', 'recomendacion' => 'Recomendación'][$campo];
    }

    /* ------------------------------------------------------------------ Firmante */

    /** El responsable del área, si está activo; si no, quien genera el informe. */
    private function firmante(Area $area, Usuario $elaborador): Usuario
    {
        $responsable = $area->responsable;

        return $responsable && (int) $responsable->usuario_estado === 1 ? $responsable : $elaborador;
    }

    /** "Dr. Carlos Prueba Contabilidad" */
    private function nombreConGrado(Usuario $usuario): string
    {
        $prefijo = trim((string) $usuario->trabajador_tipo_trabajador?->trabajador?->grado_academico?->grado_academico_prefijo);

        return trim($prefijo.' '.Texto::titulo(Actor::personal($usuario)->nombre));
    }

    private function documento(Usuario $usuario): ?string
    {
        $documento = trim((string) $usuario->trabajador_tipo_trabajador?->trabajador?->trabajador_numero_documento);

        return $documento !== '' ? mb_substr($documento, 0, 20) : null;
    }

    /** "Contador – Escuela de Posgrado": su cargo en el área o, si no tiene, el área. */
    private function cargo(Area $area, Usuario $usuario): string
    {
        if ($area->codigo === Area::CONTABILIDAD) {
            return self::AREA_CONTABLE; // el formato del Área contable no lleva el cargo de la persona
        }

        $cargo = $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->value('cargo');

        return ($cargo ?: $this->nombreEnDocumentos($area)).' – Escuela de Posgrado';
    }

    private function nombreEnDocumentos(?Area $area): string
    {
        return match ($area?->codigo) {
            Area::CONTABILIDAD => 'Área de Contabilidad',
            null => 'Escuela de Posgrado',
            default => $area->nombre,
        };
    }

    /** Las iniciales que van en el número: las de quien firma, solo en los de Contabilidad (271/JBDP). */
    private function inicialesDelNumero(Area $area, Usuario $firmante): string
    {
        return $area->codigo === Area::CONTABILIDAD ? $this->iniciales(Actor::personal($firmante)->nombre) : '';
    }

    /** "Carlos Prueba Contabilidad" → "CPC"; sin el grado ni las partículas. */
    private function iniciales(string $nombre): string
    {
        $palabras = array_filter(preg_split('/\s+/u', trim($nombre)) ?: [],
            fn (string $p) => preg_match('/^\p{L}/u', $p) && ! str_ends_with($p, '.') && ! in_array(mb_strtolower($p), ['de', 'del', 'la', 'las', 'los', 'y', 'e'], true));

        return mb_strtoupper(implode('', array_map(fn (string $p) => mb_substr($p, 0, 1), array_slice(array_values($palabras), 0, 4))));
    }

    /** La firma cargada, como data URI para el PDF; null si no tiene. */
    private function firmaDe(Usuario $usuario): ?string
    {
        $ruta = Firma::query()->where('id_usuario', $usuario->id_usuario)->value('ruta');

        if (! $ruta || ! $this->disco()->exists($ruta)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($this->disco()->get($ruta));
    }

    private function disco(): Filesystem
    {
        return Storage::disk(AlmacenDocumentos::DISCO);
    }
}
