{{-- Muestra del layout del personal con datos de ejemplo. Solo se usa en local (/tramite/preview/personal). --}}
@extends('tramite.layouts.personal')

@php
    $tramiteVistaPrevia = true;
    $menuActivo = 'recepcion';
    $tramitePendientes = ['recepcion' => 3];
    $tramiteNotificaciones = 2;
    $tramiteUsuario = ['nombre' => 'Mesa de Partes', 'correo' => 'mesadepartes@ejemplo.test', 'etiquetas' => ['Secretaría Académica'], 'salir' => '#'];
    $breadcrumb = ['Inicio' => '#', 'Bandejas' => null];
@endphp

@section('title', 'Bandeja de entrada')
@section('titulo', 'Bandeja de entrada')
@section('descripcion', 'Muestra del layout del personal con datos de ejemplo.')

@section('acciones')
    <a href="{{ route('tramite.preview.estudiante') }}"
        class="btn btn-sm btn-light btn-active-light-primary fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="user-circle" class="fs-4 p-0" />Ver como estudiante
    </a>
@endsection

@section('content')
    @livewire('tramite.preview.bandeja')
@endsection
