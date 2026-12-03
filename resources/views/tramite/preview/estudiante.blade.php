{{-- Muestra del layout del estudiante con datos de ejemplo. Solo se usa en local (/tramite/preview/estudiante). --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'tramites';
    $tramiteNotificaciones = 1;
    $tramiteUsuario = ['nombre' => 'Estudiante Ejemplo', 'correo' => 'estudiante@ejemplo.test', 'etiquetas' => ['Estudiante'], 'salir' => '#'];
@endphp

@section('title', 'Mis trámites')
@section('titulo', 'Mis trámites')
@section('descripcion', 'Muestra del layout del estudiante con datos de ejemplo.')

@section('acciones')
    <a href="{{ route('tramite.preview.personal') }}"
        class="btn btn-sm btn-light btn-active-light-primary fw-semibold d-inline-flex align-items-center gap-2">
        <x-tramite.icon name="group" class="fs-4 p-0" />Ver como personal
    </a>
    <x-tramite.boton tamano="sm" icono="file-plus" :livewire="false" data-bs-toggle="modal"
        data-bs-target="#modalSolicitud">Nueva solicitud</x-tramite.boton>
@endsection

@section('content')
    @livewire('tramite.preview.mis-tramites')
@endsection
