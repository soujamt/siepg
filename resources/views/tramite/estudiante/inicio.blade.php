{{-- Mis trámites. Todo lo dibuja el componente tramite.estudiante.mis-tramites. --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'tramites';
    $migaActual = 'Mis trámites';
    $breadcrumb = ['Plataforma' => route('plataforma.inicio'), 'Trámite documentario' => null];
@endphp

@section('title', 'Mis trámites')

@section('pantalla')
    <livewire:tramite.estudiante.mis-tramites />
@endsection
