{{-- Tipos de constancia (Administración). El contenido es el componente tramite.personal.tipos. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'tipos';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null];
@endphp

@section('title', 'Tipos de constancia')
@section('titulo', 'Tipos de constancia')
@section('descripcion', 'Las constancias que pueden pedir los estudiantes: su costo, los documentos que adjuntan y las áreas que las revisan.')

@section('acciones')
    <a href="{{ route('administrador.concepto-pago') }}" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="dollar-circle" />Conceptos de pago
    </a>
    @can('create', App\Models\Tramite\Tipo::class)
        <a href="{{ route('tramite.personal.tipos.nuevo') }}" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2">
            <x-tramite.icon name="plus" />Nueva constancia
        </a>
    @endcan
@endsection

@section('content')
    <livewire:tramite.personal.tipos />
@endsection
