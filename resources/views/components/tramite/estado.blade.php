{{--
    El estado de un expediente o de una revisión (EstadoExpediente, EstadoEvaluacion), con su ícono.
    Uso: <x-tramite.estado :estado="$expediente->estado" />  ·  texto: otro para el mismo estado (lo que lee el estudiante)
--}}
@props(['estado', 'texto' => null])
<x-tramite.badge :tono="$estado->color()" :icono="$estado->icono()" {{ $attributes }}>{{ $texto ?? $estado->etiqueta() }}</x-tramite.badge>
