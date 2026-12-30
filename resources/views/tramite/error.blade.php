{{--
    Una página del módulo que no existe o que no es para quien la abre (App\Exceptions\Tramite\PaginasDeError), con el menú de siempre.
    Usa: layout, titulo, miga, icono, mensaje, texto y botones ([texto, ícono, dirección]); y si hacen falta, migas, menuActivo y
    ventanilla (true: ofrece el buscador).
--}}
@extends($layout)

@php
    $menuActivo = $menuActivo ?? '';
    $migaActual = $miga;
    $breadcrumb = ['Inicio' => $layout === 'tramite.layouts.personal' ? route('tramite.personal.inicio') : route('tramite.estudiante.inicio')] + ($migas ?? []);
@endphp

@section('title', $titulo)
@section('titulo', $titulo)

@section('content')
    <x-tramite.mensaje :icono="$icono" :titulo="$mensaje" :texto="$texto">
        @if ($ventanilla ?? false)
            <button type="button" class="btn btn-light-primary" data-ventanilla><x-tramite.icon name="search" />Buscar un expediente</button>
        @endif
        @foreach ($botones as [$dice, $lleva, $url])
            <x-tramite.enlace :href="$url" :icono="$lleva">{{ $dice }}</x-tramite.enlace>
        @endforeach
    </x-tramite.mensaje>
@endsection
