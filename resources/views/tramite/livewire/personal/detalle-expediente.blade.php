{{--
    Expediente visto por el personal (App\Http\Livewire\Tramite\Personal\DetalleExpediente).
    Arriba, la cabecera con la ruta; debajo, el recuadro "Te toca" con el paso que el usuario puede dar ahora
    (ExpedientePolicy), o "Nada pendiente para ti" con quién lo tiene y qué sigue. Los pasos que piden datos abren
    su formulario dentro del mismo recuadro. Después, los datos y documentos, y a la derecha el historial.
    Los botones con confirmación tienen su propio x-data (regla 4 de tramite.js).
--}}
@php
    use App\Enums\Tramite\AccionMovimiento;
    use App\Enums\Tramite\ClaseInforme;
    use App\Enums\Tramite\EstadoExpediente;
    use App\Models\Tramite\Area;
    use App\Services\Tramite\PlantillaConstancia;
    use App\Services\Tramite\Ruta;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\Facades\Gate;
    use Illuminate\Support\Js;
    $estado = $expediente->estado;
    $constancia = $expediente->constancia;
    $puede = fn (string $paso) => Gate::allows($paso, $expediente);
    $revisionPagos = $expediente->revisionDe(Area::CONTABILIDAD);
    $tipoMinuscula = mb_strtolower($expediente->tipo->nombre);

    // formulario => [etiqueta, título, tono, ícono, texto, campo de texto, ejemplo, botón, color del botón, control]
    $formularios = [
        'observar-recepcion' => ['Te toca · Recepción', 'Observa la solicitud', 'tono-rojo', 'x-circle',
            'Escribe qué debe corregir. El estudiante lo verá en su trámite y por correo, y podrá subir el documento corregido.',
            'Observación para el estudiante', 'Ej.: el récord académico no tiene firma ni sello.', 'Enviar observación', 'danger', 'textarea'],
        'observar' => ['Te toca · Revisión académica', 'Observa el expediente', 'tono-rojo', 'x-circle',
            'Escribe qué debe corregir y por qué, o marca los documentos de su carpeta de ingreso que debe traer en físico. El estudiante lo verá en su trámite y por correo, y podrá responder.',
            'Observación para el estudiante', 'Ej.: la solicitud no indica el semestre en que egresaste.', 'Enviar observación', 'danger', 'textarea'],
        'sin-deuda' => ['Te toca · Revisión de pagos', 'No tiene deuda: revisa el informe', 'tono-verde', 'wallet',
            'El sistema llenó el informe de no adeudo con los datos del expediente. Revísalo y genéralo: pasará a <strong>Coordinación Académica</strong> para el informe para Dirección.',
            null, null, 'Generar informe y enviar a Coordinación', 'success', null],
        'con-deuda' => ['Te toca · Revisión de pagos', 'Tiene deuda: llena el cuadro de pagos', 'tono-rojo', 'wallet',
            'El saldo pendiente es la suma de los saldos del cuadro. El estudiante verá los ciclos que debe en su trámite y por correo, y el expediente esperará a que pague y te avise. También se genera el informe de verificación de pagos.',
            null, null, 'Registrar deuda y generar informe', 'danger', null],
        'informe' => ['Te toca · Informe', 'Emite el informe para la constancia', 'tono-morado', 'file-detail',
            'Contabilidad informó que <strong>no tiene deuda</strong>. Confirma que no tiene documentos administrativos pendientes y genera el informe: el expediente pasa a Secretaría para emitir la constancia.',
            null, null, 'Generar informe y enviar a Secretaría', 'primary', null],
        'entregar' => ['Te toca · Entrega', 'Registra la entrega', 'tono-verde', 'package',
            'Constancia N° ' . e($constancia?->numero) . '. Si la recoge otra persona, escribe su nombre y documento.',
            'Entregada a', 'Nombre de quien recibe', 'Registrar entrega', 'success', 'input'],
        'anular' => ['Anulación', 'Anula el expediente', 'tono-rojo', 'minus-circle',
            'El estudiante recibirá un correo con el motivo. El expediente ya no podrá continuar y su pago quedará libre para una nueva solicitud.',
            'Motivo', 'Ej.: el estudiante pidió anular la solicitud.', 'Anular expediente', 'danger', 'textarea'],
    ];

    // Lo último que hizo el estudiante, si es lo que ahora toca revisar: su corrección o su aviso de pago
    $ultimo = $expediente->movimientos->sortByDesc('id_tramite_movimiento')->first();
    $avisoDelEstudiante = in_array($ultimo?->accion, [AccionMovimiento::Subsanar, AccionMovimiento::AvisarPago], true) ? $ultimo : null;

    // Sin pasos para el usuario: quién lo tiene y qué sigue
    [$esperaTitulo, $esperaTexto] = match ($estado) {
        EstadoExpediente::Registrado => ['Está en Secretaría Académica', 'Revisará la solicitud y la recibirá. Luego pasa a Coordinación Académica para la revisión académica.'],
        EstadoExpediente::RevisionAcademica => ['Está en Coordinación Académica', 'Hará la revisión académica: aprobar u observar. Si aprueba, pasa a Contabilidad.'],
        EstadoExpediente::Observado => ['Espera la corrección del estudiante', 'Cuando suba el documento corregido o responda, volverá a la revisión del área que lo observó.'],
        EstadoExpediente::RevisionPagos => ['Está en Contabilidad', 'Verificará los pagos y generará el informe de no adeudo o el de deuda.'],
        EstadoExpediente::ConDeuda => ['Espera el pago del estudiante', 'Cuando pague y avise, Contabilidad verificará el pago y generará el informe de no adeudo.'],
        EstadoExpediente::EnInforme => ['Está en Coordinación Académica', 'Emitirá el informe para Dirección. Luego pasa a Secretaría para emitir la constancia.'],
        EstadoExpediente::PorEmitir => ['Está en Secretaría Académica', 'Generará la constancia, la llevará a firma del director y la entregará.'],
        EstadoExpediente::Emitido => ['Está en firma del director', 'Cuando vuelva firmada, Secretaría registrará la firma y se avisará al estudiante.'],
        EstadoExpediente::Listo => ['Lista para recoger', 'Se avisó al estudiante. Secretaría registrará la entrega cuando la recoja.'],
        default => ['', ''],
    };
@endphp
<div>
    <x-tramite.expediente.cabecera :expediente="$expediente" :personal="true" />

    <div wire:key="ahora-{{ $estado->value }}-{{ $formulario ?? 'pasos' }}">
        @if ($formulario)
            @php([$etiqueta, $titulo, $tono, $icono, $texto, $campo, $ejemplo, $boton, $color, $control] = $formularios[$formulario])
            <x-tramite.ahora :etiqueta="$etiqueta" :titulo="$titulo" :tono="$tono" :icono="$icono">
                <p class="tramite-ahora-texto">{!! $texto !!}</p>
                <div class="tramite-formulario" wire:key="formulario-{{ $formulario }}">
                    @if ($formulario === 'informe' && ($contabilidad = $expediente->informes->where('clase', ClaseInforme::NoAdeudo)->last()))
                        <div class="form-label">Se basa en</div>
                        <div class="mb-5"><x-tramite.expediente.informe :informe="$contabilidad" /></div>
                    @endif
                    @if ($formulario === 'con-deuda')
                        @include('tramite.livewire.personal.cuadro-deuda')
                    @endif
                    @if ($campo)
                        <x-tramite.campo :label="$campo" campo="texto" :requerido="$formulario !== 'observar'" class="mb-5" para="formulario-texto"
                            :ayuda="$formulario === 'observar' ? 'Opcional si marcas documentos de la carpeta de ingreso.' : null">
                            <x-tramite.input :tipo="$control" id="formulario-texto" wire:model.defer="texto" rows="4" :placeholder="$ejemplo"
                                maxlength="{{ $formulario === 'entregar' ? 150 : 1000 }}" />
                        </x-tramite.campo>
                    @endif
                    @if ($formulario === 'observar')
                        @include('tramite.livewire.personal.carpeta-de-ingreso')
                    @endif
                    @if ($claseInforme)
                        @include('tramite.livewire.personal.campos-informe')
                    @endif
                    <div class="tramite-formulario-botones">
                        <x-tramite.boton color="light" wire:click="cerrar">Cancelar</x-tramite.boton>
                        @if ($claseInforme)
                            <x-tramite.boton color="light-primary" icono="eye" wire:click="vistaPrevia" cargando="Armando...">Vista previa</x-tramite.boton>
                            <x-tramite.boton :color="$color" icono="file-detail" target="enviar" cargando="Generando..." x-data="{}"
                                x-on:click="$confirmar({ titulo: {{ Js::from('¿Generar el ' . mb_strtolower($claseInforme->etiqueta()) . '?') }}, texto: 'Será el Informe Nº ' + String(document.getElementById('informe-numero')?.value ?? '').trim().padStart(3, '0') + {{ Js::from($sufijoInforme . '. Después ya no se puede cambiar.') }}, confirmar: 'Sí, generar', icono: 'question' }).then(ok => ok && $wire.enviar())">
                                {{ $boton }}</x-tramite.boton>
                        @elseif ($formulario === 'anular')
                            <x-tramite.boton color="danger" icono="minus-circle" target="enviar" cargando="Anulando..." x-data="{}"
                                x-on:click="$confirmar({ titulo: '¿Anular el expediente?', texto: 'No se puede deshacer.', confirmar: 'Sí, anular', icono: 'warning' }).then(ok => ok && $wire.enviar())">
                                {{ $boton }}</x-tramite.boton>
                        @else
                            <x-tramite.boton :color="$color" :icono="match ($formulario) { 'entregar' => 'package', 'con-deuda' => 'wallet', default => 'send' }" wire:click="enviar"
                                cargando="Enviando...">{{ $boton }}</x-tramite.boton>
                        @endif
                    </div>
                </div>
            </x-tramite.ahora>

        @elseif ($puede('recibir'))
            <x-tramite.ahora etiqueta="Te toca · Recepción" titulo="Revisa la solicitud y recíbela" tono="tono-azul" icono="clipboard-check">
                <p class="tramite-ahora-texto">Comprueba que el pago y los documentos correspondan a la {{ $tipoMinuscula }}.
                    Al recibirla pasa a <strong>Coordinación Académica</strong> para la revisión académica.</p>
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton icono="check" target="recibir" cargando="Recibiendo..." x-data="{}"
                        x-on:click="$confirmar({ titulo: '¿Recibir la solicitud?', texto: 'Pasará a Coordinación Académica para la revisión académica.', confirmar: 'Sí, recibir', icono: 'question' }).then(ok => ok && $wire.recibir())">
                        Recibir y enviar a Coordinación</x-tramite.boton>
                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar-recepcion')">Observar</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('revisar'))
            <x-tramite.ahora etiqueta="Te toca · Revisión académica" tono="tono-azul" icono="file-search"
                :titulo="$avisoDelEstudiante ? 'Revisa la corrección y aprueba u observa' : 'Revisa los documentos y aprueba u observa'">
                <p class="tramite-ahora-texto">
                    @if ($avisoDelEstudiante)
                        El estudiante respondió lo que observaste. Si pediste documentos en físico, verifica que los haya entregado.
                    @endif
                    Verifica que la solicitud y el récord académico estén completos y correctos. Si apruebas, pasa a
                    <strong>Contabilidad</strong> para la revisión de pagos.</p>
                @include('tramite.livewire.personal.aviso-estudiante')
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton color="success" icono="check" target="aprobar" cargando="Guardando..." x-data="{}"
                        x-on:click="$confirmar({ titulo: '¿Aprobar la revisión académica?', texto: 'Pasará a Contabilidad para la revisión de pagos.', confirmar: 'Sí, aprobar', icono: 'question' }).then(ok => ok && $wire.aprobar())">
                        Aprobar</x-tramite.boton>
                    <x-tramite.boton color="light-danger" icono="x-circle" wire:click="abrir('observar')">Observar</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('revisarPagos') && $estado === EstadoExpediente::ConDeuda)
            <x-tramite.ahora etiqueta="Revisión de pagos · Con deuda" titulo="Espera el pago del estudiante" tono="tono-rojo" icono="wallet">
                <p class="tramite-ahora-texto">Debe S/ {{ number_format((float) $revisionPagos?->monto_deuda, 2) }} y aún no avisa que pagó.
                    Si ya validaste su pago, puedes darla por pagada.</p>
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton color="success" icono="check" wire:click="abrir('sin-deuda')">Ya pagó: sin deuda</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('revisarPagos'))
            <x-tramite.ahora etiqueta="Te toca · Revisión de pagos" titulo="Verifica sus pagos y genera el informe" tono="tono-azul" icono="calculator">
                <p class="tramite-ahora-texto">
                    @if ($revisionPagos?->veces_observado)
                        El estudiante avisó que ya pagó su deuda: verifica que su pago esté validado.
                    @else
                        Revisa si el estudiante tiene deudas con la Escuela de Posgrado.
                    @endif
                    Según lo que marques, el sistema arma el <strong>informe de no adeudo</strong> o el <strong>informe de deuda</strong>.</p>
                @include('tramite.livewire.personal.aviso-estudiante')
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton color="success" icono="check" wire:click="abrir('sin-deuda')">No tiene deuda</x-tramite.boton>
                    <x-tramite.boton color="light-danger" icono="wallet" wire:click="abrir('con-deuda')">Tiene deuda</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('informar'))
            <x-tramite.ahora etiqueta="Te toca · Informe" titulo="Emite el informe para la constancia" tono="tono-morado" icono="file-detail">
                <p class="tramite-ahora-texto">La revisión académica está aprobada y Contabilidad informó que <strong>no tiene deuda</strong>.
                    Haz el informe para Dirección para que Secretaría emita la constancia.</p>
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton icono="file-detail" wire:click="abrir('informe')">Hacer informe</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('emitir'))
            <x-tramite.ahora etiqueta="Te toca · Constancia" titulo="Genera la constancia" tono="tono-azul" icono="certification">
                <p class="tramite-ahora-texto">Los dos informes son favorables. El sistema arma la constancia con los datos de SIEPG y le pone la sigla de su tipo y el siguiente número del año.</p>
                <div class="d-flex flex-column gap-2 mt-4">
                    @foreach ($expediente->informes->whereIn('clase', [ClaseInforme::NoAdeudo, ClaseInforme::Direccion])->groupBy(fn ($i) => $i->clase->value)->map->last() as $informe)
                        <div class="d-flex align-items-center gap-2 fs-6 text-gray-900">
                            <x-tramite.icon name="check-circle" class="text-success fs-3" />
                            <span><strong>{{ $informe->area?->nombre }}:</strong>
                                {{ $informe->clase === ClaseInforme::NoAdeudo ? 'sin deuda' : 'recomienda emitirla' }} · Informe Nº {{ $informe->numero }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($aManoCampos)
                    <div class="mt-5 pt-5 border-top border-gray-200">
                        <p class="fs-7 text-gray-700 mb-4">
                            La constancia lleva {{ count($aManoCampos) === 1 ? 'un dato' : 'datos' }} que SIEPG no tiene. Tóma{{ count($aManoCampos) === 1 ? 'lo' : 'los' }}
                            del <strong class="text-gray-900">récord académico</strong> que adjuntó el estudiante, en Documentos.
                        </p>
                        <div class="row g-4">
                            @foreach ($aManoCampos as $clave)
                                <div class="col-sm-6">
                                    @if ($clave === 'ciclo')
                                        <x-tramite.campo label="Ciclo que cursa" campo="aMano.ciclo" :requerido="true" class="mb-0">
                                            <x-tramite.select wire:model.defer="aMano.ciclo" placeholder="Elige el ciclo">
                                                @foreach ($ciclos as $ciclo)
                                                    <option value="{{ $ciclo }}">{{ $ciclo }} ciclo</option>
                                                @endforeach
                                            </x-tramite.select>
                                        </x-tramite.campo>
                                    @else
                                        <x-tramite.campo :label="PlantillaConstancia::A_MANO[$clave][1]" campo="aMano.{{ $clave }}" para="constancia-{{ $clave }}"
                                            :requerido="true" class="mb-0"
                                            :ayuda="$clave === 'fecha_matricula' && filled($aMano['fecha_matricula'] ?? null) ? 'Viene de SIEPG: revísala con el récord.' : null">
                                            <x-tramite.input id="constancia-{{ $clave }}" type="date" wire:model.defer="aMano.{{ $clave }}"
                                                min="1990-01-01" max="{{ now()->toDateString() }}" />
                                        </x-tramite.campo>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton icono="certification" target="generarConstancia" cargando="Generando..." x-data="{}"
                        x-on:click="$confirmar({ titulo: '¿Generar la constancia?', texto: 'Se le asignará el siguiente número del año y quedará en firma.', confirmar: 'Sí, generar', icono: 'question' }).then(ok => ok && $wire.generarConstancia())">
                        Generar constancia</x-tramite.boton>
                    <x-tramite.boton color="light-primary" icono="eye" wire:click="vistaPreviaConstancia" cargando="Armando...">Vista previa</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('firmar'))
            <x-tramite.ahora etiqueta="Te toca · Firma" titulo="Llévala a firma del director" tono="tono-ambar" icono="pencil">
                <p class="tramite-ahora-texto">Imprime la constancia N° {{ $constancia?->numero }} y llévala a firma.
                    Cuando vuelva firmada, regístralo: el sistema avisará al estudiante.</p>
                <div class="d-flex flex-wrap gap-3 mt-5">
                    @if ($constancia)
                        @can('imprimir', $constancia)
                            <a href="{{ route('tramite.personal.constancia.pdf', $constancia) }}" target="_blank" rel="noopener"
                                class="btn btn-light-primary fw-semibold d-inline-flex align-items-center gap-2">
                                <x-tramite.icon name="printer" />Ver e imprimir la constancia
                            </a>
                        @endcan
                    @endif
                    <x-tramite.boton icono="pencil" target="firmar" cargando="Registrando..." x-data="{}"
                        x-on:click="$confirmar({ titulo: '¿Registrar la firma?', texto: 'Se avisará al estudiante por correo que ya puede recogerla.', confirmar: 'Sí, registrar', icono: 'question' }).then(ok => ok && $wire.firmar())">
                        Registrar firma</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($puede('entregar'))
            <x-tramite.ahora etiqueta="Te toca · Entrega" titulo="Entrégala cuando la recojan" tono="tono-verde" icono="package">
                <p class="tramite-ahora-texto">La constancia N° {{ $constancia?->numero }} está firmada y se avisó al estudiante por correo.
                    Cuando venga, registra quién la recibe.</p>
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <x-tramite.boton color="success" icono="package" wire:click="abrir('entregar')">Registrar entrega</x-tramite.boton>
                </div>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>

        @elseif ($estado === EstadoExpediente::Entregado)
            <x-tramite.ahora etiqueta="Finalizado" titulo="Constancia entregada" tono="tono-verde" icono="badge-check">
                <p class="tramite-ahora-texto">La recibió {{ $expediente->entregado_a }} el {{ $expediente->entregado_at?->format('d/m/Y') }}
                    a las {{ $expediente->entregado_at?->format('H:i') }}. El historial guarda cada paso del trámite.</p>
            </x-tramite.ahora>

        @elseif ($estado === EstadoExpediente::Anulado)
            <x-tramite.ahora etiqueta="Expediente anulado" :titulo="'Se anuló el ' . $expediente->anulado_at?->format('d/m/Y')" tono="tono-gris" icono="minus-circle">
                <p class="tramite-ahora-texto">No se puede deshacer. El pago del estudiante quedó libre para una nueva solicitud.</p>
                <div class="tramite-cita">«{{ $expediente->motivo_anulacion }}»</div>
            </x-tramite.ahora>

        @else
            <x-tramite.ahora etiqueta="Nada pendiente para ti" :titulo="$esperaTitulo" tono="tono-gris"
                :icono="Ruta::ETAPAS[min(Ruta::etapa($expediente), count(Ruta::ETAPAS) - 1)][2]">
                <p class="tramite-ahora-texto">{{ $esperaTexto }}</p>
                @include('tramite.livewire.personal.anular-aparte')
            </x-tramite.ahora>
        @endif
    </div>

    <div class="row g-5">
        <div class="col-xl-8">
            <x-tramite.expediente.datos :expediente="$expediente" />
            <x-tramite.expediente.documentos :expediente="$expediente" ruta="tramite.personal.documento"
                titulo="Documentos del estudiante" subtitulo="Requisitos que adjuntó · guardados en privado" />
            <x-tramite.expediente.informes :expediente="$expediente" />
            <x-tramite.expediente.evaluaciones :expediente="$expediente" />
        </div>
        <div class="col-xl-4">
            <x-tramite.expediente.historial :expediente="$expediente" />
        </div>
    </div>

    {{-- Vista previa del informe o de la constancia: Alpine pone el HTML en el iframe (sin Livewire adentro) --}}
    <div wire:ignore x-data="{ titulo: '', html: '' }"
        x-on:tramite-vista-previa.window="titulo = $event.detail.titulo; html = $event.detail.html; tramite.modal('modalVistaPrevia', 'abrir')">
        <x-tramite.modal id="modalVistaPrevia" icono="eye" titulo="Vista previa" ancho="mw-900px">
            <p class="text-gray-700 fs-7 mb-4">Así quedará <span x-text="(/^constancia/i.test(titulo) ? 'la ' : 'el ') + titulo.toLowerCase()"></span>
                con lo que escribiste. Aún no se guarda ni se reserva el número.</p>
            <iframe class="tramite-informe-vista" x-bind:title="'Vista previa: ' + titulo" sandbox="allow-same-origin" x-bind:srcdoc="html"></iframe>
            <x-slot name="pie">
                <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cerrar</x-tramite.boton>
            </x-slot>
        </x-tramite.modal>
    </div>
</div>
