{{-- Nueva solicitud de constancia. El formulario es el componente Livewire tramite.estudiante.nueva-solicitud. --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'nueva';
    $breadcrumb = ['Mis trámites' => route('tramite.estudiante.inicio')];
@endphp

@section('title', 'Nueva solicitud')
@section('titulo', 'Nueva solicitud')
@section('descripcion', 'Elige la constancia, indica tu pago y adjunta los requisitos.')

@section('acciones')
    <a href="{{ route('tramite.estudiante.inicio') }}" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="arrow-left" />Volver
    </a>
@endsection

@section('content')
    <livewire:tramite.estudiante.nueva-solicitud />
@endsection
