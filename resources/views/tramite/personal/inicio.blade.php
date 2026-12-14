{{--
    Inicio del personal (PersonalController::inicio): una tarjeta por cola de trabajo, los expedientes que llevan
    más tiempo en su paso y lo último que pasó. Cada tarjeta abre su pestaña en la bandeja.
--}}
@extends('tramite.layouts.personal')

@php
    use App\Services\Tramite\Espera;
    $menuActivo = 'inicio';
@endphp

@section('title', 'Inicio')
@section('titulo', $area ? "Inicio de {$area}" : 'Inicio')
@section('descripcion', ($saludo ? "Hola, {$saludo}. " : '') . ($conColas
    ? 'Esto es lo que espera un paso tuyo. Cada tarjeta abre su bandeja.'
    : 'Así están los expedientes del trámite documentario.'))

@section('content')
    {{-- Cada tarjeta lleva el color de su cola (gris si está vacía). Se reparten la fila; si son menos de tres
         (quien solo evalúa tiene una o dos), no se estiran --}}
    @php($columna = count($tarjetas) >= 3 ? 'col-6 col-xl' : 'col-sm-6 col-xl-4')
    <div class="row g-4 g-lg-5 mb-5">
        @foreach ($tarjetas as $tarjeta)
            @php($conExpedientes = $tarjeta['cantidad'] > 0)
            <div class="{{ $columna }}">
                <a href="{{ $tarjeta['url'] }}" class="card card-flush h-100 tramite-cola {{ $conExpedientes ? $tarjeta['tono'] : 'tono-gris' }}">
                    <div class="card-body d-flex flex-column p-5 p-lg-6">
                        <div class="d-flex align-items-center justify-content-between mb-4 mb-lg-5">
                            <span class="tramite-simbolo"><x-tramite.icon :name="$tarjeta['icono']" /></span>
                            <x-tramite.icon name="chevron-right" class="fs-2 text-gray-500 tramite-cola-flecha" />
                        </div>
                        <span class="fs-2hx fw-bold lh-1 {{ $conExpedientes ? 'text-gray-900' : 'text-gray-700' }}">{{ $tarjeta['cantidad'] }}</span>
                        <span class="fs-5 fw-bold text-gray-900 mt-2">{{ $tarjeta['texto'] }}</span>
                        <span class="fs-7 tramite-sub">{{ $tarjeta['descripcion'] }}</span>
                        @if ($tarjeta['pie'] === 'antiguo')
                            <div class="mt-auto pt-4 fs-7 fw-semibold">
                                @if ($tarjeta['antiguo'])
                                    <span class="tramite-sub me-1">El más antiguo:</span>
                                    <x-tramite.espera :espera="$tarjeta['antiguo']" />
                                @else
                                    <span class="tramite-sub d-inline-flex align-items-center gap-1">
                                        <x-tramite.icon name="check-circle" class="text-success" />Al día
                                    </span>
                                @endif
                            </div>
                        @elseif ($tarjeta['pie'])
                            <div class="mt-auto pt-4 fs-7 fw-semibold tramite-sub">{{ $tarjeta['pie'] }}</div>
                        @endif
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <x-tramite.tarjeta :titulo="$conColas ? 'Te esperan' : 'Llevan más tiempo esperando'" icono="clock" tono="tono-ambar"
        :subtitulo="'Ordenados por tiempo de espera · días hábiles: ámbar desde ' . Espera::ALERTA . ' y rojo desde ' . Espera::DEMORA">
        @if ($esperando->isEmpty())
            <x-tramite.vacio icono="check-circle">
                {{ $conColas ? 'Estás al día: ningún expediente espera un paso tuyo.' : 'No hay expedientes en trámite.' }}
            </x-tramite.vacio>
        @else
            <x-tramite.expediente.tabla :expedientes="$esperando" desde="inicio" />
        @endif
    </x-tramite.tarjeta>

    <x-tramite.tarjeta titulo="Actividad reciente" subtitulo="Lo último que pasó en los expedientes que ves" icono="history" tono="tono-gris">
        @forelse ($actividad as $movimiento)
            <x-tramite.movimiento :movimiento="$movimiento"
                :enlace="route('tramite.personal.expediente', [$movimiento->expediente, 'desde' => 'inicio'])" />
        @empty
            <x-tramite.vacio icono="history">Aún no hay movimientos.</x-tramite.vacio>
        @endforelse
    </x-tramite.tarjeta>
@endsection
