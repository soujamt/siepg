{{--
    Pestañas de una bandeja con su contador.
    Uso: <x-tramite.pestanas :pestanas="['pendientes' => ['Pendientes', 3, 'tono-azul'], ...]" :actual="$pestana" :colas="['pendientes']" />
    Al elegir una, llama a la acción de Livewire indicada (accion, por defecto "pestana") con su clave.
    El contador va en el color de la pestaña (el tercer valor; sin él, azul las colas de trabajo pendiente y gris
    las demás) mientras tenga expedientes, y en gris si está vacía.
--}}
@props(['pestanas', 'actual', 'accion' => 'pestana', 'colas' => []])
<ul class="nav nav-stretch nav-line-tabs nav-line-tabs-2x border-transparent fs-6 fw-bold flex-nowrap overflow-x-auto tramite-pestanas" role="tablist">
    @foreach ($pestanas as $clave => $pestana)
        @php([$texto, $cantidad] = $pestana)
        @php($tono = $cantidad > 0 ? ($pestana[2] ?? (in_array($clave, $colas, true) ? 'tono-azul' : 'tono-gris')) : 'tono-gris')
        <li class="nav-item" role="presentation">
            <a href="#" role="tab" aria-selected="{{ $clave === $actual ? 'true' : 'false' }}"
                wire:click.prevent="{{ $accion }}('{{ $clave }}')"
                class="nav-link text-active-primary text-nowrap pb-4 d-inline-flex align-items-center gap-2 {{ $clave === $actual ? 'active' : '' }}">
                {{ $texto }}
                <span class="tramite-pestana-num {{ $tono }}">{{ $cantidad }}</span>
            </a>
        </li>
    @endforeach
</ul>
