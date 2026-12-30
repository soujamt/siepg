{{-- La constancia, en otra pestaña y lista para imprimir. Usa $expediente y $color. --}}
@if ($expediente->constancia && Gate::allows('imprimir', $expediente->constancia))
    <x-tramite.enlace :href="route('tramite.personal.constancia.pdf', $expediente->constancia)" icono="printer" :color="$color" target="_blank" rel="noopener">Ver e imprimir la constancia</x-tramite.enlace>
@endif
