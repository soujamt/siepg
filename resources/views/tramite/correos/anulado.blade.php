{{--
    Se anuló su solicitud: por qué, qué pasa con su pago y a quién escribir si no está de acuerdo. Sirve para cualquier motivo, por eso no
    dice que no tiene que hacer nada: si salió con un error, tiene que pedirla de nuevo.
--}}
@extends('tramite.correos.layout')
@php
    use App\Services\Tramite\Contacto;
@endphp

@section('resumen', "Tu pago de {$monto} quedó libre.")

@section('contenido')
    <x-tramite.correo.parrafo>Tu expediente <span style="white-space:nowrap;">{{ $expediente->codigo }}</span> se cerró y ya no sigue su trámite.</x-tramite.correo.parrafo>

    <x-tramite.correo.recuadro titulo="El motivo">
        <x-tramite.correo.cita :texto="$motivo" />
    </x-tramite.correo.recuadro>

    <x-tramite.correo.parrafo><b style="font-weight:600;color:#071437;">Tu pago de {{ $monto }} quedó libre.</b> Si todavía necesitas tu {{ $constancia }}, pídela de nuevo: no pagas otra vez.</x-tramite.correo.parrafo>

    <x-tramite.correo.boton :href="$enlace">Ver mi trámite</x-tramite.correo.boton>

    <x-tramite.correo.parrafo>¿Fue un error o tienes dudas? Escribe a <x-tramite.correo.enlace :correo="Contacto::MESA_DE_PARTES" />.</x-tramite.correo.parrafo>
@endsection
