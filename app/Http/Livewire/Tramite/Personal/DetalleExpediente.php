<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Http\Controllers\Tramite\PersonalController;
use App\Models\Matricula;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\CarpetaDeIngreso;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\CuadroDeuda;
use App\Services\Tramite\CuentaNueva;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Informes;
use App\Services\Tramite\MotivosDeAnulacion;
use App\Services\Tramite\PagosDeEnsenanza;
use App\Services\Tramite\Pedido;
use App\Services\Tramite\Pendientes;
use App\Services\Tramite\PlantillaConstancia;
use App\Services\Tramite\ResultadoPaso;
use App\Services\Tramite\Ruta;
use App\Services\Tramite\Situacion;
use App\Services\Tramite\Texto;
use Closure;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Expediente visto por el personal, con los pasos que el usuario puede dar según su área y la etapa:
 * Secretaría recibe u observa, emite, registra la firma y entrega; Coordinación aprueba u observa y hace
 * el informe; Contabilidad marca sin deuda o con deuda; Secretaría y Administración anulan.
 * Cada paso pasa por ExpedientePolicy y FlujoExpediente.
 *
 * En la primera solicitud de una cuenta nueva, Secretaría compara sus datos con el récord antes de recibirla: los corrige si están mal
 * o, si el récord es de otra persona, cierra la cuenta (CuentaNueva).
 *
 * Todo pasa en el pie de la ruta (parte()): lo que le toca, el formulario de los pasos que piden datos y, después, el resultado
 * (ResultadoPaso), que lleva al siguiente de su bandeja. Si otra persona se le adelantó, ahí mismo dice quién y cuándo.
 *
 * Los de Contabilidad y el informe de Coordinación generan un informe (Informes): el formulario trae lo que propone el sistema,
 * se puede cambiar el número, la fecha y algunos párrafos, y ver cómo quedará. El de deuda pide el cuadro de pagos por ciclo
 * (CuadroDeuda) junto a los pagos que SIEPG tiene (PagosDeEnsenanza). Al generar la constancia, Secretaría escribe lo que el texto
 * del tipo toma del récord académico (la fecha de matrícula, la de egreso o el ciclo).
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;

    /** Formulario => habilidad (ExpedientePolicy) con que se abre y se envía. */
    public const FORMULARIOS = [
        'observar-recepcion' => 'recibir',
        'observar' => 'observar',
        'sin-deuda' => 'revisarPagos',
        'con-deuda' => 'revisarPagos',
        'informe' => 'informar',
        'constancia' => 'emitir',
        'entregar' => 'entregar',
        'anular' => 'anular',
        'corregir-datos' => 'corregirDatos',
        'cerrar-cuenta' => 'cerrarCuenta',
    ];

    /** Formularios que generan un informe, y de qué clase. */
    public const INFORMES = ['sin-deuda' => ClaseInforme::NoAdeudo, 'con-deuda' => ClaseInforme::Deuda, 'informe' => ClaseInforme::Direccion];

    /** «José Prueba Ríos · DNI 40000001» tiene que caber en tramite_expediente.entregado_a. */
    public const LARGO_NOMBRE = 130;

    public Expediente $expediente;

    /** Página desde la que se abrió (PersonalController::SECCIONES) y su dirección, con los filtros que tenía. */
    public string $desde = 'expedientes';

    public string $volver = '';

    /** Formulario abierto: uno de FORMULARIOS, o null. */
    public ?string $formulario = null;

    /** Observación, o motivo por el que se anula o se cierra la cuenta, según el formulario. */
    public string $texto = '';

    /**
     * Al observar: los documentos adjuntos que tienen el problema (códigos de requisito), que son los que el estudiante reemplaza.
     *
     * @var list<string>
     */
    public array $requisitos = [];

    /**
     * Documentos de la carpeta de ingreso que Coordinación pide traer en físico al observar (CarpetaDeIngreso).
     *
     * @var list<string>
     */
    public array $documentosIngreso = [];

    /** Al entregar: quién la recibe, 'titular' u 'otra' persona, que deja su nombre y su documento. */
    public string $recibe = 'titular';

    public string $recibeNombre = '';

    public string $recibeDni = '';

    /** Al anular o cerrar la cuenta: el motivo que se eligió (MotivosDeAnulacion), que escribe el texto que leerá el estudiante. */
    public string $motivo = '';

    /**
     * Al corregir los datos de una cuenta nueva, los del récord: los de CuentaNueva::datos.
     *
     * @var array<string, string>
     */
    public array $cuenta = [];

    /** Los datos de la cuenta nueva que se están comparando (CuentaNueva::version): si cambian mientras tanto, no se confirma lo que no se vio. */
    public string $comparados = '';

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

    /** Lo que acaba de pasar. No es público: dura solo la respuesta de ese paso y después se ve el estado de siempre. */
    protected ?ResultadoPaso $resultado = null;

    /** Acaba de pasar a otra etapa: la ruta lo muestra llegando. */
    protected bool $avanza = false;

    public function mount(): void
    {
        $this->authorize('view', $this->expediente);
        $this->aMano = $this->aManoSugerido();
        $this->abrirElDelPaso();
    }

    /* ------------------------------------------------------------------ Pasos de un botón */

    public function recibir(FlujoExpediente $flujo): void
    {
        if (Gate::allows('corregirDatos', $this->expediente) && CuentaNueva::de($this->expediente)->version() !== $this->comparados) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'info', 'mensaje' => 'Sus datos se corrigieron mientras los comparabas. Revísalos y vuelve a recibirla.']);

            return;
        }

        $this->dar('recibir', fn () => $flujo->recibir($this->expediente, $this->usuario()));
    }

    public function aprobar(FlujoExpediente $flujo): void
    {
        $this->dar('revisar', fn () => $flujo->aprobar($this->expediente, $this->usuario()));
    }

    /** No se llama "emitir": en Livewire 2, $wire.emit* se reserva para los eventos. */
    public function generarConstancia(FlujoExpediente $flujo): void
    {
        if (! $this->puede('emitir')) {
            return;
        }

        $this->validarAMano();
        $this->dar('emitir', fn () => $flujo->emitir($this->expediente, $this->usuario(), $this->aMano));
    }

    public function firmar(FlujoExpediente $flujo): void
    {
        $this->dar('firmar', fn () => $flujo->firmar($this->expediente, $this->usuario()));
    }

    /* ------------------------------------------------------------------ Formularios */

    public function abrir(string $formulario): void
    {
        if (! isset(self::FORMULARIOS[$formulario]) || ! $this->puede(self::FORMULARIOS[$formulario])) {
            return;
        }

        // Si al hacer el informe ve que falta algo y lo observa, lo que ya escribió espera por si se arrepiente
        $informe = $formulario === 'observar' ? $this->informe : [];
        $this->soltar();
        $this->informe = $informe;
        $this->formulario = $formulario;
        $this->preparar();
        $this->enfocar();
    }

    public function cerrar(): void
    {
        $informe = $this->formulario === 'observar' ? $this->informe : [];
        $this->soltar();

        if ($informe !== [] && Gate::allows('informar', $this->expediente)) {
            $this->formulario = 'informe';
            $this->informe = $informe;
        }

        $this->enfocar();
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

    /** Cómo quedará el informe con lo escrito, en una ventana (tramite-ventana.js); no guarda nada ni reserva el número. */
    public function vistaPrevia(Informes $informes): void
    {
        $clase = self::INFORMES[$this->formulario] ?? null;

        if ($clase === null || ! $this->formularioDisponible()) {
            return;
        }

        $cuadro = null;

        if ($clase === ClaseInforme::Deuda) {
            // Puede estar a medias, pero un monto que no se entiende no saldría en la hoja: se dice en su fila, como al generar
            $this->validate(['cuadro.*.saldo' => $this->reglasDelSaldo()]);
            $cuadro = CuadroDeuda::borrador($this->cuadro);
        }

        $this->dispatchBrowserEvent('tramite-vista-previa', [
            'titulo' => match ($clase) {
                ClaseInforme::NoAdeudo => 'el informe de no adeudo',
                ClaseInforme::Deuda => 'el informe de verificación de pagos',
                ClaseInforme::Direccion => 'el informe para Dirección',
            },
            'html' => $informes->vistaPrevia($this->expediente, $clase, $this->usuario(), $this->informe, $cuadro),
        ]);
    }

    /** Cómo saldrá la constancia con lo escrito; no guarda nada ni reserva el número. */
    public function vistaPreviaConstancia(ConstanciaPdf $pdf): void
    {
        if (! Gate::allows('emitir', $this->expediente)) {
            return;
        }

        // Con un dato que falta no hay qué mostrar: se dice en el campo, como al generar
        $this->validarAMano();

        $this->dispatchBrowserEvent('tramite-vista-previa', ['titulo' => 'la constancia', 'html' => $pdf->vistaPrevia($this->expediente, $this->aMano)]);
    }

    /**
     * Revisa lo escrito antes de preguntar si de verdad se hace: la pregunta sale cuando no hay nada que corregir.
     *
     * @return string|null lo que dirá la pregunta; null si no se puede dar el paso
     */
    public function comprobar(Informes $informes): ?string
    {
        if ($this->formulario === null || ! $this->puede(self::FORMULARIOS[$this->formulario])) {
            return null;
        }

        $this->validarFormulario();

        if ($clase = self::INFORMES[$this->formulario] ?? null) {
            try {
                $numero = $informes->comprobar($this->expediente, $clase, $this->usuario(), $this->informe);
            } catch (TramiteException $e) {
                $this->addError('informe.'.($e->campo ?? 'correlativo'), $e->getMessage());

                return null;
            }

            return "Será el Informe Nº {$numero}. Después ya no se puede cambiar.";
        }

        return match ($this->formulario) {
            'constancia' => 'Se le asignará el siguiente número del año y quedará en firma.',
            'cerrar-cuenta' => 'No se puede deshacer. '.(ResultadoPaso::tieneCorreo($this->expediente) ? "A {$this->expediente->nombreCorto()} le llegará el motivo por correo." : ''),
            default => 'No se puede deshacer.',
        };
    }

    /** Envía el formulario abierto. */
    public function enviar(FlujoExpediente $flujo): void
    {
        $habilidad = self::FORMULARIOS[$this->formulario] ?? null;

        if ($habilidad === null || ! $this->puede($habilidad)) {
            return;
        }

        $this->validarFormulario();
        [$expediente, $usuario] = [$this->expediente, $this->usuario()];

        $this->dar($habilidad, match ($this->formulario) {
            'observar-recepcion' => fn () => $flujo->observarRecepcion($expediente, $usuario, $this->texto, $this->requisitos),
            'observar' => fn () => $flujo->observar($expediente, $usuario, $this->texto, $this->documentosIngreso, $this->requisitos),
            'sin-deuda' => fn () => $flujo->sinDeuda($expediente, $usuario, $this->informe),
            'con-deuda' => fn () => $flujo->conDeuda($expediente, $usuario, CuadroDeuda::desde($this->cuadro), $this->informe),
            'informe' => fn () => $flujo->informar($expediente, $usuario, $this->informe),
            'constancia' => fn () => $flujo->emitir($expediente, $usuario, $this->aMano),
            'entregar' => fn () => $flujo->entregar($expediente, $usuario, $this->quienRecibe()),
            'anular' => fn () => $flujo->anular($expediente, $usuario, $this->texto),
            'corregir-datos' => fn () => $flujo->corregirDatos($expediente, $usuario, $this->cuenta),
            'cerrar-cuenta' => fn () => $flujo->cerrarCuenta($expediente, $usuario, $this->texto),
        });
    }

    public function render()
    {
        $this->expediente->cargarDetalle();

        // Si el formulario abierto ya no aplica (otro usuario avanzó el expediente), se cierra
        if ($this->formulario !== null && ! $this->formularioDisponible()) {
            $this->soltar();
        }

        $clase = self::INFORMES[$this->formulario] ?? null;
        $parte = $this->parte();
        $movimientos = $this->expediente->movimientos->sortBy('id_tramite_movimiento');
        $cuenta = in_array($parte, ['comprobar', 'form-corregir-datos', 'form-cerrar-cuenta'], true) ? CuentaNueva::de($this->expediente) : null;
        $this->comparados = (string) $cuenta?->version();

        return view('tramite.livewire.personal.detalle-expediente', [
            'parte' => $parte,
            'resultado' => $this->resultado,
            'avanza' => $this->avanza,
            'situacion' => Situacion::paraPersonal($this->expediente, $this->usuario()),
            'corto' => $this->expediente->nombreCorto(),
            'ultimo' => $movimientos->last(),
            'pedido' => Pedido::de($this->expediente),
            'pagos' => in_array($parte, ['pagos', 'deuda', 'form-con-deuda'], true) ? PagosDeEnsenanza::de($this->expediente) : null,
            'puedeValidar' => $parte === 'deuda' && $this->entraAPagosDeSiepg(),
            'claseInforme' => $clase,
            'sufijoInforme' => $clase ? app(Informes::class)->sufijo($clase, $this->usuario(), $this->anioDelInforme()) : null,
            'editables' => $clase ? Informes::EDITABLES[$clase->value] : [],
            'faltaEnInforme' => $clase ? $this->faltaEnInforme() : [],
            'aManoCampos' => $this->camposAMano(),
            'ciclos' => $this->ciclos(),
            'frase' => $this->formulario === 'constancia' ? app(ConstanciaPdf::class)->frase($this->expediente, $this->aMano) : null,
            'motivos' => match ($this->formulario) {
                'anular' => MotivosDeAnulacion::de($this->expediente),
                'cerrar-cuenta' => MotivosDeAnulacion::deCuenta(),
                default => [],
            },
            'cuentaNueva' => $cuenta,
            'regreso' => $this->regreso(),
        ]);
    }

    /** Qué va en el pie de la ruta (tramite/livewire/personal/paso): el resultado, el formulario abierto, lo que le toca o quién lo tiene. */
    private function parte(): string
    {
        $puede = fn (string $habilidad) => Gate::allows($habilidad, $this->expediente);

        return match (true) {
            $this->resultado !== null => 'resultado',
            in_array($this->formulario, ['observar-recepcion', 'observar'], true) => 'form-observar',
            $this->formulario !== null => 'form-'.$this->formulario,
            $puede('recibir') => $puede('corregirDatos') ? 'comprobar' : 'recibir',
            $puede('revisar') => 'revisar',
            $puede('revisarPagos') => $this->expediente->estado === EstadoExpediente::ConDeuda ? 'deuda' : 'pagos',
            $puede('informar') => 'informar',
            $puede('emitir') => 'emitir',
            $puede('firmar') => 'firmar',
            $puede('entregar') => 'entregar',
            default => 'espera',
        };
    }

    /** ¿Entra a la pantalla de Pagos de SIEPG, donde se validan? La misma regla que VerificationUsuarioContable. */
    private function entraAPagosDeSiepg(): bool
    {
        $trabajador = $this->usuario()->trabajador_tipo_trabajador;

        return (int) $trabajador?->id_tipo_trabajador === 3 && (int) $trabajador->trabajador?->administrativo?->id_area_administrativo === 1;
    }

    /** Lo que un formulario trae puesto al abrirse. */
    private function preparar(): void
    {
        if ($this->formulario === 'con-deuda') {
            $this->cuadro = CuadroDeuda::enBlanco((int) ($this->expediente->estudios()->programa?->duracion_ciclos ?: 4));
        }

        if ($this->formulario === 'corregir-datos') {
            $this->cuenta = CuentaNueva::de($this->expediente)?->datos() ?? [];
        }

        if ($clase = self::INFORMES[$this->formulario] ?? null) {
            $this->informe = app(Informes::class)->borrador($this->expediente, $clase);
        }
    }

    /** Dos pasos son solo su formulario, así que se abre de una vez: el informe para Dirección y la constancia que lleva un dato escrito a mano. */
    private function abrirElDelPaso(): void
    {
        $this->formulario = match (true) {
            Gate::allows('informar', $this->expediente) => 'informe',
            $this->camposAMano() !== [] && Gate::allows('emitir', $this->expediente) => 'constancia',
            default => null,
        };
        $this->preparar();
    }

    /** Cierra el formulario y olvida lo escrito. */
    private function soltar(): void
    {
        $this->reset('formulario', 'texto', 'requisitos', 'documentosIngreso', 'recibe', 'recibeNombre', 'recibeDni', 'motivo', 'cuenta', 'cuadro', 'informe');
        $this->resetErrorBag();
    }

    /** @return array{lista: string, texto: string, url: string} a dónde vuelve después de atenderlo */
    private function regreso(): array
    {
        return [
            'lista' => PersonalController::SECCIONES[$this->desde][0] ?? 'Expedientes',
            'texto' => match ($this->desde) {
                'recepcion', 'evaluacion' => 'Volver a la bandeja',
                'inicio' => 'Volver al inicio',
                'constancias' => 'Volver a Constancias',
                default => 'Volver a Expedientes',
            },
            'url' => $this->volver !== '' ? $this->volver : route('tramite.personal.'.(isset(PersonalController::SECCIONES[$this->desde]) ? $this->desde : 'expedientes')),
        ];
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
        $duracion = (int) $this->expediente->estudios()->programa?->duracion_ciclos;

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

        if ($reglas === []) {
            return;   // la constancia no pide nada: Livewire no admite validar sin reglas
        }

        $this->validate($reglas, [
            'aMano.*.required' => 'Escríbela para generar la constancia: está en el récord académico de '.$this->expediente->nombreCorto().'.',
            'aMano.*.date_format' => 'Completa la fecha: día, mes y año.',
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
     * ¿Puede dar el paso ahora? Si no, lo más común es que otra persona avanzó el expediente mientras esta tenía la página abierta:
     * en vez de un error 403, le dice quién y cuándo, y muestra cómo está ahora.
     */
    private function puede(string $habilidad): bool
    {
        if (Gate::allows($habilidad, $this->expediente)) {
            return true;
        }

        $this->seAdelantaron($habilidad);

        return false;
    }

    private function seAdelantaron(string $habilidad): void
    {
        $this->expediente->refresh()->cargarDetalle();
        $this->soltar();
        $this->resultado = ResultadoPaso::ajeno($this->expediente, $this->usuario(), $habilidad);
        $this->enfocar();
        $this->avisarPendientes();
    }

    private function formularioDisponible(): bool
    {
        return Gate::allows(self::FORMULARIOS[$this->formulario], $this->expediente)
            && match ($this->formulario) {
                // La deuda ya informada no se vuelve a registrar hasta que el estudiante avise que pagó
                'con-deuda' => $this->expediente->estado === EstadoExpediente::RevisionPagos,
                'constancia' => $this->camposAMano() !== [],
                default => true,
            };
    }

    /** Las reglas de cada formulario. FlujoExpediente e Informes vuelven a revisar todo. */
    private function validarFormulario(): void
    {
        $corto = $this->expediente->nombreCorto();

        match ($this->formulario) {
            'observar-recepcion', 'observar' => $this->validarObservacion($corto),
            'sin-deuda' => $this->validarInforme(),
            'con-deuda' => $this->validarDeuda(),
            'informe' => $this->validarInforme(['informe.confirmado' => ['accepted']]),
            'constancia' => $this->validarAMano(),
            'entregar' => $this->validate(['recibe' => ['required', Rule::in(['titular', 'otra'])]] + ($this->recibe !== 'otra' ? [] : [
                'recibeNombre' => ['required', 'string', 'min:3', 'max:'.self::LARGO_NOMBRE],
                'recibeDni' => ['required', 'regex:/^\s*([0-9]{8}|[0-9A-Za-z]{9,12})\s*$/'],
            ]), [
                'recibeNombre.required' => 'Escribe el nombre de quien la recibe.',
                'recibeNombre.min' => 'Escribe su nombre completo.',
                'recibeDni.required' => 'Escribe su DNI.',
                'recibeDni.regex' => 'El DNI tiene 8 números; un carné de extranjería, de 9 a 12.',
            ]),
            'anular', 'cerrar-cuenta' => $this->validate(['texto' => ['required', 'string', 'min:10', 'max:'.FlujoExpediente::LARGO_MOTIVO]], [
                'texto.required' => "Elige un motivo o escríbelo: {$corto} lo leerá en su correo.",
                'texto.min' => "Explícalo un poco más, para que {$corto} sepa por qué ".($this->formulario === 'anular' ? 'se anuló.' : 'se cerró.'),
            ], ['texto' => 'motivo']),
            'corregir-datos' => $this->validarCuenta(),
        };
    }

    /** Los datos del récord, campo por campo; FlujoExpediente::corregirDatos los vuelve a revisar. */
    private function validarCuenta(): void
    {
        $cuenta = CuentaNueva::de($this->expediente);
        $this->cuenta = $cuenta->ordenar($this->cuenta);
        $this->resetErrorBag();

        if ($problemas = $cuenta->problemas($this->cuenta)) {
            throw ValidationException::withMessages(collect($problemas)->mapWithKeys(fn (string $problema, string $campo) => ["cuenta.{$campo}" => $problema])->all());
        }
    }

    private function validarObservacion(string $corto): void
    {
        // Con documentos de la carpeta de ingreso marcados, la lista ya dice qué falta y el texto es opcional
        $this->documentosIngreso = $this->formulario === 'observar'
            ? array_values(array_intersect(array_keys(CarpetaDeIngreso::DOCUMENTOS), $this->documentosIngreso))
            : [];

        $this->validate([
            'texto' => [$this->documentosIngreso === [] ? 'required' : 'nullable', 'string', 'min:10', 'max:1000'],
            'requisitos' => ['array'],
            'requisitos.*' => [Rule::in($this->expediente->requisitosPedidos()->pluck('codigo')->all())],
        ], [
            'texto.required' => "Escribe qué tiene que corregir {$corto}.",
            'texto.min' => "Explícalo un poco más, para que {$corto} sepa qué corregir.",
        ], ['texto' => 'observación', 'requisitos.*' => 'documento']);
    }

    private function validarDeuda(): void
    {
        $this->validarInforme([
            'cuadro' => ['required', 'array', 'max:'.CuadroDeuda::MAXIMO_FILAS],
            'cuadro.*.ciclo' => ['nullable', 'string', 'max:'.CuadroDeuda::LARGO_CICLO],
            'cuadro.*.detalle' => ['nullable', 'string', 'max:'.CuadroDeuda::LARGO_DETALLE],
            'cuadro.*.saldo' => $this->reglasDelSaldo(),
        ]);

        try {
            CuadroDeuda::desde($this->cuadro);
        } catch (TramiteException $e) {
            throw ValidationException::withMessages(['cuadro' => $e->getMessage()]);
        }
    }

    private function reglasDelSaldo(): array
    {
        return ['nullable', 'string', function (string $campo, mixed $valor, Closure $falla) {
            if (CuadroDeuda::monto($valor) === null) {
                $falla('Escribe solo el monto, con números. Por ejemplo, 700.00.');
            }
        }];
    }

    /** "Ana María Prueba Estudiante" o, si es otra persona, "José Prueba Ríos · DNI 40000001". */
    private function quienRecibe(): string
    {
        if ($this->recibe !== 'otra') {
            return $this->expediente->nombreEstudiante();
        }

        $documento = mb_strtoupper(trim($this->recibeDni));

        return Texto::titulo($this->recibeNombre).' · '.(strlen($documento) === 8 ? 'DNI' : 'C.E.')." {$documento}";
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

    /** Año de la fecha elegida para el informe: de él sale la numeración. */
    private function anioDelInforme(): int
    {
        $fecha = (string) ($this->informe['fecha'] ?? '');

        return preg_match('/^(\d{4})-\d{2}-\d{2}$/', $fecha, $m) ? (int) $m[1] : (int) now()->year;
    }

    /**
     * Da el paso y deja en el pie de la ruta su resultado o, si también le toca lo que sigue, eso mismo. Si FlujoExpediente lo
     * rechaza porque otra persona se adelantó justo entonces, lo dice como puede(); si es por un dato, junto a ese dato.
     *
     * @param  Closure(): Expediente  $paso
     */
    private function dar(string $habilidad, Closure $paso): void
    {
        if (! $this->puede($habilidad)) {
            return;
        }

        $etapa = Ruta::etapa($this->expediente);

        try {
            $this->expediente = $paso()->cargarDetalle();
        } catch (TramiteException $e) {
            $this->expediente->refresh();

            if (! Gate::allows($habilidad, $this->expediente)) {
                $this->seAdelantaron($habilidad);
            } elseif ($e->campo !== null && isset(self::INFORMES[$this->formulario])) {
                $this->addError("informe.{$e->campo}", $e->getMessage());
            } elseif ($e->campo !== null && $this->formulario === 'corregir-datos') {
                $this->addError("cuenta.{$e->campo}", $e->getMessage());
            } else {
                $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);
            }

            return;
        }

        $this->soltar();
        $this->avanza = Ruta::etapa($this->expediente) > $etapa;

        if (Situacion::leToca($this->expediente, $this->usuario())) {
            $this->aMano = $this->aManoSugerido();
            $this->abrirElDelPaso();
        } else {
            $this->resultado = ResultadoPaso::de($this->expediente, $this->usuario());
        }

        $this->enfocar();
        $this->avisarPendientes();
    }

    /** Lo del pie de la ruta cambió: la vista y el lector de pantalla van ahí (tramite-expediente.js). */
    private function enfocar(): void
    {
        $this->dispatchBrowserEvent('tramite-enfocar');
    }

    /**
     * El menú y la campana son del layout, que Livewire no vuelve a pintar: tras cada paso se les manda cuántos pendientes quedan
     * (tramite-menu.js los actualiza con el evento tramite-pendientes).
     */
    private function avisarPendientes(): void
    {
        $this->dispatchBrowserEvent('tramite-pendientes', app(Pendientes::class)->evento($this->usuario()));
    }
}
