{{--
    Las pestañas de una página, en su banda blanca. La que se ve va en la dirección, así se puede volver a ella.

    Uso, en un componente de Livewire:
      <x-slot name="banda"><x-tramite.pestanas etiqueta="Bandeja de Secretaría" :pestanas="$pestanas" :actual="$pestana" /></x-slot>

    pestanas: clave => ['texto', 'cantidad' (0: sin número), 'tuya' (true: espera a quien mira y va en su píldora)]
    accion: la de Livewire que la abre, con su clave. Se recorren con las flechas (tramite-teclado.js).
--}}
@props(['pestanas', 'actual', 'etiqueta', 'accion' => 'pestana'])
<div class="tramite-banda-pestanas">
    <ul class="nav nav-line-tabs nav-line-tabs-2x fs-6 fw-semibold flex-nowrap tramite-pestanas" role="tablist" aria-label="{{ $etiqueta }}">
        @foreach ($pestanas as $clave => $una)
            @php($abierta = $clave === $actual)
            <li class="nav-item" role="presentation" wire:key="pestana-de-{{ $clave }}">
                <a href="?pestana={{ $clave }}" id="pestana-{{ $clave }}" data-cola="{{ $clave }}" role="tab" aria-controls="tramite-cola"
                    aria-selected="{{ $abierta ? 'true' : 'false' }}" tabindex="{{ $abierta ? 0 : -1 }}"
                    wire:click.prevent="{{ $accion }}('{{ $clave }}')" @class(['nav-link text-active-primary py-5', 'active' => $abierta])>{{ $una['texto'] }}<span
                        @class(['badge', ($una['tuya'] ?? false) ? 'tramite-contador' : 'badge-light']) @if (! $una['cantidad']) hidden @endif>{{ $una['cantidad'] }}</span></a>
            </li>
        @endforeach
    </ul>
</div>
