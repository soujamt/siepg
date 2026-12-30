{{--
    Las páginas del registro corto y de la contraseña olvidada (tramite/cuenta/*): el marco del ingreso de los estudiantes, con la columna
    un poco más ancha, y las piezas del módulo (los pasos, las opciones, los íconos).
--}}
@php($deTramite = fn (string $archivo) => asset("assets-tramite/{$archivo}") . '?v=' . filemtime(public_path("assets-tramite/{$archivo}")))
@extends('layouts.acceso', [
    'login' => 'estudiantes',
    'sistema' => 'Trámites y constancias',
    'que' => 'Pide tu constancia y sigue su avance, desde donde estés.',
    'ancho' => 'mw-450px',
    'clase' => 'registro',
    'rol' => 'estudiante',
])

@push('estilos')
    <link href="{{ $deTramite('css/registro.css') }}" rel="stylesheet" type="text/css" />
@endpush

@push('scripts')
    <script src="{{ $deTramite('js/tramite-registro.js') }}"></script>
@endpush
