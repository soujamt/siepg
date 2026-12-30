{{-- Constancias emitidas. Todo lo dibuja el componente tramite.personal.constancias. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'constancias';
    $migaActual = $titulo;
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Consultas' => null];
@endphp

@section('title', $titulo)

@section('pantalla')
    <livewire:tramite.personal.constancias />
@endsection
