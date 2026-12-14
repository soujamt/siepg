{{--
    Bandeja del personal (App\Http\Livewire\Tramite\Personal\Bandeja). Las pestañas, el buscador y el filtro
    viven en la URL (?pestana=&buscar=&tipo=), así "Volver" desde el detalle regresa a la misma vista.
    El botón de cada fila dice el paso que el usuario puede dar, en el color de ese paso; si no le toca ninguno, solo "Ver".
    "En espera" son los días hábiles en el paso actual (x-tramite.espera); no se muestra en entregados ni anulados.
--}}
@php
    use Illuminate\Support\Facades\Gate;
    $paso = fn ($expediente) => match (true) {
        Gate::allows('recibir', $expediente) => ['Recibir', 'check', 'btn-light-primary'],
        Gate::allows('emitir', $expediente) => ['Emitir', 'file-detail', 'btn-light-primary'],
        Gate::allows('firmar', $expediente) => ['Registrar firma', 'pencil', 'btn-light-info'],
        Gate::allows('entregar', $expediente) => ['Entregar', 'package', 'btn-light-success'],
        Gate::allows('revisar', $expediente) => ['Revisar', 'file-search', 'btn-light-primary'],
        Gate::allows('revisarPagos', $expediente) && $expediente->estado === \App\Enums\Tramite\EstadoExpediente::RevisionPagos => ['Revisar pagos', 'calculator', 'btn-light-primary'],
        Gate::allows('informar', $expediente) => ['Hacer informe', 'file-detail', 'btn-light-primary'],
        default => null,
    };
@endphp
<div class="card card-flush">
    <div class="card-header border-0 pt-5 align-items-end">
        <x-tramite.pestanas :pestanas="$pestanas" :actual="$pestana" :colas="$colas" />
    </div>
    <div class="card-header border-0 pt-2 align-items-center gap-3">
        <div class="card-title flex-grow-1 flex-md-grow-0 m-0">
            <x-tramite.buscador wire:model.debounce.400ms="buscar" placeholder="Expediente, nombre o DNI" />
        </div>
        <div class="card-toolbar m-0 w-100 w-md-auto">
            <x-tramite.select wire:model="tipo" placeholder="Todas las constancias" :limpiar="true" class="w-100 w-md-225px">
                @foreach ($tipos as $tipoConstancia)
                    <option value="{{ $tipoConstancia->id_tramite_tipo }}">{{ $tipoConstancia->nombre }}</option>
                @endforeach
            </x-tramite.select>
        </div>
    </div>
    <div class="card-body pt-2 position-relative">
        <div wire:loading.flex wire:target="pestana, buscar, tipo, limpiar, gotoPage, nextPage, previousPage"
            class="position-absolute top-0 start-0 w-100 h-100 bg-body bg-opacity-50 justify-content-center pt-20 z-index-1"
            style="display: none;">
            <span class="spinner-border text-primary"></span>
        </div>

        @if ($expedientes->isEmpty())
            <x-tramite.vacio :icono="$filtrando ? 'search' : 'folder'">
                {{ $filtrando ? 'No hay expedientes con esa búsqueda.' : $vacio }}
                @if ($filtrando)
                    <a href="#" wire:click.prevent="limpiar" class="fw-bold d-block mt-2">Quitar filtros</a>
                @endif
            </x-tramite.vacio>
        @else
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla">
                    <thead>
                        <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                            <th class="min-w-150px">Expediente</th>
                            <th class="min-w-200px">Estudiante</th>
                            <th class="min-w-125px">Estado</th>
                            @if ($conEspera)
                                <th class="min-w-100px" title="Días hábiles en el paso actual">En espera</th>
                            @endif
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="fw-semibold text-gray-600">
                        @foreach ($expedientes as $expediente)
                            @php($siguiente = $paso($expediente))
                            <tr wire:key="expediente-{{ $expediente->id_tramite_expediente }}">
                                <td data-label="Expediente">
                                    <div class="d-flex flex-column">
                                        <span class="text-gray-900 fw-bold">{{ $expediente->codigo }}</span>
                                        <span class="text-gray-700 fs-7">{{ $expediente->tipo->nombre }}</span>
                                        <span class="text-muted fs-8" title="{{ $expediente->created_at->format('d/m/Y H:i') }}">
                                            {{ $expediente->created_at->format('d/m/Y') }} · {{ $expediente->created_at->diffForHumans() }}</span>
                                    </div>
                                </td>
                                <td data-label="Estudiante">
                                    <div class="d-flex flex-column">
                                        <span class="text-gray-800">{{ \App\Services\Tramite\Texto::titulo($expediente->persona->nombre_completo) }}</span>
                                        <span class="text-muted fs-7">{{ $expediente->persona->numero_documento }} · {{ $expediente->nombrePrograma() }}</span>
                                    </div>
                                </td>
                                <td data-label="Estado">
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <x-tramite.estado :estado="$expediente->estado" />
                                        @unless ($expediente->estado->esFinal())
                                            <span class="text-muted fs-7">{{ $expediente->enManosDe() }}</span>
                                        @endunless
                                    </div>
                                </td>
                                @if ($conEspera)
                                    <td data-label="En espera"><x-tramite.espera :espera="$expediente->espera()" /></td>
                                @endif
                                <td class="acciones text-end">
                                    <a href="{{ route('tramite.personal.expediente', [$expediente, 'desde' => $seccion]) }}"
                                        class="btn btn-sm {{ $siguiente[2] ?? 'btn-light btn-active-light-primary' }} fw-semibold d-inline-flex align-items-center gap-2 text-nowrap">
                                        <x-tramite.icon :name="$siguiente[1] ?? 'eye'" />{{ $siguiente[0] ?? 'Ver' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-tramite.paginacion :paginador="$expedientes" nombre="expedientes" />
        @endif
    </div>
</div>
