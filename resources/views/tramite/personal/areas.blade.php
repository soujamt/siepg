{{-- Personal por área (Administración). El contenido es el componente tramite.personal.areas. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'areas';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null];
@endphp

@section('title', 'Personal por área')
@section('titulo', 'Personal por área')
@section('descripcion', 'Quién trabaja en cada área del trámite. Solo ellos ven sus bandejas y pueden recibir, revisar o emitir.')

@section('acciones')
    <a href="{{ route('tramite.personal.areas.agregar') }}" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="user-plus" />Agregar persona
    </a>
@endsection

@section('content')
    <livewire:tramite.personal.areas />
@endsection
