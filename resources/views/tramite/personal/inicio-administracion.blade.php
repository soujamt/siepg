{{--
    Inicio de Administración (App\Services\Tramite\Inicio::deAdministracion): no atiende expedientes, así que ve dónde están todos,
    los que más tiempo llevan en su paso y lo último que pasó.
--}}
@extends('tramite.layouts.personal')

@php
    use App\Enums\Tramite\EstadoExpediente;
    $menuActivo = 'inicio';
    $migaActual = 'Inicio';
@endphp

@section('title', 'Inicio')
@section('titulo', $saludo)
@section('descripcion', 'Así van los expedientes del trámite documentario.')

@section('content')
    <section class="card tramite-seccion mb-6 mb-xl-8">
        <div class="card-header border-0 tramite-cab con-accion">
            <div class="min-w-0"><h2 class="card-title">@include('tramite.personal.inicio-titulo')</h2>
                <p class="tramite-sub">{{ $resumen }}</p></div>
            <div class="card-toolbar m-0"><x-tramite.enlace :href="route('tramite.personal.expedientes')" tamano="sm" icono="chevron-right">Ver expedientes</x-tramite.enlace></div>
        </div>
        <div class="card-body pt-4">
            <ol class="tramite-pasos reparto" style="--columnas: {{ count($pasos) }}" aria-label="Cuántos hay en cada paso">
                @foreach ($pasos as $paso)
                    <x-tramite.reparto :clase="$paso['cuantos'] ? 'hay' : 'vacio'" :titulo="$paso['titulo']" :oficina="$paso['oficina']" :marca="$paso['cuantos']">
                        @if ($paso['nota'] !== '')<div class="tramite-paso-nota">{{ $paso['nota'] }}</div>@endif
                    </x-tramite.reparto>
                @endforeach
            </ol>
        </div>
    </section>

    <div class="tramite-dos sueltas">
        <x-tramite.tarjeta titulo="Llevan más tiempo esperando" :sub="$esperan->isEmpty() ? null : 'Desde que llegaron al paso donde están, en días hábiles.'" cuerpo="pt-4">
            @if ($esperan->isEmpty())
                <x-tramite.vacio titulo="Ninguno está en trámite" texto="Los que pidan los estudiantes aparecerán aquí, primero el que más lleva en su paso." />
            @else
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla" aria-label="Llevan más tiempo esperando">
                        <thead>
                            <tr class="text-start gs-0">
                                <th class="min-w-175px">Expediente</th>
                                <th>Lo tiene</th>
                                <th class="text-nowrap">En espera</th>
                                <th class="text-end"><span class="visually-hidden">Acción</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($esperan as $expediente)
                                {{-- Firmada, ya no depende de la oficina: espera que el estudiante la recoja --}}
                                @php($loTiene = $expediente->estado === EstadoExpediente::Listo ? 'Estudiante' : $expediente->quienLoTiene())
                                <tr>
                                    <x-tramite.expediente.breve :expediente="$expediente" />
                                    <td data-label="Lo tiene"><div><div class="text-gray-800">{{ $loTiene }}</div><div class="text-muted fs-7">{{ $expediente->estado->etiqueta() }}</div></div></td>
                                    <td data-label="En espera" class="text-nowrap"><x-tramite.espera :espera="$expediente->espera()" /></td>
                                    <td class="accion text-end"><x-tramite.enlace :href="route('tramite.personal.expediente', [$expediente, 'desde' => 'inicio'])" tamano="sm" icono="eye"
                                        aria-label="Ver {{ $expediente->codigo }}, de {{ $expediente->nombreEstudiante() }}">Ver</x-tramite.enlace></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-tramite.tarjeta>

        <x-tramite.actividad :movimientos="$actividad" />
    </div>
@endsection
