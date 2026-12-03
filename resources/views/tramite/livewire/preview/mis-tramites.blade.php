{{-- "Mis trámites" del estudiante con datos de ejemplo (vista de muestra). --}}
<div>
    <div class="card card-flush mb-5 mb-xl-8 bg-light-primary border-0">
        <div class="card-body d-flex flex-column flex-md-row align-items-md-center py-8 gap-5">
            <div class="flex-grow-1">
                <h3 class="fs-2 fw-bold text-gray-900 mb-2">¿Necesitas una constancia?</h3>
                <p class="fs-6 text-gray-700 mb-5">Registra tu pago en la plataforma, adjunta tu solicitud simple y tu
                    récord académico, y sigue el avance de tu expediente desde aquí.</p>
                <x-tramite.boton icono="file-plus" :livewire="false" data-bs-toggle="modal"
                    data-bs-target="#modalSolicitud">Nueva solicitud</x-tramite.boton>
            </div>
            <img src="{{ asset('assets-tramite/media/illustrations/5.png') }}"
                class="h-150px d-none d-md-block theme-light-show" alt="" />
            <img src="{{ asset('assets-tramite/media/illustrations/5-dark.png') }}"
                class="h-150px d-none d-md-block theme-dark-show" alt="" />
        </div>
    </div>

    <div class="row g-5 g-xl-8">
        @foreach ($tramites as $t)
            @php([$estadoTexto, $estadoColor] = $estados[$t['estado']])
            <div class="col-12 col-md-6 col-xl-4" wire:key="tramite-{{ $t['codigo'] }}">
                <div class="card card-flush h-100">
                    <div class="card-header pt-6 flex-nowrap">
                        <div class="card-title d-flex flex-column align-items-start min-w-0">
                            <span class="fs-6 fw-bold text-gray-900 text-truncate mw-100">{{ $t['tipo'] }}</span>
                            <span class="text-muted fs-7 fw-semibold">{{ $t['codigo'] }} · {{ $t['fecha'] }}</span>
                        </div>
                        <div class="card-toolbar flex-shrink-0">
                            <span class="badge badge-light-{{ $estadoColor }} fw-bold">{{ $estadoTexto }}</span>
                        </div>
                    </div>
                    <div class="card-body pt-4 d-flex flex-column">
                        <div class="d-flex justify-content-between mb-6">
                            @foreach ($pasos as $i => $paso)
                                @php($hecho = $i + 1 <= $t['paso'])
                                <div class="d-flex flex-column align-items-center text-center gap-1 w-25">
                                    <x-tramite.icon :name="$hecho ? 'check-circle' : 'hourglass'"
                                        class="fs-2x {{ $hecho ? 'text-success' : 'text-gray-400' }}" />
                                    <span
                                        class="fs-8 fw-semibold {{ $hecho ? 'text-gray-800' : 'text-gray-500' }}">{{ $paso }}</span>
                                </div>
                            @endforeach
                        </div>
                        @if ($t['nota'])
                            <div class="d-flex align-items-start gap-3 bg-light-danger rounded border-danger border border-dashed p-4 mb-6">
                                <x-tramite.icon name="info-circle" class="fs-2 text-danger flex-shrink-0" />
                                <div class="fs-7 text-gray-700">{{ $t['nota'] }}</div>
                            </div>
                        @endif
                        <div class="mt-auto d-flex gap-2">
                            <x-tramite.boton color="light" tamano="sm" icono="eye" :livewire="false"
                                class="btn-active-light-primary flex-grow-1"
                                x-on:click="$toast('info', 'El detalle del expediente se construye en la siguiente etapa.', 'Vista de muestra')">
                                Ver detalle</x-tramite.boton>
                            @if ($t['estado'] === 'observado')
                                <x-tramite.boton color="danger" tamano="sm" icono="arrow-to-top" :livewire="false"
                                    class="flex-grow-1" wire:click="abrirSubsanacion('{{ $t['codigo'] }}')"
                                    data-bs-toggle="modal" data-bs-target="#modalSubsanar">Subsanar</x-tramite.boton>
                            @elseif ($t['estado'] === 'emitida')
                                <x-tramite.boton color="success" tamano="sm" icono="arrow-to-bottom" class="flex-grow-1"
                                    wire:click="descargar('{{ $t['codigo'] }}')" cargando="Preparando...">
                                    Descargar</x-tramite.boton>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Nueva solicitud --}}
    <x-tramite.modal id="modalSolicitud" titulo="Nueva solicitud" subtitulo="Constancias de la Escuela de Posgrado"
        icono="file-plus" x-data="{ costo: null, costos: {{ json_encode(collect($tipos)->map(fn($t) => $t[1])) }}, subiendo: 0 }"
        x-on:livewire-upload-start="subiendo++" x-on:livewire-upload-finish="subiendo = Math.max(0, subiendo - 1)"
        x-on:livewire-upload-error="subiendo = Math.max(0, subiendo - 1)">
        <x-tramite.campo label="Tipo de constancia" campo="tipo" :requerido="true" class="mb-6">
            <x-tramite.select wire:model.defer="tipo" placeholder="Elige la constancia"
                x-on:seleccion="costo = $event.detail ? costos[$event.detail] : null">
                @foreach ($tipos as $valor => [$nombre, $monto])
                    <option value="{{ $valor }}">{{ $nombre }}</option>
                @endforeach
            </x-tramite.select>
            <div wire:ignore class="d-flex align-items-center gap-2 mt-3 text-gray-700 fs-7" x-show="costo"
                style="display: none;">
                <x-tramite.icon name="wallet" class="fs-5 text-primary" />
                <span>Costo del trámite: <span class="fw-bold text-gray-900"
                        x-text="'S/ ' + Number(costo).toFixed(2)"></span></span>
            </div>
        </x-tramite.campo>

        <x-tramite.campo label="Pago registrado" campo="pago" :requerido="true" class="mb-6"
            ayuda="Si no aparece tu pago, regístralo primero en la plataforma.">
            <x-tramite.select wire:model.defer="pago" placeholder="Elige el pago">
                @foreach ($pagos as $valor => $texto)
                    <option value="{{ $valor }}">{{ $texto }}</option>
                @endforeach
            </x-tramite.select>
        </x-tramite.campo>

        <x-tramite.campo label="Solicitud simple" campo="solicitud" :requerido="true" class="mb-6">
            <x-tramite.archivo wire:model="solicitud" :archivo="$solicitud" />
        </x-tramite.campo>

        <x-tramite.campo label="Récord académico" campo="record" :requerido="true" class="mb-6"
            ayuda="El que genera SIEPG en tu plataforma o el que emite la universidad.">
            <x-tramite.archivo wire:model="record" :archivo="$record" />
        </x-tramite.campo>

        <x-tramite.campo label="Comentario" campo="comentario" class="mb-0">
            <x-tramite.input tipo="textarea" wire:model.defer="comentario" rows="2"
                placeholder="Opcional: algo que Secretaría deba saber" />
        </x-tramite.campo>

        <x-slot name="pie">
            <x-tramite.boton color="light" :livewire="false" data-bs-dismiss="modal">Cancelar</x-tramite.boton>
            <x-tramite.boton icono="send" wire:click="enviar" cargando="Enviando..."
                x-bind:disabled="subiendo > 0">Enviar solicitud</x-tramite.boton>
        </x-slot>
    </x-tramite.modal>

    {{-- Subsanar observación --}}
    <x-tramite.modal id="modalSubsanar" titulo="Subsanar observación" :subtitulo="$subsanando ?? 'Cargando...'"
        icono="arrow-to-top" cargando="abrirSubsanacion">
        @php($observado = collect($tramites)->firstWhere('codigo', $subsanando))
        @if ($observado && $observado['nota'])
            <div class="d-flex align-items-start gap-3 bg-light-danger rounded border-danger border border-dashed p-4 mb-6">
                <x-tramite.icon name="info-circle" class="fs-2 text-danger flex-shrink-0" />
                <div class="fs-7 text-gray-700">{{ $observado['nota'] }}</div>
            </div>
        @endif
        <x-tramite.campo label="Récord académico corregido" campo="recordNuevo" :requerido="true" class="mb-0">
            <x-tramite.archivo wire:model="recordNuevo" :archivo="$recordNuevo" />
        </x-tramite.campo>

        <x-slot name="pie">
            <x-tramite.boton color="light" :livewire="false" data-bs-dismiss="modal">Cancelar</x-tramite.boton>
            <x-tramite.boton icono="send" wire:click="subsanar" cargando="Enviando...">Enviar corrección</x-tramite.boton>
        </x-slot>
    </x-tramite.modal>
</div>
