{{--
    Expediente visto por el personal (App\Http\Livewire\Tramite\Personal\DetalleExpediente).
    La tarjeta "Qué hacer" muestra solo los pasos que el usuario puede dar ahora (ExpedientePolicy);
    los que piden un texto abren su formulario en la misma tarjeta.
    Los botones con confirmación tienen su propio x-data (regla 4 de tramite.js).
--}}
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Models\Tramite\Area;
    use Illuminate\Support\Arr;
    use Illuminate\Support\Facades\Gate;
    use Illuminate\Support\Js;
    $estado = $expediente->estado;
    $constancia = $expediente->constancia;
    $puede = fn (string $paso) => Gate::allows($paso, $expediente);
    $areasPorDerivar = $expediente->tipo->areas->where('evalua', true)->where('activo', true)->pluck('nombre');
    $alRecibir = $areasPorDerivar->isNotEmpty() ? 'Se enviará a ' . $areasPorDerivar->join(', ', ' y ') . '.' : 'Pasará directo a emisión.';
    $observa = $porEvaluar->firstWhere('id_tramite_area', $idArea);
    $formularios = [
        'observar-recepcion' => ['Observar antes de recibir', 'Observación para el estudiante', 'Ej.: el récord académico no tiene firma ni sello.', 'Enviar observación', 'danger', 'textarea'],
        'observar' => ['Observar como ' . ($observa?->nombre ?? 'tu área'), 'Observación para el estudiante',
            $observa?->codigo === Area::CONTABILIDAD ? 'Ej.: tienes una deuda pendiente por la matrícula 2025-II.' : 'Ej.: la solicitud no indica el semestre en que egresaste.',
            'Enviar observación', 'danger', 'textarea'],
        'entregar' => ['Entregar constancia', 'Entregada a', 'Nombre de quien recibe', 'Registrar entrega', 'success', 'input'],
        'anular' => ['Anular expediente', 'Motivo', 'Ej.: el estudiante pidió anular la solicitud.', 'Anular expediente', 'danger', 'textarea'],
    ];
    $hayPasos = $puede('recibir') || $puede('emitir') || $puede('firmar') || $puede('entregar') || $porEvaluar->isNotEmpty();
@endphp
<div>
    <div class="d-flex flex-wrap align-items-center gap-3 mb-6">
        <x-tramite.estado :estado="$estado" class="fs-7" />
        <span class="text-gray-600 fs-6">
            {{ $expediente->tipo->nombre }} · registrado el {{ $expediente->created_at->format('d/m/Y H:i') }}
            @unless ($estado->esFinal())
                · en manos de: <span class="fw-bold text-gray-800">{{ $expediente->enManosDe() }}</span>
            @endunless
        </span>
    </div>

    @if ($estado === EstadoExpediente::Anulado)
        <div class="notice d-flex gap-4 bg-light-danger rounded border-danger border border-dashed p-5 mb-5">
            <x-tramite.icon name="minus-circle" class="fs-2tx text-danger" />
            <div class="fs-6 text-gray-700">
                <div class="fw-bold text-gray-900">Expediente anulado el {{ $expediente->anulado_at?->format('d/m/Y H:i') }}</div>
                {{ $expediente->motivo_anulacion }}
            </div>
        </div>
    @endif

    <x-tramite.expediente.pasos :expediente="$expediente" />

    <div class="tramite-detalle">
        <div class="tramite-detalle-acciones">
            @unless ($estado->esFinal())
            <x-tramite.tarjeta titulo="Qué hacer" :subtitulo="$hayPasos ? 'Pasos que te tocan ahora' : null"
                :class="Arr::toCssClasses(['border border-primary border-dashed' => $hayPasos || $formulario])">
                @if ($formulario)
                    @php([$titulo, $etiqueta, $ejemplo, $boton, $color, $control] = $formularios[$formulario])
                    <div wire:key="formulario-{{ $formulario }}-{{ $idArea }}">
                        <h4 class="fs-6 fw-bold text-{{ $color === 'danger' ? 'danger' : 'gray-900' }} mb-5">{{ $titulo }}</h4>
                        @if ($formulario === 'anular')
                            <p class="text-gray-700 fs-7">El estudiante recibirá un correo con el motivo. El expediente ya no podrá continuar y su pago quedará libre para una nueva solicitud.</p>
                        @elseif ($formulario === 'entregar')
                            <p class="text-gray-700 fs-7">Constancia N° {{ $constancia?->numero }}. Si la recoge otra persona, escribe su nombre y documento.</p>
                        @else
                            <p class="text-gray-700 fs-7">El estudiante la verá en su trámite y por correo, y podrá subir el documento corregido.</p>
                        @endif
                        <x-tramite.campo :label="$etiqueta" campo="texto" :requerido="true" class="mb-5">
                            <x-tramite.input :tipo="$control" wire:model.defer="texto" rows="4" :placeholder="$ejemplo"
                                maxlength="{{ $formulario === 'entregar' ? 150 : 1000 }}" />
                        </x-tramite.campo>
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <x-tramite.boton color="light" wire:click="cerrar">Cancelar</x-tramite.boton>
                            @if ($formulario === 'anular')
                                <x-tramite.boton color="danger" icono="minus-circle" target="enviar" cargando="Anulando..." x-data="{}"
                                    x-on:click="$confirmar({ titulo: '¿Anular el expediente?', texto: 'No se puede deshacer.', confirmar: 'Sí, anular', icono: 'warning' }).then(ok => ok && $wire.enviar())">
                                    {{ $boton }}</x-tramite.boton>
                            @else
                                <x-tramite.boton :color="$color" :icono="$formulario === 'entregar' ? 'package' : 'send'" wire:click="enviar"
                                    cargando="Enviando...">{{ $boton }}</x-tramite.boton>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="d-flex flex-column gap-6" wire:key="pasos-{{ $estado->value }}">
                        @can('recibir', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">Revisa que la solicitud, los documentos y el pago estén completos.
                                    @if ($areasPorDerivar->isNotEmpty())
                                        Al recibirlo, el sistema lo envía a {{ $areasPorDerivar->join(', ', ' y ') }}.
                                    @endif
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-tramite.boton icono="check" target="recibir" cargando="Recibiendo..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Recibir el expediente?', texto: {{ Js::from($alRecibir) }}, confirmar: 'Sí, recibir', icono: 'question' }).then(ok => ok && $wire.recibir())">
                                        Recibir</x-tramite.boton>
                                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar-recepcion')">Observar</x-tramite.boton>
                                </div>
                            </div>
                        @endcan

                        @foreach ($porEvaluar as $area)
                            <div wire:key="evaluar-{{ $area->id_tramite_area }}">
                                <p class="text-gray-700 fs-6 mb-4">
                                    Evalúa como <span class="fw-bold text-gray-900">{{ $area->nombre }}</span>.
                                    @if ($area->codigo === Area::CONTABILIDAD)
                                        Revisa el pago y que el estudiante no tenga deudas.
                                    @else
                                        Revisa los documentos y la situación académica del estudiante.
                                    @endif
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-tramite.boton color="success" icono="check" target="darConformidad" cargando="Guardando..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Dar conformidad?', texto: {{ Js::from($area->nombre . ' queda conforme con este expediente.') }}, confirmar: 'Sí, conforme', icono: 'question' }).then(ok => ok && $wire.darConformidad({{ $area->id_tramite_area }}))">
                                        Conforme</x-tramite.boton>
                                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar', {{ $area->id_tramite_area }})">Observar</x-tramite.boton>
                                </div>
                            </div>
                        @endforeach

                        @can('emitir', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">Todas las áreas están conformes. Genera la constancia para llevarla a firma del director.</p>
                                <x-tramite.boton icono="file-detail" target="generarConstancia" cargando="Generando..." x-data="{}"
                                    x-on:click="$confirmar({ titulo: '¿Generar la constancia?', texto: 'Se le asignará el siguiente número de constancia del año.', confirmar: 'Sí, generar', icono: 'question' }).then(ok => ok && $wire.generarConstancia())">
                                    Generar constancia</x-tramite.boton>
                            </div>
                        @endcan

                        @can('firmar', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">La constancia N° {{ $constancia?->numero }} está en firma del director. Imprímela, llévala a firmar y registra la firma cuando vuelva firmada.</p>
                                <div class="d-flex flex-wrap gap-2">
                                    @if ($constancia)
                                        @can('imprimir', $constancia)
                                            <a href="{{ route('tramite.personal.constancia.pdf', $constancia) }}" target="_blank" rel="noopener"
                                                class="btn btn-light-info fw-semibold d-inline-flex align-items-center gap-2">
                                                <x-tramite.icon name="printer" />Imprimir constancia
                                            </a>
                                        @endcan
                                    @endif
                                    <x-tramite.boton color="info" icono="pencil" target="firmar" cargando="Registrando..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Registrar la firma?', texto: 'Se avisará al estudiante por correo que ya puede recogerla.', confirmar: 'Sí, registrar', icono: 'question' }).then(ok => ok && $wire.firmar())">
                                        Registrar firma</x-tramite.boton>
                                </div>
                            </div>
                        @endcan

                        @can('entregar', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">La constancia N° {{ $constancia?->numero }} está lista para recoger.</p>
                                <x-tramite.boton color="success" icono="package" wire:click="abrir('entregar')">Entregar constancia</x-tramite.boton>
                            </div>
                        @endcan

                        @unless ($hayPasos)
                            <p class="text-gray-700 fs-6 mb-0">
                                No tienes pasos pendientes en este expediente.
                                En manos de: <span class="fw-bold text-gray-900">{{ $expediente->enManosDe() }}</span>.
                            </p>
                        @endunless

                        @can('anular', $expediente)
                            <div class="border-top border-gray-200 border-top-dashed pt-5 d-flex flex-column align-items-start gap-3">
                                <span class="text-gray-600 fs-7">Si el trámite no debe continuar, puedes anularlo.</span>
                                <x-tramite.boton color="light-danger" tamano="sm" icono="minus-circle" wire:click="abrir('anular')">Anular expediente</x-tramite.boton>
                            </div>
                        @endcan
                    </div>
                @endif
            </x-tramite.tarjeta>
            @endunless

            @if ($constancia)
                <x-tramite.tarjeta titulo="Constancia" :subtitulo="'N° ' . $constancia->numero">
                    @can('imprimir', $constancia)
                        <x-slot name="herramientas">
                            <a href="{{ route('tramite.personal.constancia.pdf', $constancia) }}" target="_blank" rel="noopener"
                                class="btn btn-sm btn-light btn-active-light-primary fw-semibold d-inline-flex align-items-center gap-2"
                                title="Abre el PDF para imprimirlo">
                                <x-tramite.icon name="printer" />PDF
                            </a>
                        </x-slot>
                    @endcan
                    <dl class="tramite-datos">
                        <dt>Emitida</dt>
                        <dd>{{ $expediente->emitido_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                        <dt>Firmada</dt>
                        <dd>{{ $expediente->firmado_at?->format('d/m/Y H:i') ?? 'En firma del director' }}</dd>
                        @if ($expediente->entregado_at)
                            <dt>Entregada</dt>
                            <dd>{{ $expediente->entregado_at->format('d/m/Y H:i') }}
                                <div class="text-muted fs-7 fw-semibold">a {{ $expediente->entregado_a }}</div>
                            </dd>
                        @endif
                    </dl>
                </x-tramite.tarjeta>
            @endif
        </div>

        <div class="tramite-detalle-principal">
            <x-tramite.expediente.datos :expediente="$expediente" />
            <x-tramite.expediente.documentos :expediente="$expediente" ruta="tramite.personal.documento" />
            <x-tramite.expediente.evaluaciones :expediente="$expediente" />
        </div>

        <div class="tramite-detalle-historial">
            <x-tramite.expediente.historial :expediente="$expediente" />
        </div>
    </div>
</div>
