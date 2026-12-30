{{--
    La primera columna de una lista de expedientes: el código, de quién es y, debajo, su programa (o lo que se le dé).
    Uso: <x-tramite.expediente.quien :expediente="$expediente" :href="$url" />
--}}
@props(['expediente', 'href'])
<td class="principal"><a href="{{ $href }}" class="codigo text-hover-primary">{{ $expediente->codigo }}</a>
    <div class="text-gray-800 fw-semibold mt-1">{{ $expediente->nombreEstudiante() }}</div>
    <div class="text-muted fs-7">{{ $slot->isEmpty() ? $expediente->nombrePrograma() : $slot }}</div></td>
