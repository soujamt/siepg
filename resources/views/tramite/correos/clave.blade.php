{{-- El enlace para crear otra contraseña. Quien no lo pidió no tiene que hacer nada. --}}
@extends('tramite.correos.layout')

@section('resumen', 'El enlace sirve durante 1 hora y se usa una sola vez.')

@section('contenido')
    <x-tramite.correo.parrafo>Nos dijiste que olvidaste la contraseña con la que ingresas a la Plataforma del Estudiante. Con este botón eliges otra.</x-tramite.correo.parrafo>

    <x-tramite.correo.boton :href="$enlace">Crear mi contraseña</x-tramite.correo.boton>

    <x-tramite.correo.parrafo>Sirve durante 1 hora y se usa una sola vez.</x-tramite.correo.parrafo>

    <x-tramite.correo.parrafo>¿No fuiste tú? No hagas nada: tu contraseña sigue siendo la misma.</x-tramite.correo.parrafo>
@endsection
