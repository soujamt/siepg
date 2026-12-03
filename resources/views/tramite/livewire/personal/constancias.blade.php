{{--
    Libro de constancias emitidas (App\Http\Livewire\Tramite\Personal\Constancias).
    La pestaña, el año, el tipo y la búsqueda viven en la URL. "Exportar Excel" descarga lo que se ve con esos filtros.
--}}
<div class="card card-flush">
    <div class="card-header border-0 pt-5 align-items-end">
        <x-tramite.pestanas :pestanas="$pestanas" :actual="$pestana" />
    </div>
    <div class="card-header border-0 pt-2 align-items-center gap-3">
        <div class="card-title flex-grow-1 flex-md-grow-0 m-0">
            <x-tramite.buscador wire:model.debounce.400ms="buscar" placeholder="Constancia, nombre o DNI" />
        </div>
        <div class="card-toolbar m-0 flex-column flex-md-row align-items-stretch gap-3 w-100 w-md-auto">
            <x-tramite.select wire:model="anio" placeholder="Año" class="w-100 w-md-125px">
                @foreach ($anios as $opcion)
                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                @endforeach
            </x-tramite.select>
            <x-tramite.select wire:model="tipo" placeholder="Todas las constancias" :limpiar="true" class="w-100 w-md-225px">
                @foreach ($tipos as $tipoConstancia)
                    <option value="{{ $tipoConstancia->id_tramite_tipo }}">{{ $tipoConstancia->nombre }}</option>
                @endforeach
            </x-tramite.select>
            <x-tramite.boton color="light-primary" icono="file-down" wire:click="exportar" cargando="Generando..."
                class="w-100 w-md-auto text-nowrap">Exportar Excel</x-tramite.boton>
        </div>
    </div>
    <div class="card-body pt-2 position-relative">
        <div wire:loading.flex wire:target="pestana, buscar, anio, tipo, limpiar, gotoPage, nextPage, previousPage"
            class="position-absolute top-0 start-0 w-100 h-100 bg-body bg-opacity-50 justify-content-center pt-20 z-index-1"
            style="display: none;">
            <span class="spinner-border text-primary"></span>
        </div>

        @if ($constancias->isEmpty())
            <x-tramite.vacio :icono="$filtrando ? 'magnifier' : 'award'">
                @if ($filtrando)
                    No hay constancias con esa búsqueda.
                    <a href="#" wire:click.prevent="limpiar" class="fw-bold d-block mt-2">Quitar filtros</a>
                @else
                    No hay constancias {{ $pestana === 'todas' ? 'emitidas' : mb_strtolower($pestanas[$pestana][0]) }} en {{ $anioElegido }}.
                @endif
            </x-tramite.vacio>
        @else
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla">
                    <thead>
                        <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                            <th class="min-w-150px">Constancia</th>
                            <th class="min-w-200px">Estudiante</th>
                            <th class="min-w-150px">Situación</th>
                            <th class="text-end">Expediente</th>
                        </tr>
                    </thead>
                    <tbody class="fw-semibold text-gray-600">
                        @foreach ($constancias as $constancia)
                            @php($expediente = $constancia->expediente)
                            <tr wire:key="constancia-{{ $constancia->id_tramite_constancia }}">
                                <td data-label="Constancia">
                                    <div class="d-flex flex-column">
                                        <span class="text-gray-900 fw-bold">N° {{ $constancia->numero }}</span>
                                        <span class="text-gray-700 fs-7">{{ $expediente->tipo->nombre }}</span>
                                        <span class="text-muted fs-8">Emitida el {{ ($expediente->emitido_at ?? $constancia->created_at)->format('d/m/Y') }}</span>
                                    </div>
                                </td>
                                <td data-label="Estudiante">
                                    <div class="d-flex flex-column">
                                        <span class="text-gray-800">{{ mb_convert_case(mb_strtolower($expediente->persona->nombre_completo), MB_CASE_TITLE) }}</span>
                                        <span class="text-muted fs-7">{{ $expediente->persona->numero_documento }} · {{ $expediente->nombrePrograma() }}</span>
                                    </div>
                                </td>
                                <td data-label="Situación">
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <x-tramite.estado :estado="$expediente->estado" />
                                        @if ($expediente->entregado_at)
                                            <span class="text-muted fs-7">a {{ $expediente->entregado_a }}, {{ $expediente->entregado_at->format('d/m/Y') }}</span>
                                        @elseif ($expediente->firmado_at && ! $expediente->estado->esFinal())
                                            <span class="text-muted fs-7">Firmada el {{ $expediente->firmado_at->format('d/m/Y') }}</span>
                                        @elseif ($expediente->anulado_at)
                                            <span class="text-muted fs-7">el {{ $expediente->anulado_at->format('d/m/Y') }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="acciones text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @can('imprimir', $constancia)
                                            <a href="{{ route('tramite.personal.constancia.pdf', $constancia) }}" target="_blank" rel="noopener"
                                                class="btn btn-sm btn-icon btn-light btn-active-light-primary"
                                                title="Imprimir" aria-label="Imprimir la constancia N° {{ $constancia->numero }}">
                                                <x-tramite.icon name="printer" class="fs-4" />
                                            </a>
                                        @endcan
                                        <a href="{{ route('tramite.personal.expediente', [$expediente, 'desde' => 'constancias']) }}"
                                            class="btn btn-sm btn-light btn-active-light-primary fw-semibold d-inline-flex align-items-center gap-1 text-nowrap">
                                            <x-tramite.icon name="folder" class="fs-4" />{{ $expediente->codigo }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($constancias->hasPages())
                <div class="d-flex flex-stack flex-wrap gap-3 pt-6">
                    <span class="text-muted fs-7">
                        {{ $constancias->firstItem() }}–{{ $constancias->lastItem() }} de {{ $constancias->total() }} constancias
                    </span>
                    {{ $constancias->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
