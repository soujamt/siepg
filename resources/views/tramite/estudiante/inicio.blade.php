{{--
    Mis trámites: expedientes del estudiante (paginados) y avisos de lo que espera de él.
    Sin trámites, explica los pasos y muestra las constancias que puede pedir con su costo.
--}}
@extends('tramite.layouts.estudiante')

@php
    use App\Enums\Tramite\EstadoExpediente;
    $menuActivo = 'tramites';
    $observados = $avisos->where('estado', EstadoExpediente::Observado);
    $conDeuda = $avisos->where('estado', EstadoExpediente::ConDeuda);
    $listos = $avisos->where('estado', EstadoExpediente::Listo);
    $pasos = [
        ['wallet', 'Registra tu pago', 'Paga el derecho de la constancia y regístralo en Mis pagos de la plataforma. Contabilidad lo valida.'],
        ['file-plus', 'Envía tu solicitud', 'Elige la constancia, tu pago validado y adjunta los documentos en PDF.'],
        ['bell', 'Sigue su avance', 'Te avisamos por correo si hay algo que corregir o pagar, y cuando la constancia esté lista para recoger.'],
    ];
@endphp

@section('title', 'Mis trámites')
@section('titulo', 'Mis trámites')
@if ($expedientes->total() > 0)
    @section('descripcion', 'Pide constancias y sigue su avance sin ir a Secretaría.')
@endif

@section('acciones')
    @if ($expedientes->total() > 0)
        <a href="{{ route('tramite.estudiante.nueva') }}" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2">
            <x-tramite.icon name="file-plus" />Nueva solicitud
        </a>
    @endif
@endsection

@section('content')
    @if ($expedientes->total() === 0)
        <div class="card card-flush mb-6">
            <div class="card-body p-8 p-lg-12">
                <div class="row align-items-center g-10">
                    <div class="col-lg-7">
                        <h2 class="fs-1 fw-bold text-gray-900 mb-3">Pide tus constancias desde aquí</h2>
                        <p class="text-gray-600 fs-5 mb-8">Aún no tienes trámites. Sin ir a Secretaría: lo pides en línea y sigues cada paso.</p>

                        <div class="d-flex flex-column gap-6 mb-10">
                            @foreach ($pasos as [$icono, $titulo, $texto])
                                <div class="d-flex align-items-start gap-4">
                                    <span class="symbol symbol-45px flex-shrink-0">
                                        <span class="symbol-label bg-light-primary">
                                            <x-tramite.icon :name="$icono" class="fs-2 text-primary" />
                                        </span>
                                    </span>
                                    <div>
                                        <div class="fs-6 fw-bold text-gray-900">{{ $loop->iteration }}. {{ $titulo }}</div>
                                        <div class="fs-7 fw-semibold text-gray-600">{{ $texto }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex flex-wrap gap-3">
                            <a href="{{ route('tramite.estudiante.nueva') }}" class="btn btn-primary fw-semibold d-inline-flex align-items-center gap-2">
                                <x-tramite.icon name="file-plus" />Hacer mi primera solicitud
                            </a>
                            <a href="{{ route('plataforma.pago') }}" class="btn btn-light fw-semibold d-inline-flex align-items-center gap-2">
                                <x-tramite.icon name="wallet" />Ir a Mis pagos
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-5 d-none d-lg-block text-center">
                        <img src="{{ asset('assets-tramite/media/illustrations/20.png') }}" alt="" class="theme-light-show mw-100 mh-300px" />
                        <img src="{{ asset('assets-tramite/media/illustrations/20-dark.png') }}" alt="" class="theme-dark-show mw-100 mh-300px" />
                    </div>
                </div>
            </div>
        </div>

        @if ($disponibles->isNotEmpty())
            <h3 class="fs-5 fw-bold text-gray-900 mb-4">Constancias que puedes pedir</h3>
            <div class="row g-4">
                @foreach ($disponibles as $tipo)
                    <div class="col-sm-6 col-xl-4 col-xxl-3">
                        <a href="{{ route('tramite.estudiante.nueva') }}" class="card card-flush h-100 bg-hover-light-primary tramite-tipo-disponible">
                            <div class="card-body d-flex flex-column gap-2 p-6">
                                <x-tramite.icon :name="$tipo->simbolo" class="fs-2x {{ $tipo->tono }} tramite-texto mb-1 align-self-start" />
                                <span class="fs-6 fw-bold text-gray-900">{{ $tipo->nombre }}</span>
                                @if ($tipo->costo !== null)
                                    <span class="fs-4 fw-bold text-gray-800">S/ {{ number_format($tipo->costo, 2) }}</span>
                                @endif
                                @if ($tipo->descripcion)
                                    <span class="fs-7 fw-semibold text-gray-700">{{ $tipo->descripcion }}</span>
                                @endif
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    @else
        @if ($avisos->isNotEmpty())
            <div class="notice d-flex gap-4 bg-light-primary rounded border-primary border border-dashed p-5 mb-5">
                <x-tramite.icon name="bell" class="fs-2tx text-primary" />
                <div class="d-flex flex-column gap-1 fs-6 text-gray-700">
                    @foreach ($observados as $expediente)
                        <div>
                            Tu expediente <span class="fw-bold">{{ $expediente->codigo }}</span> tiene una observación por corregir.
                            <a href="{{ route('tramite.estudiante.expediente', $expediente) }}" class="fw-bold">Corregir</a>
                        </div>
                    @endforeach
                    @foreach ($conDeuda as $expediente)
                        <div>
                            Tu expediente <span class="fw-bold">{{ $expediente->codigo }}</span> tiene un saldo pendiente con Contabilidad.
                            <a href="{{ route('tramite.estudiante.expediente', $expediente) }}" class="fw-bold">Ver qué hacer</a>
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
                                @php($corregir = $expediente->estado->esperaAlEstudiante())
                                <tr>
                                    <td data-label="Expediente"><span class="text-gray-900 fw-bold">{{ $expediente->codigo }}</span></td>
                                    <td data-label="Constancia">
                                        <div class="d-flex align-items-center gap-2">
                                            <x-tramite.icon name="file-detail" class="fs-3 text-primary" />
                                            <span>{{ $expediente->tipo->nombre }}</span>
                                        </div>
                                    </td>
                                    <td data-label="Registrado" class="text-nowrap">{{ $expediente->created_at->format('d/m/Y') }}</td>
                                    <td data-label="Estado"><x-tramite.estado :estado="$expediente->estado" /></td>
                                    <td class="acciones text-end">
                                        <a href="{{ route('tramite.estudiante.expediente', $expediente) }}"
                                            class="btn btn-sm {{ $corregir ? 'btn-light-danger' : 'btn-light btn-active-light-primary' }} fw-semibold d-inline-flex align-items-center gap-2">
                                            <x-tramite.icon :name="$corregir ? 'arrow-to-top' : 'eye'" />{{ $corregir ? ($expediente->estado === EstadoExpediente::ConDeuda ? 'Ver deuda' : 'Corregir') : 'Ver' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-tramite.paginacion :paginador="$expedientes" nombre="trámites" :livewire="false" />
            </div>
        </div>
    @endif
@endsection
