{{--
    Botón de Livewire que primero pregunta ($confirmar, en tramite.js): para lo que manda el expediente a otra oficina, avisa al
    estudiante o no se puede deshacer.

    Uso:
      <x-tramite.boton-pregunta accion="aprobar" icono="circle-check" pregunta="¿Aprobar la revisión académica?"
          texto="Pasará a Contabilidad." si="Sí, aprobar">Aprobar</x-tramite.boton-pregunta>

    accion   el método que se llama al decir que sí
    revisa   en un formulario: el método que valida lo escrito y devuelve lo que dice la pregunta; si falta algo, no se pregunta
    peligro  no se puede deshacer: la pregunta va en rojo
    Lo demás (color, tamano, cargando), como en x-tramite.boton.
--}}
@props(['accion', 'pregunta', 'texto' => null, 'si', 'icono', 'revisa' => null, 'peligro' => false])
@php
    $opciones = \Illuminate\Support\Js::from(['titulo' => $pregunta, 'texto' => $texto, 'icono' => $icono, 'confirmar' => $si, 'peligro' => $peligro]);
    $clic = $revisa
        ? "\$wire.{$revisa}().then(dice => dice && \$confirmar(Object.assign({$opciones}, { texto: dice })).then(ok => ok && \$wire.{$accion}()))"
        : "\$confirmar({$opciones}).then(ok => ok && \$wire.{$accion}())";
    // Aparte: Blade no lee bien una llave dentro de los atributos de un componente
    $propios = ['x-data' => '{}', 'x-on:click' => $clic];
@endphp
<x-tramite.boton :icono="$icono" :target="$revisa ? $revisa . ', ' . $accion : $accion" {{ $attributes->merge($propios) }}>{{ $slot }}</x-tramite.boton>
