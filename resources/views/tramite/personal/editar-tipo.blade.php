{{-- Crear o editar un tipo de constancia (Administración). El contenido es el componente tramite.personal.editar-tipo. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'tipos';
    $migaActual = $tipo ? $tipo->nombre : 'Nueva constancia';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null, 'Tipos de constancia' => route('tramite.personal.tipos')];
    $tramiteVolver = ['texto' => 'Tipos de constancia', 'url' => route('tramite.personal.tipos')];
@endphp

@section('title', $tipo ? 'Editar '.$tipo->nombre : 'Nueva constancia')
@section('titulo', $migaActual)
@section('descripcion', $tipo
    ? 'Los cambios valen para las solicitudes nuevas. Las que están en trámite siguen con lo que tenían.'
    : 'Nace sin publicar: los estudiantes la ven cuando la publiques.')

{{-- Sin tipo no se pasa el parámetro: Livewire intentaría buscar un tipo con id null y respondería 404 --}}
@section('content')
    @if ($tipo)
        <livewire:tramite.personal.editar-tipo :tipo="$tipo" />
    @else
        <livewire:tramite.personal.editar-tipo />
    @endif
@endsection
