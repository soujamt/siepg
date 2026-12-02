{{-- Muestra del layout del estudiante con datos de ejemplo. Solo se usa en local (/tramite/preview/estudiante). --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'tramites';
    $tramiteNotificaciones = 1;
    $tramiteUsuario = ['nombre' => 'Estudiante Ejemplo', 'detalle' => 'Maestría en Gestión Pública', 'salir' => '#'];
    $breadcrumb = ['Trámites' => '#', 'Mis trámites' => null];

    $pasos = ['Solicitud', 'Recepción', 'Evaluación', 'Emitida'];
    $tramites = [
        [
            'codigo' => 'EXP-2026-000124',
            'tipo' => 'Constancia de egresado',
            'fecha' => '02/12/2026',
            'paso' => 1,
            'estado' => ['Por recibir', 'warning'],
            'nota' => null,
        ],
        [
            'codigo' => 'EXP-2026-000119',
            'tipo' => 'Constancia de estudios',
            'fecha' => '01/12/2026',
            'paso' => 2,
            'estado' => ['Observado', 'danger'],
            'nota' => 'Coordinación: el récord académico adjunto no corresponde al semestre 2026-I. Adjunta el récord actualizado.',
        ],
        [
            'codigo' => 'EXP-2026-000098',
            'tipo' => 'Constancia de matrícula',
            'fecha' => '18/11/2026',
            'paso' => 4,
            'estado' => ['Emitida', 'success'],
            'nota' => null,
        ],
    ];
@endphp

@section('title', 'Mis trámites')
@section('titulo', 'Mis trámites')

@section('acciones')
    <a href="#" class="btn btn-sm btn-flex btn-primary fw-bold">
        <x-tramite.icon name="file-added" class="fs-5 me-1" />Nueva solicitud
    </a>
@endsection

@section('content')
    <div class="card card-flush mb-5 mb-xl-8 bg-light-primary border-0">
        <div class="card-body d-flex flex-column flex-md-row align-items-md-center py-8 gap-5">
            <div class="flex-grow-1">
                <h3 class="fs-2 fw-bold text-gray-900 mb-2">¿Necesitas una constancia?</h3>
                <p class="fs-6 text-gray-700 mb-0">Registra tu pago en la plataforma, adjunta tu solicitud simple y tu
                    récord académico, y sigue el avance de tu expediente desde aquí.</p>
            </div>
            <img src="{{ asset('assets-tramite/media/illustrations/5.png') }}" class="h-125px d-none d-md-block"
                alt="" />
        </div>
    </div>

    <div class="row g-5 g-xl-8">
        @foreach ($tramites as $t)
            <div class="col-12 col-xl-4">
                <div class="card card-flush h-100">
                    <div class="card-header pt-6">
                        <div class="card-title d-flex flex-column">
                            <span class="fs-6 fw-bold text-gray-900">{{ $t['tipo'] }}</span>
                            <span class="text-muted fs-7 fw-semibold">{{ $t['codigo'] }} · {{ $t['fecha'] }}</span>
                        </div>
                        <div class="card-toolbar">
                            <span
                                class="badge badge-light-{{ $t['estado'][1] }} fw-bold">{{ $t['estado'][0] }}</span>
                        </div>
                    </div>
                    <div class="card-body pt-4 d-flex flex-column">
                        <div class="d-flex justify-content-between mb-5">
                            @foreach ($pasos as $i => $paso)
                                @php($hecho = $i + 1 <= $t['paso'])
                                <div class="d-flex flex-column align-items-center text-center" style="width:25%">
                                    <x-tramite.icon :name="$hecho ? 'check-circle' : 'time'"
                                        class="fs-2x {{ $hecho ? 'text-success' : 'text-gray-400' }}" />
                                    <span
                                        class="fs-8 fw-semibold mt-1 {{ $hecho ? 'text-gray-800' : 'text-gray-500' }}">{{ $paso }}</span>
                                </div>
                            @endforeach
                        </div>
                        @if ($t['nota'])
                            <div class="notice d-flex bg-light-danger rounded border-danger border border-dashed p-4 mb-5">
                                <x-tramite.icon name="information" class="fs-2tx text-danger me-3" />
                                <div class="fs-7 text-gray-700">{{ $t['nota'] }}</div>
                            </div>
                        @endif
                        <div class="mt-auto d-flex gap-2">
                            <a href="#" class="btn btn-sm btn-light btn-active-light-primary btn-flex flex-grow-1 flex-center">
                                <x-tramite.icon name="eye" class="fs-5 me-1" />Ver detalle
                            </a>
                            @if ($t['estado'][0] === 'Observado')
                                <a href="#" class="btn btn-sm btn-danger btn-flex flex-grow-1 flex-center">
                                    <x-tramite.icon name="file-up" class="fs-5 me-1" />Subsanar
                                </a>
                            @elseif ($t['estado'][0] === 'Emitida')
                                <a href="#" class="btn btn-sm btn-success btn-flex flex-grow-1 flex-center">
                                    <x-tramite.icon name="file-down" class="fs-5 me-1" />Descargar
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
