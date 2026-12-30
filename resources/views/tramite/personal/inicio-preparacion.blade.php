{{--
    Inicio de Administración antes de la primera solicitud (App\Services\Tramite\Preparacion): lo que falta para abrir el trámite,
    con el lugar donde se hace cada cosa, y quién atenderá cada paso.
--}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'inicio';
    $migaActual = 'Inicio';
    $cuantas = [1 => 'una', 'dos', 'tres', 'cuatro'];
@endphp

@section('title', 'Inicio')
@section('titulo', $saludo)
@section('descripcion', 'El trámite todavía no se abre: ' . ($faltan === 1 ? 'falta una cosa.' : "faltan {$cuantas[$faltan]} cosas."))

@section('content')
    <x-tramite.tarjeta titulo="Para abrir el trámite" sub="Con estas {{ $cuantas[count($cosas)] }} cosas, los estudiantes ya pueden pedir sus constancias." cuerpo="pt-4" class="mb-6 mb-xl-8">
        <div class="tramite-cuenta mb-3" role="status">
            <div class="tramite-segmentos" aria-hidden="true">@foreach ($cosas as $cosa)<span @class(['hecho' => $loop->iteration <= $listas])></span>@endforeach</div>
            <span><b>{{ $listas }} de {{ count($cosas) }} {{ $listas === 1 ? 'lista' : 'listas' }}</b></span>
        </div>
        <ol class="tramite-abrir">
            @foreach ($cosas as $cosa)
                <li class="{{ $cosa['lista'] ? 'listo' : 'falta' }}">
                    <span class="marca" aria-hidden="true">@if ($cosa['lista'])<x-tramite.icon name="check" />@else{{ $loop->iteration }}@endif</span>
                    <div class="que"><div class="nombre">{{ $cosa['titulo'] }}@if ($cosa['lista'])<span class="visually-hidden"> (listo)</span>@endif</div>
                        <div class="detalle">{{ $cosa['detalle'] }}</div></div>
                    @if ($cosa['boton'])
                        {{-- Lo primero que falta es lo que toca hacer ahora --}}
                        @php([$texto, $icono, $url] = $cosa['boton'])
                        <x-tramite.enlace :href="$url" tamano="sm" :icono="$icono" :color="$loop->index === collect($cosas)->search(fn (array $c) => ! $c['lista']) ? 'primary' : 'light'">{{ $texto }}</x-tramite.enlace>
                    @endif
                </li>
            @endforeach
        </ol>
        <p class="tramite-nota-pie">Lo demás puede esperar: la firma de los responsables es opcional (sin ella, firman a mano) y la numeración
            @if ($empieza)
                empieza en la constancia <span class="text-nowrap">{{ $siguiente }}</span>: si llevaban otra en Word, cámbiala en «Personal por área».
            @else
                continúa la que llevaban en Word, desde la constancia <span class="text-nowrap">{{ $siguiente }}</span>.
            @endif
        </p>
    </x-tramite.tarjeta>

    <x-tramite.tarjeta titulo="Quién atenderá cada paso" sub="Después de abrirlo, aquí verás cuántos expedientes hay en cada uno." cuerpo="pt-4">
        <ol class="tramite-pasos reparto" style="--columnas: {{ count($pasos) }}">
            @foreach ($pasos as $paso)
                <x-tramite.reparto :clase="$paso['quien'] ? 'hay' : 'vacio'" :titulo="$paso['titulo']" :oficina="$paso['oficina']" :icono="$paso['icono']">
                    <div @class(['tramite-paso-nota', 'falta' => ! $paso['quien']])>@if ($paso['quien']){{ $paso['quien'] }}@else<x-tramite.icon name="alert-triangle" />Nadie todavía @endif</div>
                </x-tramite.reparto>
            @endforeach
        </ol>
    </x-tramite.tarjeta>
@endsection
