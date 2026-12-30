{{--
    Mis trámites (App\Http\Livewire\Tramite\Estudiante\MisTramites): arriba, lo que espera al estudiante, con su siguiente paso; debajo,
    todas sus solicitudes. La primera vez, la bienvenida o, si no puede pedir ninguna, por qué.
--}}
@if ($primeraVez && ($tipos->isEmpty() || ! $estudio))
    <x-tramite.pagina titulo="Mis trámites">
        @include('tramite.livewire.estudiante.cuenta-lista')
        @include('tramite.livewire.estudiante.no-puede', ['porque' => $estudio ? 'sin-constancias' : 'no-admitido'])
    </x-tramite.pagina>
@elseif ($primeraVez)
    @include('tramite.livewire.estudiante.bienvenida')
@else
    <x-tramite.pagina titulo="Mis trámites" descripcion="Sigue tus constancias y lo que falta para cada una.">
        <x-slot name="acciones">
            {{-- Si algo le espera, lo que toca es eso --}}
            <x-tramite.enlace :href="route('tramite.estudiante.nueva')" icono="plus" :color="$esperan->isEmpty() ? 'primary' : 'light-primary'">Nueva solicitud</x-tramite.enlace>
        </x-slot>

        @if ($resultado || $esperan->isNotEmpty())
            <div class="tramite-esperan" wire:key="esperan">
                @if ($resultado)
                    <x-tramite.alerta :tono="$resultado->tono" :titulo="$resultado->titulo" :texto="$resultado->texto" reciente id="resultado" wire:key="resultado" />
                @endif
                @foreach ($esperan as $expediente)
                    @include('tramite.livewire.estudiante.espera', ['expediente' => $expediente, 'sola' => $esperan->count() === 1 && ! $resultado])
                @endforeach
            </div>
        @endif

        <x-tramite.tarjeta titulo="Tus solicitudes" nota="Te escribimos si hay algo que corregir y cuando esté lista" cuerpo="pt-2">
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla apilar-xl" aria-label="Tus solicitudes">
                    <thead>
                        <tr class="text-start gs-0">
                            <th class="min-w-175px">Constancia</th>
                            <th>Pedida</th>
                            <th class="min-w-200px">Avance</th>
                            <th>Estado</th>
                            <th class="text-end"><span class="visually-hidden">Acción</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expedientes as $expediente)
                            @include('tramite.livewire.estudiante.solicitud', ['expediente' => $expediente])
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($expedientes->total() > \App\Services\Tramite\Paginacion::POR_DEFECTO)
                <x-tramite.paginacion :paginador="$expedientes" nombre="solicitudes" />
            @endif
        </x-tramite.tarjeta>
    </x-tramite.pagina>
@endif
