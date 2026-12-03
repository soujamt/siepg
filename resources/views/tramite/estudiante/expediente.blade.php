{{-- Detalle de un expediente del estudiante. El contenido es el componente Livewire tramite.estudiante.detalle-expediente. --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'tramites';
    $breadcrumb = ['Mis trámites' => route('tramite.estudiante.inicio'), $expediente->codigo => null];
@endphp

@section('title', $expediente->codigo)
@section('titulo', $expediente->codigo)

@section('acciones')
    <a href="{{ route('tramite.estudiante.inicio') }}" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="arrow-left" class="fs-4 p-0" />Volver
    </a>
@endsection

@section('content')
    <livewire:tramite.estudiante.detalle-expediente :expediente="$expediente" />
@endsection
