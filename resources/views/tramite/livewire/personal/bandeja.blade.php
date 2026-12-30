{{--
    Los expedientes del personal, en pestañas (App\Http\Livewire\Tramite\Personal\Bandeja). La pestaña, el buscador y la página
    van en la dirección, así «Volver» desde un expediente regresa a la misma vista. Al cambiar de pestaña, el menú la sigue
    (tramite-menu.js).
--}}
<x-tramite.pagina :titulo="$titulo" :descripcion="$descripcion">
    @unless ($primeraVez)
        <x-slot name="banda">
            <x-tramite.pestanas :pestanas="$pestanas" :actual="$pestana" :etiqueta="$titulo" />
        </x-slot>
    @endunless

    @if ($primeraVez)
        <x-tramite.mensaje icono="folder" titulo="Todavía no hay ninguna solicitud"
            texto="Cuando un estudiante pida su primera constancia, aparecerá aquí con la oficina que la tiene." />
    @else
        <div class="card">
            <div class="card-body pt-6 position-relative">
                <div class="tramite-capa-carga" wire:loading.delay.flex wire:target="pestana, tipo, limpiar, gotoPage, nextPage, previousPage, porPagina" style="display: none;">
                    <span class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando…</span></span>
                </div>
                @if ($seccion === 'expedientes')
                    <div class="tramite-filtros mb-4">
                        <x-tramite.buscador wire:model.debounce.400ms="buscar" etiqueta="Buscar un expediente por código, DNI o nombre" placeholder="Código, DNI o nombre" />
                        <x-tramite.select wire:model="tipo" vacio="Todas las constancias" class="tipo" aria-label="Tipo de constancia">
                            @foreach ($tipos as $una)
                                <option value="{{ $una->id_tramite_tipo }}">{{ $una->nombre }}</option>
                            @endforeach
                        </x-tramite.select>
                    </div>
                @endif
                <div class="tramite-cola" id="tramite-cola" role="tabpanel" aria-labelledby="pestana-{{ $pestana }}" wire:key="cola-{{ $pestana }}">
                    @if ($expedientes->isEmpty() && $filtrando)
                        <x-tramite.vacio titulo="Ningún expediente coincide" texto="Prueba con el código, el DNI o un solo apellido." :icono="false">
                            <button type="button" class="btn btn-sm btn-light mt-4" wire:click="limpiar"><x-tramite.icon name="x" />Quitar los filtros</button>
                        </x-tramite.vacio>
                    @elseif ($expedientes->isEmpty())
                        @if ($alDia)
                            <x-tramite.vacio al-dia titulo="Estás al día" texto="No te queda ningún expediente por atender. Cuando llegue otro, aparecerá aquí y en el menú." />
                        @else
                            <x-tramite.vacio :titulo="$nada[0]" :texto="$nada[1]" :icono="$seccion === 'expedientes' ? null : 'circle-check'" />
                        @endif
                    @elseif ($pestana === 'anulados')
                        <x-tramite.expediente.anulados :expedientes="$expedientes" />
                    @elseif ($seccion === 'expedientes')
                        <x-tramite.expediente.lista :expedientes="$expedientes" />
                    @else
                        <p class="text-gray-700 fs-6 mb-5">{{ $sobre[0] }}</p>
                        <x-tramite.expediente.tabla :expedientes="$expedientes" :desde="$seccion" :nombre="$pestanas[$pestana]['texto']" :columnas="[$sobre[1], $sobre[2]]"
                            :fecha="$fecha" :hacer="$hacer" />
                    @endif
                    @if ($expedientes->isNotEmpty())
                        <x-tramite.paginacion :paginador="$expedientes" nombre="expedientes" />
                    @endif
                </div>
            </div>
        </div>
    @endif
</x-tramite.pagina>
