{{-- Personal por área (Administración). El contenido es el componente tramite.personal.areas. --}}
@extends('tramite.layouts.personal')

@php($menuActivo = 'areas')

@section('title', 'Personal por área')
@section('titulo', 'Personal por área')

@section('content')
    <p class="text-gray-600 fs-6 mb-6">Quién trabaja en cada área del trámite. Solo ellos ven sus bandejas y pueden recibir, evaluar o emitir.</p>
    <livewire:tramite.personal.areas />
@endsection
