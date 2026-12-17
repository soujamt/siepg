<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Matricula;
use App\Models\Pago;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\CarpetaDeIngreso;
use App\Services\Tramite\Colas;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\CuadroDeuda;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Informes;
use App\Services\Tramite\PlantillaConstancia;
use App\Services\Tramite\Texto;
use Closure;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Expediente visto por el personal, con los pasos que el usuario puede dar según su área y la etapa:
 * Secretaría recibe u observa, emite, registra la firma y entrega; Coordinación aprueba u observa y hace
 * el informe; Contabilidad marca sin deuda o con deuda; Secretaría y Administración anulan.
 * Cada paso pasa por ExpedientePolicy y FlujoExpediente.
 *
 * Los pasos que piden datos (observar, sin o con deuda, informe, entregar, anular) abren un formulario en la tarjeta
 * de acciones. Los de Contabilidad y el informe de Coordinación generan un informe (Informes): el formulario trae
 * lo que propone el sistema, se puede cambiar el número, la fecha y algunos párrafos, y ver cómo quedará.
 * El de deuda pide el cuadro de pagos por ciclo (CuadroDeuda) y muestra, de referencia, los pagos de enseñanza que
 * el estudiante tiene en SIEPG. Al generar la constancia, Secretaría escribe lo que el texto del tipo toma del récord
 * académico (la fecha de matrícula, la de egreso o el ciclo) y puede ver cómo quedará antes de reservar el número.
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;

    public const FORMULARIOS = ['observar-recepcion', 'observar', 'sin-deuda', 'con-deuda', 'informe', 'entregar', 'anular'];

    /** «Costo por Enseñanza» en concepto_pago: las pensiones. */
    private const CONCEPTO_ENSENANZA = 7;

    /** Formularios que generan un informe, y de qué clase. */
    public const INFORMES = ['sin-deuda' => ClaseInforme::NoAdeudo, 'con-deuda' => ClaseInforme::Deuda, 'informe' => ClaseInforme::Direccion];

    public Expediente $expediente;

    /** Formulario abierto: uno de FORMULARIOS, o null. */
    public ?string $formulario = null;

    /** Observación, a quién se entrega o motivo de anulación, según el formulario. */
    public string $texto = '';

    /**
     * Documentos de la carpeta de ingreso que Coordinación pide traer en físico al observar (CarpetaDeIngreso).
     *
     * @var list<string>
     */
    public array $documentosIngreso = [];

    /**
     * Cuadro de pagos por ciclo, en el formulario de deuda: filas con ciclo, detalle y saldo, tal como se escriben.
     *
     * @var list<array{ciclo: string, detalle: string, saldo: string}>
     */
    public array $cuadro = [];

    /**
     * Datos del informe en los formularios que lo generan (Informes::borrador): correlativo, propuesto, fecha,
     * confirmado y los párrafos que se pueden cambiar.
     *
     * @var array<string, string|bool>
     */
    public array $informe = [];

    /**
     * Lo que Secretaría toma del récord académico al generar la constancia, si el texto del tipo lo lleva
     * (PlantillaConstancia::A_MANO): las fechas como "2026-08-04" y el ciclo en romanos.
     *
     * @var array<string, string>
     */
    public array $aMano = [];

    public function mount(): void
    {
        $this->authorize('view', $this->expediente);
        $this->aMano = $this->aManoSugerido();
    }

    public function recibir(FlujoExpediente $flujo): void
    {
        if (! $this->puede('recibir')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->recibir($this->expediente, $this->usuario()),
            fn (Expediente $e) => 'Expediente recibido y enviado a '.$e->enManosDe().'.');
    }

    /** No se llama "emitir": en Livewire 2, $wire.emit* se reserva para los eventos. */
    public function generarConstancia(FlujoExpediente $flujo): void
    {
        if (! $this->puede('emitir')) {
            return;
        }

        $this->validarAMano();
        $this->ejecutar(fn () => $flujo->emitir($this->expediente, $this->usuario(), $this->aMano),
            fn (Expediente $e) => "Se generó la constancia N° {$e->constancia->numero}. Imprímela y llévala a firma del director.");
    }

    public function firmar(FlujoExpediente $flujo): void
    {
        if (! $this->puede('firmar')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->firmar($this->expediente, $this->usuario()),
            fn () => 'Firma registrada. Se avisó al estudiante por correo que puede recogerla.');
    }

    public function aprobar(FlujoExpediente $flujo): void
    {
        if (! $this->puede('revisar')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->aprobar($this->expediente, $this->usuario()),
            fn (Expediente $e) => 'Revisión académica aprobada. Pasó a '.$e->enManosDe().' para la revisión de pagos.');
    }

    public function abrir(string $formulario, Informes $informes): void
    {
        if (! in_array($formulario, self::FORMULARIOS, true)) {
            return;
        }

        $this->resetErrorBag();
        $this->formulario = $formulario;
        $this->documentosIngreso = [];
        $this->cuadro = $formulario === 'con-deuda'
            ? CuadroDeuda::enBlanco((int) ($this->expediente->admitido?->programa_proceso?->programa_plan?->programa?->duracion_ciclos ?: 4))
            : [];
        $this->texto = $formulario === 'entregar'
            ? Texto::titulo($this->expediente->persona?->nombre_completo)
            : '';
        $this->informe = isset(self::INFORMES[$formulario])
            ? $informes->borrador($this->expediente, self::INFORMES[$formulario])
            : [];
    }

    public function cerrar(): void
    {
        $this->reset('formulario', 'texto', 'documentosIngreso', 'cuadro', 'informe');
        $this->resetErrorBag();
    }

    /** Otra fila en el cuadro de deuda, para un ciclo o concepto más. */
    public function agregarFila(): void
    {
        if ($this->formulario === 'con-deuda' && count($this->cuadro) < CuadroDeuda::MAXIMO_FILAS) {
            $this->cuadro[] = ['ciclo' => '', 'detalle' => '', 'saldo' => ''];
        }
    }

    public function quitarFila(int $fila): void
    {
        if ($this->formulario === 'con-deuda' && count($this->cuadro) > 1 && isset($this->cuadro[$fila])) {
            unset($this->cuadro[$fila]);
            $this->cuadro = array_values($this->cuadro);
            $this->resetErrorBag();
        }
    }

    /** Cómo quedará el informe con lo escrito, en un modal; no guarda nada ni reserva el número. */
    public function vistaPrevia(Informes $informes): void
    {
        $clase = self::INFORMES[$this->formulario] ?? null;

        if ($clase === null || ! $this->formularioDisponible()) {
            return;
        }

        $cuadro = $clase === ClaseInforme::Deuda ? CuadroDeuda::borrador($this->cuadro) : null;

        $this->dispatchBrowserEvent('tramite-vista-previa', [
            'titulo' => $clase->etiqueta(),
            'html' => $informes->vistaPrevia($this->expediente, $clase, $this->usuario(), $this->informe, $cuadro),
        ]);
    }

    /** Cómo saldrá la constancia con lo escrito, en el modal; no guarda nada ni reserva el número. */
    public function vistaPreviaConstancia(ConstanciaPdf $pdf): void
    {
        if (! Gate::allows('emitir', $this->expediente)) {
            return;
        }

        $this->dispatchBrowserEvent('tramite-vista-previa', [
            'titulo' => $this->expediente->tipo->nombre,
            'html' => $pdf->vistaPrevia($this->expediente, $this->aMano),
        ]);
    }

    /** Envía el formulario abierto. */
    public function enviar(FlujoExpediente $flujo): void
    {
        $usuario = $this->usuario();

        switch ($this->formulario) {
            case 'observar-recepcion':
                if (! $this->puede('recibir')) {
                    return;
                }
                $this->validarTexto('observación', 10, 1000);
                $this->ejecutar(fn () => $flujo->observarRecepcion($this->expediente, $usuario, $this->texto),
                    fn () => 'Observación enviada. Se avisó al estudiante por correo para que corrija.', 'warning');
                break;

            case 'observar':
                if (! $this->puede('revisar')) {
                    return;
                }
                // Con documentos de la carpeta de ingreso marcados, el texto es opcional
                $this->documentosIngreso = array_values(array_intersect(array_keys(CarpetaDeIngreso::DOCUMENTOS), $this->documentosIngreso));
                if ($this->documentosIngreso === []) {
                    $this->validarTexto('observación', 10, 1000);
                } else {
                    $this->validate(['texto' => ['nullable', 'string', 'max:1000']], [], ['texto' => 'observación']);
                }
                $this->ejecutar(fn () => $flujo->observar($this->expediente, $usuario, $this->texto, $this->documentosIngreso),
                    fn () => 'Observación enviada. Se avisó al estudiante por correo para que corrija.', 'warning');
                break;

            case 'sin-deuda':
                if (! $this->puede('revisarPagos')) {
                    return;
                }
                $this->validarInforme();
                $this->ejecutar(fn () => $flujo->sinDeuda($this->expediente, $usuario, $this->informe),
                    fn (Expediente $e) => "Se generó el {$e->informes->last()->titulo()}. Pasó a {$e->enManosDe()} para el informe para Dirección.");
                break;

            case 'con-deuda':
                if (! $this->puede('revisarPagos')) {
                    return;
                }
                $this->validarInforme([
                    'cuadro' => ['required', 'array', 'max:'.CuadroDeuda::MAXIMO_FILAS],
                    'cuadro.*.ciclo' => ['nullable', 'string', 'max:'.CuadroDeuda::LARGO_CICLO],
                    'cuadro.*.detalle' => ['nullable', 'string', 'max:'.CuadroDeuda::LARGO_DETALLE],
                    'cuadro.*.saldo' => ['nullable', 'string', function (string $campo, mixed $valor, Closure $falla) {
                        if (CuadroDeuda::monto($valor) === null) {
                            $falla('Escribe un monto en soles, por ejemplo 1068.00.');
                        }
                    }],
                ]);
                try {
                    $cuadro = CuadroDeuda::desde($this->cuadro);
                } catch (TramiteException $e) {
                    $this->addError('cuadro', $e->getMessage());

                    return;
                }
                $this->ejecutar(fn () => $flujo->conDeuda($this->expediente, $usuario, $cuadro, $this->informe),
                    fn (Expediente $e) => "Deuda registrada y se generó el {$e->informes->last()->titulo()}. Se avisó al estudiante por correo; el expediente espera su pago.", 'warning');
                break;

            case 'informe':
                if (! $this->puede('informar')) {
                    return;
                }
                $this->validarInforme(['informe.confirmado' => ['accepted']]);
                $this->ejecutar(fn () => $flujo->informar($this->expediente, $usuario, $this->informe),
                    fn (Expediente $e) => "Se generó el {$e->informes->last()->titulo()}. Pasó a Secretaría para emitir la constancia.");
                break;

            case 'entregar':
                if (! $this->puede('entregar')) {
                    return;
                }
                $this->validarTexto('nombre de quien recibe', 3, 150);
                $this->ejecutar(fn () => $flujo->entregar($this->expediente, $usuario, $this->texto),
                    fn () => 'Constancia entregada. El expediente quedó finalizado.');
                break;

            case 'anular':
                if (! $this->puede('anular')) {
                    return;
                }
                $this->validarTexto('motivo', 10, 500);
                $this->ejecutar(fn () => $flujo->anular($this->expediente, $usuario, $this->texto),
                    fn () => 'Expediente anulado. Se avisó al estudiante por correo.', 'warning');
                break;
        }
    }

    public function render()
    {
        $this->expediente->cargarDetalle();

        // Si el formulario abierto ya no aplica (otro usuario avanzó el expediente), se cierra
        if ($this->formulario !== null && ! $this->formularioDisponible()) {
            $this->reset('formulario', 'texto', 'cuadro', 'informe');
        }

        $clase = self::INFORMES[$this->formulario] ?? null;

        return view('tramite.livewire.personal.detalle-expediente', [
            'claseInforme' => $clase,
            'sufijoInforme' => $clase ? app(Informes::class)->sufijo($clase, $this->usuario(), $this->anioDelInforme()) : null,
            'editables' => $clase ? Informes::EDITABLES[$clase->value] : [],
            'pagosEnsenanza' => $this->formulario === 'con-deuda' ? $this->pagosEnsenanza() : collect(),
            'faltaEnInforme' => $clase ? $this->faltaEnInforme() : [],
            'aManoCampos' => $this->camposAMano(),
            'ciclos' => $this->ciclos(),
        ]);
    }

    /** Lo que Secretaría escribe al generar la constancia: lo que el texto del tipo toma del récord académico. */
    private function camposAMano(): array
    {
        return $this->expediente->estado === EstadoExpediente::PorEmitir
            ? PlantillaConstancia::aMano($this->expediente->tipo->textoConstancia())
            : [];
    }

    /** Los ciclos del programa (en SIEPG, tres en las maestrías y seis en los doctorados). */
    private function ciclos(): array
    {
        $duracion = (int) $this->expediente->admitido?->programa_proceso?->programa_plan?->programa?->duracion_ciclos;

        return array_slice(PlantillaConstancia::CICLOS, 0, $duracion > 0 ? $duracion : count(PlantillaConstancia::CICLOS));
    }

    /**
     * Lo que se puede adelantar: la fecha de matrícula, si SIEPG tiene su última matrícula. Secretaría la revisa con
     * el récord. La de egreso y el ciclo no están en SIEPG.
     *
     * @return array<string, string>
     */
    private function aManoSugerido(): array
    {
        $campos = $this->camposAMano();
        $sugerido = array_fill_keys($campos, '');

        if (in_array('fecha_matricula', $campos, true) && $this->expediente->id_admitido) {
            $fecha = Matricula::query()
                ->where('id_admitido', $this->expediente->id_admitido)
                ->where('matricula_estado', 1)
                ->orderByDesc('matricula_fecha_creacion')
                ->value('matricula_fecha_creacion');
            $sugerido['fecha_matricula'] = $fecha ? substr((string) $fecha, 0, 10) : '';
        }

        return $sugerido;
    }

    /** Lo del récord, campo por campo; FlujoExpediente::emitir lo vuelve a revisar. */
    private function validarAMano(): void
    {
        $fecha = ['required', 'date_format:Y-m-d', 'after_or_equal:1990-01-01', 'before_or_equal:today'];
        $reglas = [];

        foreach ($this->camposAMano() as $clave) {
            $reglas["aMano.{$clave}"] = $clave === 'ciclo' ? ['required', Rule::in($this->ciclos())] : $fecha;
        }

        $this->validate($reglas, [
            'aMano.*.required' => 'Tómala del récord académico que adjuntó el estudiante.',
            'aMano.ciclo.required' => 'Elige el ciclo que cursa, según el récord académico.',
            'aMano.*.before_or_equal' => 'No puede ser posterior a hoy.',
            'aMano.*.after_or_equal' => 'Revisa el año: debe ser desde 1990.',
        ], collect(PlantillaConstancia::A_MANO)->mapWithKeys(fn ($dato, $clave) => ["aMano.{$clave}" => mb_strtolower($dato[1])])->all());
    }

    /**
     * Lo que Administración aún no registra en Personal por área y el informe usa: el director va en «Para» y el
     * nombre del año en el encabezado. El informe guarda el texto de ese día, así que conviene avisar antes.
     *
     * @return list<string>
     */
    private function faltaEnInforme(): array
    {
        $anio = $this->anioDelInforme();

        return array_keys(array_filter([
            'el nombre del director' => Ajuste::valor(Ajuste::DIRECTOR_NOMBRE) === null,
            "el nombre del año {$anio}" => Ajuste::nombreDelAnio($anio) === null,
        ]));
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function usuario(): Usuario
    {
        return auth()->user();
    }

    /**
     * ¿Puede dar el paso ahora? Si no, lo más común es que otro usuario avanzó el expediente mientras
     * este tenía la página abierta: en vez de un error 403, avisa y muestra el estado actual.
     */
    private function puede(string $paso, mixed ...$argumentos): bool
    {
        if (Gate::allows($paso, [$this->expediente, ...$argumentos])) {
            return true;
        }

        $this->expediente->refresh();
        $this->reset('formulario', 'texto', 'cuadro', 'informe');
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'warning',
            'mensaje' => 'Ya no puedes dar ese paso: el expediente cambió mientras lo veías. Revisa su estado actual.',
        ]);
        $this->avisarPendientes();

        return false;
    }

    private function formularioDisponible(): bool
    {
        return match ($this->formulario) {
            'observar-recepcion' => Gate::allows('recibir', $this->expediente),
            'observar' => Gate::allows('revisar', $this->expediente),
            'sin-deuda' => Gate::allows('revisarPagos', $this->expediente),
            'con-deuda' => Gate::allows('revisarPagos', $this->expediente) && $this->expediente->estado === EstadoExpediente::RevisionPagos,
            'informe' => Gate::allows('informar', $this->expediente),
            'entregar' => Gate::allows('entregar', $this->expediente),
            'anular' => Gate::allows('anular', $this->expediente),
            default => false,
        };
    }

    private function validarTexto(string $nombre, int $minimo, int $maximo): void
    {
        $this->validate(['texto' => ['required', 'string', "min:{$minimo}", "max:{$maximo}"]], [], ['texto' => $nombre]);
    }

    /**
     * El número y la fecha del informe y los párrafos que se pueden cambiar, más las reglas propias del formulario.
     * Informes vuelve a revisar todo al generarlo (por ejemplo, que el número no esté usado).
     *
     * @param  array<string, list<mixed>>  $otras
     */
    private function validarInforme(array $otras = []): void
    {
        $largos = ['para' => 255, 'asunto' => 255, 'analisis' => 3000, 'conclusion' => 1500, 'recomendacion' => 1500];
        $reglas = $otras + [
            'informe.correlativo' => ['required', 'integer', 'between:1,'.Informes::MAXIMO_NUMERO],
            'informe.fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$this->expediente->created_at->toDateString()],
        ];

        foreach (Informes::EDITABLES[self::INFORMES[$this->formulario]->value] as $campo) {
            $reglas["informe.{$campo}"] = ['required', 'string', 'max:'.$largos[$campo]];
        }

        $this->validate($reglas, [
            'informe.fecha.after_or_equal' => 'La fecha no puede ser anterior a la solicitud ('.$this->expediente->created_at->format('d/m/Y').').',
            'informe.fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'informe.confirmado.accepted' => 'Confirma que no tiene documentos administrativos pendientes.',
        ], [
            'cuadro.*.ciclo' => 'ciclo',
            'cuadro.*.detalle' => 'detalle',
            'cuadro.*.saldo' => 'saldo',
            'informe.correlativo' => 'número del informe',
            'informe.fecha' => 'fecha',
            'informe.para' => 'para',
            'informe.asunto' => 'asunto',
            'informe.analisis' => 'análisis',
            'informe.conclusion' => 'conclusión',
            'informe.recomendacion' => 'recomendación',
        ]);
    }

    /**
     * Pagos de «Costo por Enseñanza» del estudiante en SIEPG, de referencia para llenar el cuadro de deuda. SIEPG no
     * dice a qué ciclo corresponde cada uno.
     *
     * @return \Illuminate\Support\Collection<int, Pago>
     */
    private function pagosEnsenanza()
    {
        return Pago::query()
            ->where('id_persona', $this->expediente->id_persona)
            ->where('id_concepto_pago', self::CONCEPTO_ENSENANZA)
            ->orderBy('pago_fecha')
            ->get(['id_pago', 'pago_operacion', 'pago_monto', 'pago_fecha', 'pago_verificacion']);
    }

    /** Año de la fecha elegida para el informe: de él sale la numeración. */
    private function anioDelInforme(): int
    {
        $fecha = (string) ($this->informe['fecha'] ?? '');

        return preg_match('/^(\d{4})-\d{2}-\d{2}$/', $fecha, $m) ? (int) $m[1] : (int) now()->year;
    }

    /**
     * Da el paso y avisa el resultado. Si FlujoExpediente lo rechaza (por ejemplo, otro usuario ya lo avanzó),
     * muestra el motivo y vuelve a cargar el expediente.
     *
     * @param  Closure(): Expediente  $paso
     * @param  Closure(Expediente): string  $mensaje
     */
    private function ejecutar(Closure $paso, Closure $mensaje, string $tipo = 'success'): void
    {
        try {
            $this->expediente = $paso()->cargarDetalle();
        } catch (TramiteException $e) {
            $this->expediente->refresh();
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);
            $this->avisarPendientes();

            return;
        }

        $this->reset('formulario', 'texto', 'cuadro', 'informe');
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje($this->expediente)]);
        $this->avisarPendientes();
    }

    /**
     * El menú y la campana son del layout, que Livewire no vuelve a pintar: tras cada paso se les manda
     * cuántos pendientes quedan (tramite.js los actualiza con el evento tramite-pendientes).
     */
    private function avisarPendientes(): void
    {
        $bandejas = app(Colas::class)->porBandeja($this->usuario());

        $this->dispatchBrowserEvent('tramite-pendientes', ['bandejas' => $bandejas, 'total' => array_sum($bandejas)]);
    }
}
