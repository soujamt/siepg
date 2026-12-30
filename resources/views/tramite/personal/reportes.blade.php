{{-- Reportes del módulo. Todo lo dibuja el componente tramite.personal.reportes. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'reportes';
    $migaActual = 'Reportes';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Consultas' => null];
@endphp

@section('title', 'Reportes')

@section('pantalla')
    <livewire:tramite.personal.reportes />
@endsection
