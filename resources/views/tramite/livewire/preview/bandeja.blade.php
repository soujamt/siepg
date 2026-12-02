{{--
    Bandeja de Secretaría con datos de ejemplo (vista de muestra).

    Reparto del trabajo (ver las reglas al inicio de public/assets-tramite/js/tramite.js):
      - Alpine dibuja el resumen, los filtros y la tabla dentro de wire:ignore, con los expedientes que recibe de
        $wire.entangle('expedientes'). Filtrar es instantáneo y, cuando el servidor cambia un estado, la tabla se actualiza sola.
      - Livewire dibuja el detalle del modal y el formulario de observación (errores de validación incluidos).
      - Lo que depende del servidor se oculta con d-none en un contenedor sin x-show; lo que depende de Alpine usa x-show
        en un elemento interno cuyos atributos no cambian.
--}}
@php
    $puedeObservar = $actual && $actual['estado'] === 'recibir';
    $catalogoEstados = collect($estados)->map(fn($e) => ['texto' => $e[0], 'color' => $e[1]]);
@endphp
<div
    x-data="tramiteFiltro({ filas: $wire.entangle('expedientes'), campos: ['codigo', 'nombre', 'programa', 'tipo'], filtros: { tipo: null, estado: null }, catalogos: { estados: {{ json_encode($catalogoEstados) }} } })">

    <div wire:ignore>
        {{-- Resumen: cada tarjeta filtra la tabla al hacer clic --}}
        <div class="row g-5 g-xl-8 mb-5 mb-xl-8">
            @foreach ($estados as $clave => [$texto, $color, $icono])
                <div class="col-6 col-xl-3">
                    <a href="#" class="card card-flush h-100 hoverable border border-2 border-transparent"
                        x-on:click.prevent="alternar('estado', '{{ $clave }}')"
                        x-bind:class="{ 'border-{{ $color }}': filtros.estado === '{{ $clave }}', 'border-transparent': filtros.estado !== '{{ $clave }}' }">
                        <div class="card-body d-flex align-items-center py-6">
                            <div class="symbol symbol-50px me-4">
                                <div class="symbol-label bg-light-{{ $color }}">
                                    <x-tramite.icon :name="$icono" class="fs-2x text-{{ $color }}" />
                                </div>
                            </div>
                            <div class="d-flex flex-column">
                                <span class="fs-2hx fw-bold text-gray-900 lh-1"
                                    x-text="contar('estado', '{{ $clave }}')">{{ $resumen[$clave] ?? 0 }}</span>
                                <span class="text-gray-500 fw-semibold fs-7 mt-1">{{ $texto }}</span>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="card card-flush">
            <div class="card-header align-items-center py-5 gap-3">
                <div class="card-title flex-grow-1 flex-md-grow-0">
                    <div class="d-flex align-items-center position-relative w-100 w-md-275px">
                        <x-tramite.icon name="magnifier" class="fs-3 text-gray-500 position-absolute ms-4" />
                        <input type="search" class="form-control form-control-solid ps-12"
                            x-model.debounce.80ms="texto" placeholder="Buscar expediente, estudiante o programa" />
                    </div>
                </div>
                <div class="card-toolbar flex-column flex-md-row align-items-stretch flex-wrap gap-3 w-100 w-md-auto">
                    <x-tramite.select x-model="filtros.tipo" placeholder="Todos los tipos" :limpiar="true"
                        class="w-100 w-md-200px">
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo }}">{{ $tipo }}</option>
                        @endforeach
                    </x-tramite.select>
                    <x-tramite.select x-model="filtros.estado" placeholder="Todos los estados" :limpiar="true"
                        class="w-100 w-md-175px">
                        @foreach ($estados as $clave => [$texto])
                            <option value="{{ $clave }}">{{ $texto }}</option>
                        @endforeach
                    </x-tramite.select>
                    <x-tramite.boton color="light-primary" icono="tablet-text-down" wire:click="exportar"
                        cargando="Generando..." class="w-100 w-md-auto">Exportar Excel</x-tramite.boton>
                </div>
            </div>
            <div class="card-body pt-0">
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0">
                        <thead>
                            <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                <th class="min-w-150px">Expediente</th>
                                <th class="min-w-200px">Estudiante</th>
                                <th class="min-w-175px">Tipo</th>
                                <th class="min-w-125px">Fecha</th>
                                <th class="min-w-125px">Estado</th>
                                <th class="text-end min-w-100px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="fw-semibold text-gray-600">
                            <template x-for="e in filtradas" :key="e.codigo">
                                <tr>
                                    <td><span class="text-gray-900 fw-bold" x-text="e.codigo"></span></td>
                                    <td>
                                        <div class="d-flex flex-column">
                                            <span class="text-gray-800" x-text="e.nombre"></span>
                                            <span class="text-muted fs-7" x-text="e.programa"></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <x-tramite.icon name="document" class="fs-3 text-primary" />
                                            <span x-text="e.tipo"></span>
                                        </div>
                                    </td>
                                    <td x-text="e.fecha"></td>
                                    <td>
                                        <span class="badge fw-bold"
                                            x-bind:class="'badge-light-' + catalogos.estados[e.estado].color"
                                            x-text="catalogos.estados[e.estado].texto"></span>
                                    </td>
                                    <td class="text-end">
                                        <x-tramite.boton color="light" tamano="sm" icono="eye" :livewire="false"
                                            class="btn-active-light-primary" data-bs-toggle="modal"
                                            data-bs-target="#modalExpediente" x-on:click="$wire.ver(e.codigo)">
                                            <span x-text="e.estado === 'recibir' ? 'Revisar' : 'Ver'"></span>
                                        </x-tramite.boton>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filtradas.length === 0" style="display: none;">
                                <td colspan="6">
                                    <div class="d-flex flex-column align-items-center py-10 gap-3">
                                        <x-tramite.icon name="magnifier" class="fs-3x text-gray-400" />
                                        <span class="fs-5 fw-semibold text-gray-700">No hay expedientes con esos
                                            filtros</span>
                                        <x-tramite.boton color="light-primary" tamano="sm" icono="filter"
                                            :livewire="false" x-on:click="limpiar()">Quitar filtros</x-tramite.boton>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-stack pt-5 fs-7 text-muted">
                    <span>Mostrando <span class="fw-bold text-gray-800" x-text="filtradas.length"></span> de <span
                            class="fw-bold text-gray-800" x-text="filas.length"></span> expedientes</span>
                    <a href="#" class="fw-semibold" x-show="hayFiltros" style="display: none;"
                        x-on:click.prevent="limpiar()">Quitar filtros</a>
                </div>
            </div>
        </div>
    </div>

    {{-- Detalle del expediente: se abre al instante y muestra la carga hasta que llegan los datos --}}
    <x-tramite.modal id="modalExpediente" titulo="Expediente" :subtitulo="$actual['codigo'] ?? 'Cargando...'"
        icono="folder" ancho="mw-750px" cargando="ver" x-data="{ observando: false }"
        x-on:hidden-bs-modal.dot="observando = false">
        {{-- wire:key: Livewire reemplaza el detalle completo al cambiar de expediente --}}
        <div wire:key="detalle-{{ $actual['codigo'] ?? 'vacio' }}">
            @if ($actual)
                @php([$estadoTexto, $estadoColor] = $estados[$actual['estado']])
                <div class="d-flex flex-stack flex-wrap gap-4 mb-8">
                    <div class="d-flex align-items-center gap-4">
                        <div class="symbol symbol-50px">
                            <div class="symbol-label fs-3 fw-bold bg-light-info text-info">
                                {{ mb_substr($actual['nombre'], 0, 1) }}</div>
                        </div>
                        <div class="d-flex flex-column">
                            <span class="fs-5 fw-bold text-gray-900">{{ $actual['nombre'] }}</span>
                            <span class="text-muted fw-semibold">{{ $actual['programa'] }}</span>
                        </div>
                    </div>
                    <span class="badge badge-light-{{ $estadoColor }} fs-7 fw-bold px-4 py-2">{{ $estadoTexto }}</span>
                </div>

                <div class="row g-5 mb-8">
                    @foreach ([['document', 'Tipo', $actual['tipo']], ['calendar', 'Fecha de solicitud', $actual['fecha']], ['wallet', 'Pago validado', 'S/ ' . number_format($actual['monto'], 2)]] as [$icono, $etiqueta, $valor])
                        <div class="col-md-4">
                            <div class="border border-gray-300 border-dashed rounded p-4 h-100">
                                <div class="d-flex align-items-center gap-2 text-gray-500 fs-7 fw-semibold mb-1">
                                    <x-tramite.icon :name="$icono" class="fs-5" />{{ $etiqueta }}
                                </div>
                                <div class="fs-6 fw-bold text-gray-800">{{ $valor }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <h4 class="fs-6 fw-bold text-gray-800 mb-4">Documentos adjuntos</h4>
                <div class="d-flex flex-column gap-3">
                    @foreach (['Solicitud simple' => '0,31 MB', 'Voucher de pago' => '0,12 MB', 'Récord académico' => '0,48 MB'] as $documento => $peso)
                        <div
                            class="tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-gray-300 border-dashed">
                            <img src="{{ asset('assets-tramite/media/svg/files/pdf.svg') }}"
                                class="w-30px theme-light-show" alt="" />
                            <img src="{{ asset('assets-tramite/media/svg/files/pdf-dark.svg') }}"
                                class="w-30px theme-dark-show" alt="" />
                            <div class="flex-grow-1">
                                <div class="fw-bold text-gray-800">{{ $documento }}</div>
                                <div class="text-muted fs-7">PDF · {{ $peso }}</div>
                            </div>
                            <a href="#"
                                class="btn btn-sm btn-light btn-active-light-primary d-inline-flex align-items-center gap-2"
                                x-on:click.prevent="$toast('info', 'En el módulo real se abrirá el PDF.', 'Vista de muestra')">
                                <x-tramite.icon name="eye" class="fs-5 p-0" />Ver
                            </a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="min-h-300px"></div>
            @endif
        </div>

        {{-- Formulario de observación: el servidor decide si aplica (d-none) y Alpine si se muestra (x-show) --}}
        <div wire:key="formulario-observacion" @class(['d-none' => !$puedeObservar])>
            <div class="mt-8 p-6 rounded bg-light-danger" x-show="observando" style="display: none;"
                x-transition.opacity.duration.150ms>
                <h4 class="fs-6 fw-bold text-danger d-flex align-items-center gap-2 mb-5">
                    <x-tramite.icon name="cross-circle" class="fs-3" />Observar expediente
                </h4>
                <x-tramite.campo label="Motivo" campo="motivo" :requerido="true" class="mb-5">
                    <x-tramite.select wire:model.defer="motivo" placeholder="Elige el motivo">
                        @foreach ($motivos as $valor => $texto)
                            <option value="{{ $valor }}">{{ $texto }}</option>
                        @endforeach
                    </x-tramite.select>
                </x-tramite.campo>
                <x-tramite.campo label="Detalle para el estudiante" campo="observacion" :requerido="true"
                    ayuda="El estudiante verá este mensaje y podrá subsanar." class="mb-0">
                    <x-tramite.input tipo="textarea" wire:model.defer="observacion" rows="3"
                        placeholder="Ej.: el récord académico no corresponde al semestre 2026-I" />
                </x-tramite.campo>
            </div>
        </div>

        <x-slot name="pie">
            {{-- Acciones del expediente por recibir: Livewire no las vuelve a dibujar (wire:ignore) y Alpine alterna cuáles se ven --}}
            {{-- Mientras carga otro expediente, las acciones quedan deshabilitadas --}}
            <div wire:key="pie-acciones" wire:loading.class="pe-none opacity-50" wire:target="ver"
                @class(['d-none' => !$puedeObservar])>
                <div wire:ignore class="d-flex flex-wrap justify-content-end gap-2">
                    <x-tramite.boton color="light" :livewire="false" x-show="observando" style="display: none;"
                        x-on:click="observando = false">Cancelar</x-tramite.boton>
                    <x-tramite.boton color="danger" icono="paper-plane" wire:click="observar" cargando="Enviando..."
                        x-show="observando" style="display: none;">Enviar observación</x-tramite.boton>

                    <x-tramite.boton color="light-danger" icono="cross-circle" :livewire="false" x-show="!observando"
                        x-on:click="observando = true">
                        Observar</x-tramite.boton>
                    <x-tramite.boton icono="check" target="recibir" cargando="Recibiendo..." x-show="!observando"
                        x-on:click="$confirmar({ titulo: '¿Recibir expediente?', texto: 'Se enviará a las áreas que lo evalúan.', confirmar: 'Sí, recibir', icono: 'question' }).then(ok => ok && $wire.recibir())">
                        Recibir expediente</x-tramite.boton>
                </div>
            </div>
            <div wire:key="pie-cerrar" @class(['d-none' => $puedeObservar])>
                <x-tramite.boton color="light" :livewire="false" data-bs-dismiss="modal">Cerrar</x-tramite.boton>
            </div>
        </x-slot>
    </x-tramite.modal>
</div>
