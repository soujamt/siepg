{{--
    Inicio de una oficina (App\Services\Tramite\Inicio::deUnaOficina): la ruta del trámite con cuántos hay en cada paso y por dónde
    empezar, los que más esperan y lo último que pasó. En el celular, de la ruta quedan solo sus colas, en una lista.
--}}
@extends('tramite.layouts.personal')

@php
    use App\Services\Tramite\Colas;
    use App\Services\Tramite\Inicio;
    $menuActivo = 'inicio';
    $migaActual = 'Inicio';
    $colasDeAqui = collect($pasos)->flatMap(fn (array $paso) => array_map(fn (array $cola) => $cola + ['paso' => $paso['titulo']], $paso['colas']));
@endphp

@section('title', 'Inicio')
@section('titulo', $saludo)
@section('descripcion', match ($total) {
    0 => "Nada espera a {$oficina} por ahora.",
    1 => "Te espera 1 expediente en {$oficina}.",
    default => "Te esperan {$total} expedientes en {$oficina}.",
})

@section('content')
    <section class="card tramite-ruta con-reparto mb-6 mb-xl-8" aria-labelledby="donde-estan" @if ($centro !== null) style="--centro: calc({{ $centro }}.5 / {{ count($pasos) }})" @endif>
        <div class="card-header border-0 tramite-cab"><h2 class="card-title" id="donde-estan">@include('tramite.personal.inicio-titulo')</h2></div>
        <div class="card-body pt-4">
            <div data-ruta>
                <ol class="tramite-pasos reparto oficina" id="reparto" style="--columnas: {{ count($pasos) }}" aria-label="Cuántos hay en cada paso">
                    @foreach ($pasos as $paso)
                        <x-tramite.reparto :clase="$paso['clase']" :titulo="$paso['titulo']" :oficina="$paso['oficina']" :marca="$paso['cuantos']" :icono="$paso['cuantos'] === null ? $paso['icono'] : null">
                            @if ($paso['colas'] !== [])
                                <div class="tramite-paso-colas">
                                    @foreach ($paso['colas'] as $cola)
                                        {{-- Si el número ya está en la marca, solo lo oye el lector de pantalla --}}
                                        <a href="{{ $cola['url'] }}" @class(['ajena' => $cola['ajena']])>{{ $cola['texto'] }}@if ($cola['texto'] === $cola['nombre'])<span class="visually-hidden"> ({{ $cola['cantidad'] }})</span>@endif<x-tramite.icon name="chevron-right" /></a>
                                    @endforeach
                                </div>
                            @endif
                        </x-tramite.reparto>
                    @endforeach
                </ol>
                @if ($colasDeAqui->isNotEmpty())
                    <ul class="tramite-tus-colas" aria-label="Tu bandeja">
                        @foreach ($colasDeAqui as $cola)
                            <li><a href="{{ $cola['url'] }}"><span class="que">{{ $cola['nombre'] }}<small>{{ $cola['paso'] }}</small></span>
                                <span @class(['tramite-contador', 'ajeno' => $cola['ajena']])>{{ $cola['cantidad'] }}</span><x-tramite.icon name="chevron-right" /></a></li>
                        @endforeach
                    </ul>
                @endif
                <button type="button" class="btn btn-link btn-sm fw-semibold tramite-ver-pasos" aria-controls="reparto" aria-expanded="false" data-ver-pasos><span>Ver todos los pasos</span><x-tramite.icon name="chevron-down" class="ti-fin" /></button>
            </div>
        </div>
        @if ($empieza)
            <div class="card-footer tramite-te-toca">
                <x-tramite.alerta tono="turno" :icono="$empieza['icono']" :titulo="$empieza['titulo']" :texto="$empieza['texto']">
                    <x-slot name="botones"><x-tramite.enlace :href="$empieza['url']" color="primary" icono="arrow-right" al-final>{{ $empieza['boton'] }}</x-tramite.enlace></x-slot>
                </x-tramite.alerta>
            </div>
        @endif
    </section>

    <div class="tramite-dos sueltas">
        @if ($esperan->isEmpty())
            <section class="card" aria-label="Te esperan"><div class="card-body">
                <x-tramite.vacio al-dia titulo="Estás al día" texto="No te queda ningún expediente por atender. Cuando llegue otro, aparecerá aquí y en el menú." />
            </div></section>
        @else
            <x-tramite.tarjeta :titulo="$total === 1 ? 'Te espera' : 'Te esperan'" sub="Primero el que más lleva en tu oficina, en días hábiles." cuerpo="pt-4">
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla" aria-label="Te esperan">
                        <thead>
                            <tr class="text-start gs-0">
                                <th class="min-w-175px">Expediente</th>
                                @if ($mezcla)<th>Bandeja</th>@endif
                                <th class="text-nowrap">En espera</th>
                                <th class="text-end"><span class="visually-hidden">Acción</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($esperan as $expediente)
                                @php($cola = Inicio::cola($expediente->estado))
                                @php($hacer = Colas::HACER[$cola])
                                <tr>
                                    <x-tramite.expediente.breve :expediente="$expediente" />
                                    @if ($mezcla)<td data-label="Bandeja"><x-tramite.badge :icono="Colas::COLAS[$cola][1]">{{ Colas::COLAS[$cola][0] }}</x-tramite.badge></td>@endif
                                    <td data-label="En espera" class="text-nowrap"><x-tramite.espera :espera="$expediente->espera()" /></td>
                                    <td class="accion text-end"><x-tramite.enlace :href="route('tramite.personal.expediente', [$expediente, 'desde' => 'inicio'])" tamano="sm"
                                        :icono="$hacer === 'Ver' ? 'eye' : 'arrow-right'" :color="$hacer === 'Ver' ? 'light' : 'light-primary'"
                                        aria-label="{{ $hacer }} {{ $expediente->codigo }}, de {{ $expediente->nombreEstudiante() }}">{{ $hacer }}</x-tramite.enlace></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-tramite.tarjeta>
        @endif

        <x-tramite.actividad :movimientos="$actividad" />
    </div>
@endsection
