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
    $revisionPagos = $expediente->revisionDe(Area::CONTABILIDAD);
    $formularios = [
        'observar-recepcion' => ['Observar antes de recibir', 'Observación para el estudiante', 'Ej.: el récord académico no tiene firma ni sello.', 'Enviar observación', 'danger', 'textarea'],
        'observar' => ['Observar en la revisión académica', 'Observación para el estudiante', 'Ej.: la solicitud no indica el semestre en que egresaste.', 'Enviar observación', 'danger', 'textarea'],
        'con-deuda' => ['Registrar la deuda', 'De qué es la deuda', 'Ej.: pensiones de enseñanza del ciclo 2025-II.', 'Registrar deuda', 'danger', 'textarea'],
        'entregar' => ['Entregar constancia', 'Entregada a', 'Nombre de quien recibe', 'Registrar entrega', 'success', 'input'],
        'anular' => ['Anular expediente', 'Motivo', 'Ej.: el estudiante pidió anular la solicitud.', 'Anular expediente', 'danger', 'textarea'],
    ];
    $hayPasos = collect(['recibir', 'revisar', 'revisarPagos', 'informar', 'emitir', 'firmar', 'entregar'])->contains($puede);
@endphp
<div>
    <x-tramite.expediente.cabecera :expediente="$expediente" :personal="true" />

    @if ($estado === EstadoExpediente::Anulado)
        <div class="notice d-flex gap-4 bg-light-danger rounded border-danger border border-dashed p-5 mb-5">
            <x-tramite.icon name="minus-circle" class="fs-2tx text-danger" />
            <div class="fs-6 text-gray-700">
                <div class="fw-bold text-gray-900">Expediente anulado el {{ $expediente->anulado_at?->format('d/m/Y H:i') }}</div>
                {{ $expediente->motivo_anulacion }}
            </div>
        </div>
    @endif

    <div class="tramite-detalle">
        <div class="tramite-detalle-acciones">
            @unless ($estado->esFinal())
            <x-tramite.tarjeta titulo="Qué hacer" :subtitulo="$hayPasos ? 'Pasos que te tocan ahora' : null"
                :class="Arr::toCssClasses(['border border-primary border-dashed' => $hayPasos || $formulario])">
                @if ($formulario)
                    @php([$titulo, $etiqueta, $ejemplo, $boton, $color, $control] = $formularios[$formulario])
                    <div class="tramite-formulario" wire:key="formulario-{{ $formulario }}">
                        <h4 class="fs-6 fw-bold text-{{ $color === 'danger' ? 'danger' : 'gray-900' }} mb-5">{{ $titulo }}</h4>
                        @if ($formulario === 'anular')
                            <p class="text-gray-700 fs-7">El estudiante recibirá un correo con el motivo. El expediente ya no podrá continuar y su pago quedará libre para una nueva solicitud.</p>
                        @elseif ($formulario === 'entregar')
                            <p class="text-gray-700 fs-7">Constancia N° {{ $constancia?->numero }}. Si la recoge otra persona, escribe su nombre y documento.</p>
                        @elseif ($formulario === 'con-deuda')
                            <p class="text-gray-700 fs-7">El estudiante verá el saldo y el detalle en su trámite y por correo. El expediente esperará a que pague y te avise.</p>
                            <x-tramite.campo label="Saldo pendiente (S/)" campo="monto" :requerido="true" para="deuda-monto" class="mb-5">
                                <x-tramite.input id="deuda-monto" wire:model.defer="monto" inputmode="decimal" placeholder="Ej.: 450.00" maxlength="10" />
                            </x-tramite.campo>
                        @else
                            <p class="text-gray-700 fs-7">El estudiante la verá en su trámite y por correo, y podrá subir el documento corregido.</p>
                        @endif
                        <x-tramite.campo :label="$etiqueta" campo="texto" :requerido="true" class="mb-5">
                            <x-tramite.input :tipo="$control" wire:model.defer="texto" rows="4" :placeholder="$ejemplo"
                                maxlength="{{ $formulario === 'entregar' ? 150 : 1000 }}" />
                        </x-tramite.campo>
                        <div class="tramite-formulario-botones">
                            <x-tramite.boton color="light" wire:click="cerrar">Cancelar</x-tramite.boton>
                            @if ($formulario === 'anular')
                                <x-tramite.boton color="danger" icono="minus-circle" target="enviar" cargando="Anulando..." x-data="{}"
                                    x-on:click="$confirmar({ titulo: '¿Anular el expediente?', texto: 'No se puede deshacer.', confirmar: 'Sí, anular', icono: 'warning' }).then(ok => ok && $wire.enviar())">
                                    {{ $boton }}</x-tramite.boton>
                            @else
                                <x-tramite.boton :color="$color" :icono="match ($formulario) { 'entregar' => 'package', 'con-deuda' => 'wallet', default => 'send' }" wire:click="enviar"
                                    cargando="Enviando...">{{ $boton }}</x-tramite.boton>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="d-flex flex-column gap-6" wire:key="pasos-{{ $estado->value }}">
                        @can('recibir', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">Revisa que la solicitud, los documentos y el pago estén completos.
                                    Al recibirlo, el sistema lo envía a Coordinación Académica para la revisión académica.</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-tramite.boton icono="check" target="recibir" cargando="Recibiendo..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Recibir el expediente?', texto: 'Pasará a Coordinación Académica para la revisión académica.', confirmar: 'Sí, recibir', icono: 'question' }).then(ok => ok && $wire.recibir())">
                                        Recibir</x-tramite.boton>
                                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar-recepcion')">Observar</x-tramite.boton>
                                </div>
                            </div>
                        @endcan

                        @can('revisar', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4"><span class="fw-bold text-gray-900">Revisión académica.</span>
                                    Revisa los documentos y la situación académica del estudiante. Si apruebas, pasa a Contabilidad para la revisión de pagos.</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-tramite.boton color="success" icono="check" target="aprobar" cargando="Guardando..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Aprobar la revisión académica?', texto: 'Pasará a Contabilidad para la revisión de pagos.', confirmar: 'Sí, aprobar', icono: 'question' }).then(ok => ok && $wire.aprobar())">
                                        Aprobar</x-tramite.boton>
                                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar')">Observar</x-tramite.boton>
                                </div>
                            </div>
                        @endcan

                        @can('revisarPagos', $expediente)
                            <div>
                                @if ($estado === EstadoExpediente::ConDeuda)
                                    <p class="text-gray-700 fs-6 mb-4"><span class="fw-bold text-gray-900">Con deuda.</span>
                                        El estudiante debe S/ {{ number_format((float) $revisionPagos?->monto_deuda, 2) }} y aún no avisa que pagó.
                                        Si ya validaste su pago, puedes darla por pagada.</p>
                                    <x-tramite.boton color="success" icono="check" target="sinDeuda" cargando="Guardando..." x-data="{}"
                                        x-on:click="$confirmar({ titulo: '¿Dar la deuda por pagada?', texto: 'Pasará a Coordinación Académica para el informe.', confirmar: 'Sí, ya pagó', icono: 'question' }).then(ok => ok && $wire.sinDeuda())">
                                        Ya pagó: sin deuda</x-tramite.boton>
                                @else
                                    <p class="text-gray-700 fs-6 mb-4"><span class="fw-bold text-gray-900">Revisión de pagos.</span>
                                        Revisa si el estudiante tiene deudas con la Escuela de Posgrado.
                                        @if ($revisionPagos?->veces_observado)
                                            El estudiante avisó que ya pagó su deuda: verifica que su pago esté validado.
                                        @endif
                                    </p>
                                    <div class="d-flex flex-wrap gap-2">
                                        <x-tramite.boton color="success" icono="check" target="sinDeuda" cargando="Guardando..." x-data="{}"
                                            x-on:click="$confirmar({ titulo: '¿No tiene deuda?', texto: 'Pasará a Coordinación Académica para el informe.', confirmar: 'Sí, sin deuda', icono: 'question' }).then(ok => ok && $wire.sinDeuda())">
                                            No tiene deuda</x-tramite.boton>
                                        <x-tramite.boton color="light-danger" icono="wallet" wire:click="abrir('con-deuda')">Tiene deuda</x-tramite.boton>
                                    </div>
                                @endif
                            </div>
                        @endcan

                        @can('informar', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4"><span class="fw-bold text-gray-900">Informe para Dirección.</span>
                                    La revisión académica está aprobada y Contabilidad informó que no tiene deuda. Haz el informe para que Secretaría emita la constancia.</p>
                                <x-tramite.boton icono="file-detail" target="informar" cargando="Guardando..." x-data="{}"
                                    x-on:click="$confirmar({ titulo: '¿Hacer el informe?', texto: 'Pasará a Secretaría para emitir la constancia.', confirmar: 'Sí, hacer informe', icono: 'question' }).then(ok => ok && $wire.informar())">
                                    Hacer informe</x-tramite.boton>
                            </div>
                        @endcan

                        @can('emitir', $expediente)
                            <div>
                                <p class="text-gray-700 fs-6 mb-4">Coordinación hizo el informe para Dirección. Genera la constancia para llevarla a firma del director.</p>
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
