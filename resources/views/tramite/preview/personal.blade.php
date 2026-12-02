{{-- Muestra del layout del personal con datos de ejemplo. Solo se usa en local (/tramite/preview/personal). --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'bandeja';
    $bandejaPendientes = 3;
    $tramiteNotificaciones = 2;
    $tramiteUsuario = ['nombre' => 'Mesa de Partes', 'detalle' => 'Secretaría académica', 'salir' => '#'];
    $breadcrumb = ['Trámites' => '#', 'Bandeja de entrada' => null];

    $resumen = [
        ['Por recibir', 3, 'time', 'warning'],
        ['En evaluación', 5, 'questionnaire-tablet', 'primary'],
        ['Observados', 1, 'cross-circle', 'danger'],
        ['Listos para emitir', 2, 'check-circle', 'success'],
    ];
    $estados = [
        'recibir' => ['Por recibir', 'warning'],
        'evaluacion' => ['En evaluación', 'primary'],
        'observado' => ['Observado', 'danger'],
        'emitir' => ['Listo para emitir', 'success'],
    ];
    $expedientes = [
        ['EXP-2026-000124', 'Estudiante de ejemplo 1', 'Maestría en Gestión Pública', 'Constancia de egresado', '02/12/2026 10:15', 'recibir'],
        ['EXP-2026-000123', 'Estudiante de ejemplo 2', 'Doctorado en Educación', 'Constancia de matrícula', '02/12/2026 09:40', 'recibir'],
        ['EXP-2026-000121', 'Estudiante de ejemplo 3', 'Maestría en Salud Pública', 'Constancia de no adeudo', '01/12/2026 16:02', 'evaluacion'],
        ['EXP-2026-000119', 'Estudiante de ejemplo 4', 'Maestría en Educación', 'Constancia de estudios', '01/12/2026 11:27', 'observado'],
        ['EXP-2026-000117', 'Estudiante de ejemplo 5', 'Maestría en Gestión Pública', 'Constancia de matrícula', '30/11/2026 15:48', 'emitir'],
    ];
@endphp

@section('title', 'Bandeja de entrada')
@section('titulo', 'Bandeja de entrada')

@section('acciones')
    <a href="#" class="btn btn-sm btn-flex btn-secondary fw-bold">
        <x-tramite.icon name="filter" class="fs-6 text-muted me-1" />Filtrar
    </a>
    <a href="#" class="btn btn-sm btn-flex btn-primary fw-bold">
        <x-tramite.icon name="tablet-text-down" class="fs-6 me-1" />Exportar Excel
    </a>
@endsection

@section('content')
    <div class="row g-5 g-xl-8 mb-5 mb-xl-8">
        @foreach ($resumen as [$texto, $total, $icono, $color])
            <div class="col-6 col-xl-3">
                <div class="card card-flush h-100">
                    <div class="card-body d-flex align-items-center py-6">
                        <div class="symbol symbol-50px me-4">
                            <div class="symbol-label bg-light-{{ $color }}">
                                <x-tramite.icon :name="$icono" class="fs-2x text-{{ $color }}" />
                            </div>
                        </div>
                        <div class="d-flex flex-column">
                            <span class="fs-2hx fw-bold text-gray-900 lh-1">{{ $total }}</span>
                            <span class="text-gray-500 fw-semibold fs-7 mt-1">{{ $texto }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card card-flush">
        <div class="card-header align-items-center py-5 gap-2 gap-md-5">
            <div class="card-title">
                <div class="d-flex align-items-center position-relative my-1">
                    <x-tramite.icon name="magnifier" class="fs-3 position-absolute ms-4" />
                    <input type="text" class="form-control form-control-solid w-250px ps-12"
                        placeholder="Buscar expediente o estudiante" />
                </div>
            </div>
            <div class="card-toolbar">
                <select class="form-select form-select-solid w-200px">
                    <option>Todos los tipos</option>
                    <option>Constancia de matrícula</option>
                    <option>Constancia de egresado</option>
                    <option>Constancia de no adeudo</option>
                    <option>Constancia de estudios</option>
                </select>
            </div>
        </div>
        <div class="card-body pt-0">
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-5">
                    <thead>
                        <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                            <th class="min-w-150px">Expediente</th>
                            <th class="min-w-200px">Estudiante</th>
                            <th class="min-w-175px">Tipo</th>
                            <th class="min-w-125px">Fecha</th>
                            <th class="min-w-125px">Estado</th>
                            <th class="text-end min-w-100px">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="fw-semibold text-gray-600">
                        @foreach ($expedientes as [$codigo, $nombre, $programa, $tipo, $fecha, $estado])
                            <tr>
                                <td>
                                    <a href="#" class="text-gray-900 text-hover-primary fw-bold">{{ $codigo }}</a>
                                </td>
                                <td>
                                    <div class="d-flex flex-column">
                                        <span class="text-gray-800">{{ $nombre }}</span>
                                        <span class="text-muted fs-7">{{ $programa }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <x-tramite.icon name="document" class="fs-3 text-primary me-2" />{{ $tipo }}
                                    </div>
                                </td>
                                <td>{{ $fecha }}</td>
                                <td>
                                    <span
                                        class="badge badge-light-{{ $estados[$estado][1] }} fw-bold">{{ $estados[$estado][0] }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="#" class="btn btn-sm btn-light btn-active-light-primary btn-flex">
                                        <x-tramite.icon name="eye" class="fs-5 me-1" />Revisar
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
