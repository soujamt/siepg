{{--
    Bandeja del personal (App\Http\Livewire\Tramite\Personal\Bandeja). Las pestañas, el buscador y el filtro
    viven en la URL (?pestana=&buscar=&tipo=), así "Volver" desde el detalle regresa a la misma vista.
    Cada pestaña dice arriba qué tiene y qué hacer. Las filas son <x-tramite.expediente.fila>: el botón dice el paso que
    el usuario puede dar; si no le toca ninguno, "Ver". En entregados, anulados y todos, la espera pasa a ser el cierre.
--}}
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
        <p class="fs-6 tramite-sub mb-5">{{ $ayuda }}</p>
        @if ($seccion === 'expedientes')
            <div class="d-flex flex-wrap gap-2 mb-5" aria-label="Color de cada constancia">
                @foreach ($tipos as $tipoConstancia)
                    <span class="tramite-chip {{ $tipoConstancia->tono }}"><x-tramite.icon :name="$tipoConstancia->simbolo" />{{ $tipoConstancia->nombre }}</span>
                @endforeach
            </div>
        @endif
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
            <x-tramite.expediente.tabla :expedientes="$expedientes" :desde="$seccion"
                :espera="$conEspera ? 'En espera' : 'Espera / cierre'" />

            <x-tramite.paginacion :paginador="$expedientes" nombre="expedientes" />
        @endif
    </div>
</div>
