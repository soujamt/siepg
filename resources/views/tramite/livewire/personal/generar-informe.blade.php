{{-- Los botones de un formulario que genera un informe. Usa $claseInforme, $boton y, si no es el de siempre, $icono y $color. --}}
<x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
<x-tramite.boton color="light-primary" icono="eye" wire:click="vistaPrevia" cargando="Armando…">Vista previa</x-tramite.boton>
<x-tramite.boton-pregunta accion="enviar" revisa="comprobar" :icono="$icono ?? 'file-text'" :color="$color ?? 'primary'" cargando="Generando…"
    :pregunta="'¿Generar el ' . lcfirst($claseInforme->titulo()) . '?'" si="Sí, generar" data-principal>{{ $boton }}</x-tramite.boton-pregunta>
