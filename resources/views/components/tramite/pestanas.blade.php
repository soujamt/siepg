{{--
    Pestañas de una bandeja con su contador.
    Uso: <x-tramite.pestanas :pestanas="['pendientes' => ['Pendientes', 3], ...]" :actual="$pestana" accion="pestana" />
    Al elegir una, llama a la acción de Livewire indicada con su clave.
--}}
@props(['pestanas', 'actual', 'accion' => 'pestana'])
<ul class="nav nav-stretch nav-line-tabs nav-line-tabs-2x border-transparent fs-6 fw-bold flex-nowrap overflow-x-auto tramite-pestanas" role="tablist">
    @foreach ($pestanas as $clave => [$texto, $cantidad])
        <li class="nav-item" role="presentation">
            <a href="#" role="tab" aria-selected="{{ $clave === $actual ? 'true' : 'false' }}"
                wire:click.prevent="{{ $accion }}('{{ $clave }}')"
                class="nav-link text-active-primary text-nowrap pb-4 {{ $clave === $actual ? 'active' : '' }}">
                {{ $texto }}
                <span class="badge badge-circle {{ $clave === $actual ? 'badge-light-primary' : 'badge-light' }} fw-bold ms-2">{{ $cantidad }}</span>
            </a>
        </li>
    @endforeach
</ul>
