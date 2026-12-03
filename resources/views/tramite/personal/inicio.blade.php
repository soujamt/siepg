{{--
    Inicio del personal (PersonalController::inicio): una tarjeta por cola de trabajo, los expedientes que llevan
    más tiempo en su paso y lo último que pasó. Cada tarjeta abre su pestaña en la bandeja.
--}}
@extends('tramite.layouts.personal')

@php
    use App\Services\Tramite\Espera;
    use App\Services\Tramite\Texto;
    $menuActivo = 'inicio';
@endphp

@section('title', 'Inicio')
@section('titulo', $saludo ? "Hola, {$saludo}" : 'Inicio')
@section('descripcion', $conColas
    ? 'Esto es lo que espera un paso tuyo. Cada tarjeta abre su bandeja.'
    : 'Así están los expedientes del trámite documentario.')

@section('content')
    {{-- Las tarjetas se reparten la fila; si son menos de tres (quien solo evalúa tiene una), no se estiran --}}
    @php($columna = count($tarjetas) >= 3 ? 'col-6 col-xl' : 'col-sm-6 col-xl-4')
    <div class="row g-4 g-lg-5 mb-5">
        @foreach ($tarjetas as $tarjeta)
            @php($conExpedientes = $tarjeta['cantidad'] > 0)
            <div class="{{ $columna }}">
                <a href="{{ $tarjeta['url'] }}" class="card card-flush h-100 tramite-cola">
                    <div class="card-body d-flex flex-column p-5 p-lg-6">
                        <div class="d-flex align-items-center justify-content-between mb-4 mb-lg-5">
                            <span class="symbol symbol-45px">
                                <span class="symbol-label {{ $conExpedientes ? 'bg-light-primary' : 'bg-light' }}">
                                    <x-tramite.icon :name="$tarjeta['icono']" class="fs-2 {{ $conExpedientes ? 'text-primary' : 'text-gray-500' }}" />
                                </span>
                            </span>
                            <x-tramite.icon name="chevron-right" class="fs-2 text-gray-400 tramite-cola-flecha" />
                        </div>
                        <span class="fs-2hx fw-bold lh-1 {{ $conExpedientes ? 'text-gray-900' : 'text-gray-400' }}">{{ $tarjeta['cantidad'] }}</span>
                        <span class="fs-6 fw-semibold text-gray-700 mt-2">{{ $tarjeta['texto'] }}</span>
                        @if ($tarjeta['abiertos'])
                            <div class="mt-auto pt-4 fs-7 fw-semibold">
                                @if ($tarjeta['antiguo'])
                                    <span class="text-gray-600 me-1">El más antiguo:</span>
                                    <x-tramite.espera :espera="$tarjeta['antiguo']" />
                                @else
                                    <span class="text-gray-600 d-inline-flex align-items-center gap-1">
                                        <x-tramite.icon name="check-circle" class="text-success" />Al día
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="row g-5">
        <div class="col-xl-7">
            <x-tramite.tarjeta titulo="Llevan más tiempo esperando"
                :subtitulo="'Días hábiles en su paso actual: ámbar desde ' . Espera::ALERTA . ' y rojo desde ' . Espera::DEMORA">
                @if ($esperando->isEmpty())
                    <x-tramite.vacio icono="check-circle">
                        {{ $conColas ? 'Estás al día: ningún expediente espera un paso tuyo.' : 'No hay expedientes en trámite.' }}
                    </x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla">
                            <thead>
                                <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                    <th class="min-w-150px">Expediente</th>
                                    <th class="min-w-125px">Estado</th>
                                    <th class="min-w-90px">En espera</th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-600">
                                @foreach ($esperando as $expediente)
                                    <tr>
                                        <td data-label="Expediente">
                                            <div class="d-flex flex-column">
                                                <span class="text-gray-900 fw-bold">{{ $expediente->codigo }}</span>
                                                <span class="text-gray-700 fs-7">{{ Texto::titulo($expediente->persona->nombre_completo) }}</span>
                                                <span class="text-muted fs-8">{{ $expediente->tipo->nombre }}</span>
                                            </div>
                                        </td>
                                        <td data-label="Estado">
                                            <div class="d-flex flex-column align-items-start gap-1">
                                                <x-tramite.estado :estado="$expediente->estado" />
                                                <span class="text-muted fs-7">{{ $expediente->enManosDe() }}</span>
                                            </div>
                                        </td>
                                        <td data-label="En espera"><x-tramite.espera :espera="$expediente->espera()" /></td>
                                        <td class="acciones text-end">
                                            <a href="{{ route('tramite.personal.expediente', [$expediente, 'desde' => 'inicio']) }}"
                                                class="btn btn-sm btn-light btn-active-light-primary fw-semibold d-inline-flex align-items-center gap-2 text-nowrap">
                                                <x-tramite.icon name="eye" />Ver
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-tramite.tarjeta>
        </div>

        <div class="col-xl-5">
            <x-tramite.tarjeta titulo="Actividad reciente" subtitulo="Lo último que pasó en los expedientes que ves">
                @forelse ($actividad as $movimiento)
                    <x-tramite.movimiento :movimiento="$movimiento"
                        :enlace="route('tramite.personal.expediente', [$movimiento->expediente, 'desde' => 'inicio'])" />
                @empty
                    <x-tramite.vacio icono="history">Aún no hay movimientos.</x-tramite.vacio>
                @endforelse
            </x-tramite.tarjeta>
        </div>
    </div>
@endsection
