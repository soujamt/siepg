{{--
    Mis trámites. La primera vez: bienvenida, las constancias que puede pedir y cómo funciona.
    Con trámites: arriba lo que espera de él (corregir, pagar, recoger), una tarjeta por expediente con su avance
    y las constancias para pedir otra.
--}}
@extends('tramite.layouts.estudiante')

@php
    use App\Enums\Tramite\EstadoEvaluacion;
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\AhoraEstudiante;
    $menuActivo = 'tramites';
    $sinTramites = $expedientes->total() === 0;
@endphp

@section('title', 'Mis trámites')
@section('titulo', 'Mis trámites')

@section('acciones')
    @unless ($sinTramites)
        <a href="{{ route('tramite.estudiante.nueva') }}" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2">
            <x-tramite.icon name="plus" />Nueva solicitud
        </a>
    @endunless
@endsection

@section('content')
    {{-- Lo que espera del estudiante, en todos sus expedientes --}}
    @foreach ($avisos as $expediente)
        @php
            $ahora = AhoraEstudiante::de($expediente);
            $evaluacion = $expediente->evaluaciones->first(fn ($e) => in_array($e->estado, [EstadoEvaluacion::Observado, EstadoEvaluacion::ConDeuda], true));
            $listo = $expediente->estado === EstadoExpediente::Listo;
        @endphp
        <x-tramite.ahora :etiqueta="$listo ? $ahora->etiqueta : 'Tienes algo pendiente'" :tono="$ahora->tono" :icono="$ahora->icono"
            :titulo="match ($expediente->estado) {
                EstadoExpediente::Observado => 'Corrige tu solicitud ' . $expediente->codigo,
                EstadoExpediente::ConDeuda => 'Regulariza tu saldo para la solicitud ' . $expediente->codigo,
                default => 'Recoge tu ' . mb_strtolower($expediente->tipo->nombre),
            }">
            <p class="tramite-ahora-texto">
                @if ($listo)
                    Ya está firmada por el director. Recógela en Secretaría Académica de la Escuela de Posgrado con tu documento de identidad.
                @else
                    {{ $ahora->titulo }}. {{ $ahora->texto }}
                @endif
            </p>
            @if ($evaluacion?->observacion)
                <div class="tramite-cita tramite-saltos">«{{ $evaluacion->observacion }}»</div>
            @endif
            @if ($listo && $expediente->constancia)
                <div class="mt-4"><span class="tramite-chip {{ $expediente->tipo->tono }} fs-6"><x-tramite.icon name="certification" />Constancia N° {{ $expediente->constancia->numero }}</span></div>
            @endif
            <div class="d-flex flex-wrap gap-3 mt-5">
                <a href="{{ route('tramite.estudiante.expediente', $expediente) }}"
                    class="btn {{ $listo ? 'btn-success' : 'btn-danger' }} fw-semibold d-inline-flex align-items-center gap-2">
                    @if ($expediente->estado === EstadoExpediente::Observado)
                        <x-tramite.icon name="edit" />Corregir ahora
                    @elseif ($expediente->estado === EstadoExpediente::ConDeuda)
                        <x-tramite.icon name="wallet" />Ver qué hacer
                    @else
                        <x-tramite.icon name="eye" />Ver mi trámite
                    @endif
                </a>
            </div>
        </x-tramite.ahora>
    @endforeach

    @if ($sinTramites || $avisos->isEmpty())
        <div class="card card-flush tramite-bienvenida mb-6">
            <div class="card-body p-8 p-lg-12 d-flex align-items-center gap-10">
                <div class="flex-grow-1">
                    <div class="fs-5 fw-semibold tramite-sub mb-2">Hola, {{ $saludo }}</div>
                    <h2 class="{{ $sinTramites ? 'fs-2hx' : 'fs-1' }} fw-bold text-gray-900 mb-3">
                        {{ $sinTramites ? '¿Qué constancia necesitas?' : '¿Necesitas otra constancia?' }}</h2>
                    <p class="fs-5 text-gray-800 mb-7 mw-650px">
                        @if ($sinTramites)
                            Pídela en tres pasos desde aquí, sin ir a la oficina. Te avisaremos por correo cada vez que avance.
                        @else
                            Puedes pedir otra mientras las demás avanzan. Abajo ves en qué va cada una.
                        @endif
                    </p>
                    <a href="{{ route('tramite.estudiante.nueva') }}" class="btn btn-lg btn-primary fw-semibold d-inline-flex align-items-center gap-2">
                        <x-tramite.icon name="plus" />Pedir una constancia
                    </a>
                </div>
                @if ($sinTramites)
                    <div class="text-center flex-none d-none d-md-block">
                        <img src="{{ asset('assets-tramite/media/illustrations/20.png') }}" alt="" class="theme-light-show tramite-bienvenida-imagen" />
                        <img src="{{ asset('assets-tramite/media/illustrations/20-dark.png') }}" alt="" class="theme-dark-show tramite-bienvenida-imagen" />
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($sinTramites)
        @include('tramite.estudiante.constancias', ['titulo' => 'Constancias que puedes pedir', 'sub' => 'Cada una con su costo; el pago lo haces antes en el banco'])

        <x-tramite.tarjeta titulo="Cómo funciona" icono="help-circle" tono="tono-gris">
            <div class="row g-6">
                @foreach ([
                    ['Elige la constancia', 'Y el pago que ya hiciste para ella.', 'file-plus', 'tono-azul'],
                    ['Adjunta los requisitos', 'En PDF, desde tu computadora o celular.', 'paperclip', 'tono-morado'],
                    ['Sigue el avance', 'Aquí y por correo: sabrás quién la tiene.', 'route', 'tono-ambar'],
                    ['Recógela firmada', 'En Secretaría Académica de la Escuela.', 'package', 'tono-verde'],
                ] as [$titulo, $texto, $icono, $tono])
                    <div class="col-sm-6 col-xl-3">
                        <div class="d-flex gap-4 align-items-start h-100">
                            <span class="tramite-simbolo {{ $tono }}"><x-tramite.icon :name="$icono" /></span>
                            <div>
                                <div class="fs-6 fw-bold text-gray-900">{{ $loop->iteration }}. {{ $titulo }}</div>
                                <div class="fs-7 tramite-sub">{{ $texto }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-tramite.tarjeta>

        <x-tramite.tarjeta titulo="Mis trámites" icono="list-ul" tono="tono-gris">
            <div class="d-flex align-items-center gap-4 py-4">
                <span class="tramite-simbolo tramite-simbolo-lg tono-gris"><x-tramite.icon name="folder-open" /></span>
                <div>
                    <div class="fs-5 fw-bold text-gray-900">Aún no tienes trámites</div>
                    <div class="fs-6 tramite-sub">Cuando envíes una solicitud, la verás aquí con su avance.</div>
                </div>
            </div>
        </x-tramite.tarjeta>
    @else
        <h2 class="fs-3 fw-bold text-gray-900 mb-4 mt-2">Mis trámites</h2>
        @foreach ($expedientes as $expediente)
            <x-tramite.expediente.mi-tramite :expediente="$expediente" />
        @endforeach
        <x-tramite.paginacion :paginador="$expedientes" nombre="trámites" :livewire="false" />

        @if ($avisos->isNotEmpty())
            <div class="mt-8">
                @include('tramite.estudiante.constancias', ['titulo' => '¿Necesitas otra constancia?', 'sub' => 'Puedes pedir otra mientras esta avanza'])
            </div>
        @endif
    @endif
@endsection
