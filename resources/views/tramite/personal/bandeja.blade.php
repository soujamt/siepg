{{-- Bandejas del personal (recepción, evaluación y expedientes). El contenido es el componente tramite.personal.bandeja. --}}
@extends('tramite.layouts.personal')

@php($menuActivo = $seccion)

@section('title', $titulo)
@section('titulo', $titulo)

@section('content')
    <p class="text-gray-600 fs-6 mb-6">{{ $descripcion }}</p>
    <livewire:tramite.personal.bandeja :seccion="$seccion" />
@endsection
