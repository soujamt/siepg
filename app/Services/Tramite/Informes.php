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
 * Formato del Informe Nº 657 que entregó Coordinación; el de Contabilidad, sin los cuadros de pagos por ciclo.
 */
final class Informes
{
    public const CARPETA = 'informes';

    public const MAXIMO_NUMERO = 9999;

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
     * del expediente. En el de deuda, el análisis y la conclusión salen del saldo y el detalle que se escriban.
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

    /** Siguiente número del año para los informes del área. Solo se reserva al generar el informe. */
    public function propuesto(ClaseInforme $clase, int $anio): int
    {
        return (int) DB::table('tramite_correlativo')
            ->where('serie', SerieCorrelativo::informeDe($clase->codigoArea())->value)
            ->where('anio', $anio)
            ->value('ultimo') + 1;
    }

    /** "-2026-CONT-EPG": lo que sigue al número en el formulario. */
    public function sufijo(ClaseInforme $clase, ?int $anio = null): string
    {
        return SerieCorrelativo::informeDe($clase->codigoArea())->sufijo($anio ?? (int) now()->year);
    }

    /**
     * Genera el informe. Se llama dentro de la transacción del paso (FlujoExpediente), con el expediente bloqueado:
     * si el paso falla, el número se devuelve. El PDF se guarda después, con guardarPdf().
     *
     * @param  array<string, mixed>  $datos  lo del formulario: correlativo, propuesto, fecha, confirmado y los EDITABLES
     *
     * @throws TramiteException si un dato no es válido o el número ya se usó
     */
    public function crear(
        Expediente $expediente,
        ClaseInforme $clase,
        Usuario $elaborador,
        array $datos = [],
        ?Evaluacion $revision = null,
        ?float $monto = null,
        ?string $detalle = null,
    ): Informe {
        $area = Area::query()->where('codigo', $clase->codigoArea())->firstOrFail();
        $fecha = $this->fecha($datos['fecha'] ?? null, $expediente);
        $anio = $fecha->year;

        if ($clase === ClaseInforme::Direccion && ! filter_var($datos['confirmado'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new TramiteException('Confirma que el estudiante no tiene documentos administrativos pendientes de regularizar.');
        }

        $texto = $this->plantilla($expediente, $clase, $monto, $detalle);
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

        $correlativo = $this->correlativo($clase, $area, $anio, $datos);
        $serie = SerieCorrelativo::informeDe($clase->codigoArea());
        $firmante = $this->firmante($area, $elaborador);

        return Informe::create($texto + [
            'id_tramite_expediente' => $expediente->id_tramite_expediente,
            'id_tramite_area' => $area->id_tramite_area,
            'id_tramite_evaluacion' => $revision?->id_tramite_evaluacion,
            'clase' => $clase->value,
            'anio' => $anio,
            'correlativo' => $correlativo,
            'numero' => $serie->formatear($anio, $correlativo),
            'fecha' => $fecha->toDateString(),
            'monto_deuda' => $monto !== null ? round($monto, 2) : null,
            'firmado_por' => $firmante->id_usuario,
            'firmante_nombre' => mb_substr($this->nombreConGrado($firmante), 0, 255),
            'firmante_documento' => $this->documento($firmante),
            'firmante_cargo' => mb_substr($this->cargo($area, $firmante), 0, 255),
            'con_firma' => $this->firmaDe($firmante) !== null,
            'elaborado_por' => $elaborador->id_usuario,
        ]);
    }

    /** Arma y guarda el PDF del informe. Devuelve su ruta en el disco privado. */
    public function guardarPdf(Informe $informe): string
    {
        $ruta = self::CARPETA.'/'.$informe->anio.'/'.strtolower($informe->numero).'.pdf';
        $this->disco()->put($ruta, Pdf::loadView('tramite.pdf.informe', $this->datos($informe))->setPaper('a4')->output());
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
        return view('tramite.pdf.informe', $this->datos($informe));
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
        ?float $monto = null,
        ?string $detalle = null,
    ): string {
        $area = Area::query()->where('codigo', $clase->codigoArea())->firstOrFail();
        $fecha = rescue(fn () => $this->fecha($datos['fecha'] ?? null, $expediente), CarbonImmutable::today(), false);
        $correlativo = filter_var($datos['correlativo'] ?? null, FILTER_VALIDATE_INT) ?: $this->propuesto($clase, $fecha->year);
        $texto = $this->plantilla($expediente, $clase, $monto, $detalle);

        foreach (self::EDITABLES[$clase->value] as $campo) {
            $valor = trim((string) ($datos[$campo] ?? ''));
            $texto[$campo] = $valor !== '' ? mb_substr($valor, 0, self::LARGOS[$campo]) : $texto[$campo];
        }

        $firmante = $this->firmante($area, $elaborador);
        $informe = (new Informe())->forceFill($texto + [
            'clase' => $clase->value,
            'anio' => $fecha->year,
            'numero' => SerieCorrelativo::informeDe($clase->codigoArea())->formatear($fecha->year, (int) $correlativo),
            'fecha' => $fecha,
            'firmado_por' => $firmante->id_usuario,
            'firmante_nombre' => $this->nombreConGrado($firmante),
            'firmante_documento' => $this->documento($firmante),
            'firmante_cargo' => $this->cargo($area, $firmante),
            'con_firma' => $this->firmaDe($firmante) !== null,
            'elaborado_por' => $elaborador->id_usuario,
        ]);
        $informe->setRelation('expediente', $expediente);
        $informe->setRelation('area', $area);

        $html = view('tramite.pdf.informe', ['muestra' => true] + $this->datos($informe))->render();

        return str_replace(public_path().DIRECTORY_SEPARATOR, url('/').'/', $html);
    }

    /* ------------------------------------------------------------------ Texto */

    /**
     * Texto del informe con los datos del expediente.
     *
     * @return array{para: string, asunto: string, referencia: ?string, antecedentes: string, analisis: string, conclusion: string, recomendacion: string}
     */
    private function plantilla(Expediente $expediente, ClaseInforme $clase, ?float $monto = null, ?string $detalle = null): array
    {
        $expediente->loadMissing(['tipo', 'persona', 'admitido.programa_proceso.programa_plan.programa', 'evaluaciones.area', 'informes']);
        $persona = $expediente->persona;
        $femenino = (int) $persona?->id_genero === self::ID_GENERO_FEMENINO;
        $el = $femenino ? 'la' : 'el';
        $El = ucfirst($el);
        $nombre = Texto::titulo($persona?->nombre_completo);
        $paraAsunto = mb_strtoupper(trim("{$persona?->apellido_paterno} {$persona?->apellido_materno}").", {$persona?->nombre}");
        $tipo = mb_strtolower(mb_substr($expediente->tipo->nombre, 0, 1)).mb_substr($expediente->tipo->nombre, 1);
        $programa = ConstanciaPdf::programa($expediente->admitido?->programa_proceso?->programa_plan?->programa);
        $codigo = $expediente->admitido?->admitido_codigo;
        $director = Ajuste::valor(Ajuste::DIRECTOR_NOMBRE);
        $para = ($director ? $director."\n" : '').Ajuste::cargoDelDirector();
        $saldo = 'S/ '.number_format((float) $monto, 2);

        if ($clase === ClaseInforme::Direccion) {
            $contabilidad = $expediente->informes->where('clase', ClaseInforme::NoAdeudo)->last();

            return [
                'para' => $para,
                'asunto' => mb_strtoupper($expediente->tipo->nombre).' – '.$paraAsunto,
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

        $aprobada = $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->area?->codigo === Area::COORDINACION)?->evaluado_at;
        $antecedentes = "Mediante el expediente {$expediente->codigo}, {$el} estudiante {$nombre}"
            .($codigo ? ", con código {$codigo}," : '')
            ." {$programa['de']} ".Texto::titulo($programa['nombre']).", solicita una {$tipo}. "
            .($aprobada
                ? 'Coordinación Académica aprobó la revisión académica el '.$aprobada->format('d/m/Y').' y derivó el expediente a esta área para verificar sus obligaciones económicas.'
                : 'Se derivó el expediente a esta área para verificar sus obligaciones económicas.');
        $revisados = 'Se revisaron los pagos registrados en SIEPG por matrícula y pensiones de enseñanza del programa.';

        if ($clase === ClaseInforme::Deuda) {
            return [
                'para' => $para,
                'asunto' => 'VERIFICACIÓN DE PAGOS EFECTUADOS – '.$paraAsunto,
                'referencia' => "Expediente {$expediente->codigo}",
                'antecedentes' => $antecedentes,
                'analisis' => $revisados."\n".trim((string) $detalle)."\nSaldo pendiente: {$saldo}.",
                'conclusion' => "{$El} estudiante mantiene un saldo pendiente de {$saldo}. No procede la emisión de la constancia hasta que regularice el pago.",
                'recomendacion' => '1. Comunicar a'.($femenino ? ' la' : 'l').' estudiante el saldo pendiente para su regularización.'
                    ."\n".'2. Si realizó algún pago que no figura en el sistema, enviar el comprobante a Contabilidad para una nueva verificación.',
            ];
        }

        return [
            'para' => $para,
            'asunto' => mb_strtoupper($expediente->tipo->nombre).' – '.$paraAsunto,
            'referencia' => "Expediente {$expediente->codigo}",
            'antecedentes' => $antecedentes,
            'analisis' => $revisados." {$El} estudiante no registra montos pendientes de pago.",
            'conclusion' => "{$El} estudiante no mantiene deuda con la Escuela de Posgrado de la Universidad Nacional de Ucayali.",
            'recomendacion' => "Continuar con el trámite para la emisión de la {$tipo} solicitada.",
        ];
    }

    /** @return array<string, mixed> */
    private function datos(Informe $informe): array
    {
        $informe->loadMissing(['expediente', 'area', 'elaboradoPor', 'firmadoPor']);
        $firma = $informe->con_firma && $informe->firmadoPor ? $this->firmaDe($informe->firmadoPor) : null;
        $elaborador = $informe->elaboradoPor ? Texto::titulo(Actor::personal($informe->elaboradoPor)->nombre) : '';
        $recomendaciones = $this->parrafos($informe->recomendacion);

        return [
            'informe' => $informe,
            'expediente' => $informe->expediente,
            'nombreDelAnio' => Ajuste::nombreDelAnio($informe->anio),
            'de' => $this->nombreEnDocumentos($informe->area).' – Escuela de Posgrado',
            'secciones' => [
                'I. ANTECEDENTES' => $this->parrafos($informe->antecedentes),
                'II. ANÁLISIS' => $this->parrafos($informe->analisis),
                'III. CONCLUSIÓN' => $this->parrafos($informe->conclusion),
                (count($recomendaciones) > 1 ? 'IV. RECOMENDACIONES' : 'IV. RECOMENDACIÓN') => $recomendaciones,
            ],
            'fecha' => 'Pucallpa, '.$informe->fecha->locale('es')->isoFormat('D [de] MMMM [de] YYYY'),
            'firma' => $firma,
            'iniciales' => $this->iniciales($informe->firmante_nombre).'/'.mb_strtolower($this->iniciales($elaborador ?: $informe->firmante_nombre)),
            'muestra' => false,
        ];
    }

    /** @return list<string> */
    private function parrafos(?string $texto): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R+/u', (string) $texto) ?: []), fn (string $p) => $p !== ''));
    }

    /* ------------------------------------------------------------------ Reglas */

    /** @param  array<string, mixed>  $datos */
    private function correlativo(ClaseInforme $clase, Area $area, int $anio, array $datos): int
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
            throw new TramiteException('El Informe Nº '.$serie->formatear($anio, $numero).' ya existe. Usa otro número o deja el que propone el sistema.');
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

    /** "Carlos Prueba Contabilidad" → "CPC"; sin el grado ni las partículas. */
    private function iniciales(string $nombre): string
    {
        $palabras = array_filter(preg_split('/\s+/u', trim($nombre)) ?: [],
            fn (string $p) => $p !== '' && ! str_ends_with($p, '.') && ! in_array(mb_strtolower($p), ['de', 'del', 'la', 'las', 'los', 'y', 'e'], true));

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
