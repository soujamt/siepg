{{-- Personal por área (Administración). El contenido es el componente tramite.personal.areas. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'areas';
    $migaActual = 'Personal por área';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null];
    // Lo que se acaba de hacer en otra página: agregar a alguien o guardar una firma
    $hecho = session('tramite-areas');
@endphp

@section('title', 'Personal por área')
@section('titulo', 'Personal por área')
@section('descripcion', 'Quién trabaja en cada área del trámite. Cada persona solo ve la bandeja de la suya.')

@section('acciones')
    <x-tramite.enlace :href="route('tramite.personal.areas.agregar')" color="primary" icono="user-plus">Agregar persona</x-tramite.enlace>
@endsection

@section('content')
    @if ($hecho)
        <x-tramite.alerta tono="exito" :titulo="$hecho['titulo']" :texto="$hecho['texto']" reciente class="mb-6 mb-xl-8" role="status" />
    @endif
    <livewire:tramite.personal.areas />
@endsection
