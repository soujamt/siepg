{{--
    La primera columna de las listas del inicio: de quién es y, debajo, su código y la constancia.
    Uso: <x-tramite.expediente.breve :expediente="$expediente" />
--}}
@props(['expediente'])
<td class="principal"><div class="fw-semibold text-gray-900">{{ $expediente->nombreEstudiante() }}</div>
    <div class="text-muted fs-7 cifra"><span class="text-nowrap">{{ $expediente->codigo }}</span> · {{ $expediente->tipo->corto }}</div></td>
