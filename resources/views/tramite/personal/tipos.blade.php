{{-- Tipos de constancia (Administración). El contenido es el componente tramite.personal.tipos. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'tipos';
    $migaActual = 'Tipos de constancia';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null];
@endphp

@section('title', 'Tipos de constancia')
@section('titulo', 'Tipos de constancia')
@section('descripcion', 'Las constancias que pueden pedir los estudiantes: cuánto cuestan, qué adjuntan y qué dice cada una.')

@section('acciones')
    @can('create', App\Models\Tramite\Tipo::class)
        <x-tramite.enlace :href="route('tramite.personal.tipos.nuevo')" color="primary" icono="plus">Nueva constancia</x-tramite.enlace>
    @endcan
@endsection

@section('content')
    <livewire:tramite.personal.tipos />
@endsection
