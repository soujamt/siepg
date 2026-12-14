{{-- Crear o editar un tipo de constancia (Administración). El contenido es el componente tramite.personal.editar-tipo. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'tipos';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null, 'Tipos de constancia' => route('tramite.personal.tipos')];
@endphp

@section('title', $tipo ? 'Editar '.$tipo->nombre : 'Nueva constancia')
@section('titulo', $tipo ? $tipo->nombre : 'Nueva constancia')
@section('descripcion', $tipo
    ? 'Lo que ve el estudiante, su costo, los documentos que adjunta y las áreas que la revisan.'
    : 'Un nuevo tipo de constancia que podrán pedir los estudiantes. Puedes crearla sin publicar y publicarla cuando esté lista.')

{{-- Sin tipo no se pasa el parámetro: Livewire intentaría buscar un tipo con id null y respondería 404 --}}
@section('content')
    @if ($tipo)
        <livewire:tramite.personal.editar-tipo :tipo="$tipo" />
    @else
        <livewire:tramite.personal.editar-tipo />
    @endif
@endsection
