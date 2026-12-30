{{-- Los expedientes del personal: las dos bandejas y Expedientes. Todo lo dibuja el componente tramite.personal.bandeja. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = $seccion;
    $migaActual = $titulo;
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio')] + ($seccion === 'expedientes' ? ['Consultas' => null] : []);
@endphp

@section('title', $titulo)

@section('pantalla')
    <livewire:tramite.personal.bandeja :seccion="$seccion" />
@endsection
