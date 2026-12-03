{{-- Detalle de un expediente para el personal. El contenido es el componente tramite.personal.detalle-expediente. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = $desde;
    $breadcrumb = [$tituloBandeja => $volver, $expediente->codigo => null];
@endphp

@section('title', $expediente->codigo)
@section('titulo', $expediente->codigo)

@section('acciones')
    <a href="{{ $volver }}" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="arrow-left" class="fs-4 p-0" />Volver
    </a>
@endsection

@section('content')
    <livewire:tramite.personal.detalle-expediente :expediente="$expediente" />
@endsection
