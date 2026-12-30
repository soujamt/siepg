{{-- Un expediente, visto por el estudiante. Todo lo dibuja el componente tramite.estudiante.detalle-expediente. --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'tramites';
    $migaActual = $expediente->codigo;
    $breadcrumb = ['Plataforma' => route('plataforma.inicio'), 'Mis trámites' => route('tramite.estudiante.inicio')];
@endphp

@section('title', $expediente->codigo)

@section('pantalla')
    <livewire:tramite.estudiante.detalle-expediente :expediente="$expediente" />
@endsection
