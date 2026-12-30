{{-- Su constancia ya está firmada: el número, dónde recogerla y qué llevar. --}}
@extends('tramite.correos.layout')
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Identidad;

    $numero = $expediente->constancia?->numero;
@endphp

@section('resumen', ($numero ? "Es la N° {$numero}. " : '') . 'Recógela en Secretaría Académica con ' . Identidad::tu($expediente->persona) . '.')

@section('contenido')
    <x-tramite.correo.parrafo>El director ya firmó la constancia de tu expediente <span style="white-space:nowrap;">{{ $expediente->codigo }}</span>. Puedes venir a recogerla.</x-tramite.correo.parrafo>

    <x-tramite.correo.recuadro tono="exito" titulo="Para recogerla">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
            @if ($numero)
                <x-tramite.correo.dato nombre="Número">N° {{ $numero }}</x-tramite.correo.dato>
            @endif
            <x-tramite.correo.dato nombre="Dónde">{{ $firma }} de la Escuela de Posgrado<br><span style="color:#252F4A;">{{ Contacto::DIRECCION }}</span></x-tramite.correo.dato>
            <x-tramite.correo.dato nombre="Qué llevar">{{ ucfirst(Identidad::tu($expediente->persona)) }}</x-tramite.correo.dato>
        </table>
    </x-tramite.correo.recuadro>

    <x-tramite.correo.parrafo>Si no puedes venir, puede recogerla otra persona con su DNI: anotaremos a quién se la entregamos.</x-tramite.correo.parrafo>

    <x-tramite.correo.boton :href="$enlace">Ver mi trámite</x-tramite.correo.boton>
@endsection
