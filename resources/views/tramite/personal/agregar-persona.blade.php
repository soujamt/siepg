{{-- Agregar a una persona a un área (Administración). El contenido es el componente tramite.personal.agregar-persona. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'areas';
    $migaActual = 'Agregar persona';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null, 'Personal por área' => route('tramite.personal.areas')];
    $tramiteVolver = ['texto' => 'Personal por área', 'url' => route('tramite.personal.areas')];
@endphp

@section('title', 'Agregar persona')
@section('titulo', 'Agregar persona')
@section('descripcion', 'Elige el área, busca a la persona entre los usuarios de SIEPG y di qué hace.')

@section('content')
    <livewire:tramite.personal.agregar-persona />
@endsection
