{{-- Mis trámites: expedientes del estudiante y avisos de lo que espera de él. --}}
@extends('tramite.layouts.estudiante')

@php
    use App\Enums\Tramite\EstadoExpediente;
    $menuActivo = 'tramites';
    $observados = $expedientes->where('estado', EstadoExpediente::Observado);
    $listos = $expedientes->where('estado', EstadoExpediente::Listo);
@endphp

@section('title', 'Mis trámites')
@section('titulo', 'Mis trámites')

@section('acciones')
    <a href="{{ route('tramite.estudiante.nueva') }}" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="file-added" class="fs-4 p-0" />Nueva solicitud
    </a>
@endsection

@section('content')
    <p class="text-gray-600 fs-6 mb-6">Pide constancias y sigue su avance sin ir a Secretaría.</p>

    @if ($observados->isNotEmpty() || $listos->isNotEmpty())
        <div class="notice d-flex gap-4 bg-light-primary rounded border-primary border border-dashed p-5 mb-5">
            <x-tramite.icon name="notification-on" class="fs-2tx text-primary" />
            <div class="d-flex flex-column gap-1 fs-6 text-gray-700">
                @foreach ($observados as $expediente)
                    <div>
                        Tu expediente <span class="fw-bold">{{ $expediente->codigo }}</span> tiene una observación por corregir.
                        <a href="{{ route('tramite.estudiante.expediente', $expediente) }}" class="fw-bold">Corregir</a>
                    </div>
                @endforeach
                @foreach ($listos as $expediente)
                    <div>
                        Tu {{ mb_strtolower($expediente->tipo->nombre) }} N° {{ $expediente->constancia?->numero }} está lista.
                        Recógela en Secretaría Académica de la Escuela de Posgrado.
                        <a href="{{ route('tramite.estudiante.expediente', $expediente) }}" class="fw-bold">Ver expediente</a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card card-flush">
        <div class="card-body pt-6">
            @if ($expedientes->isEmpty())
                <x-tramite.vacio icono="file-added">
                    Aún no has pedido ninguna constancia.
                    <a href="{{ route('tramite.estudiante.nueva') }}" class="fw-bold d-block mt-2">Hacer mi primera solicitud</a>
                </x-tramite.vacio>
            @else
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla">
                        <thead>
                            <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                <th>Expediente</th>
                                <th>Constancia</th>
                                <th>Registrado</th>
                                <th>Estado</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="fw-semibold text-gray-600">
                            @foreach ($expedientes as $expediente)
                                @php($corregir = $expediente->estado === EstadoExpediente::Observado)
                                <tr>
                                    <td data-label="Expediente"><span class="text-gray-900 fw-bold">{{ $expediente->codigo }}</span></td>
                                    <td data-label="Constancia">
                                        <div class="d-flex align-items-center gap-2">
                                            <x-tramite.icon name="document" class="fs-3 text-primary" />
                                            <span>{{ $expediente->tipo->nombre }}</span>
                                        </div>
                                    </td>
                                    <td data-label="Registrado" class="text-nowrap">{{ $expediente->created_at->format('d/m/Y') }}</td>
                                    <td data-label="Estado"><x-tramite.estado :estado="$expediente->estado" /></td>
                                    <td class="acciones text-end">
                                        <a href="{{ route('tramite.estudiante.expediente', $expediente) }}"
                                            class="btn btn-sm {{ $corregir ? 'btn-light-danger' : 'btn-light btn-active-light-primary' }} fw-semibold d-inline-flex align-items-center gap-1">
                                            <x-tramite.icon :name="$corregir ? 'file-up' : 'eye'" class="fs-4" />{{ $corregir ? 'Corregir' : 'Ver' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
