{{-- Constancias emitidas. El contenido es el componente tramite.personal.constancias. --}}
@extends('tramite.layouts.personal')

@php($menuActivo = 'constancias')

@section('title', $titulo)
@section('titulo', $titulo)

@section('content')
    <p class="text-gray-600 fs-6 mb-6">{{ $descripcion }}</p>
    <livewire:tramite.personal.constancias />
@endsection
