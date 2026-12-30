{{-- Un expediente, visto por el personal. Todo lo dibuja el componente tramite.personal.detalle-expediente. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = $desde;
    $migaActual = $expediente->codigo;
    $breadcrumb = $desde === 'inicio'
        ? ['Inicio' => $volver]
        : ['Inicio' => route('tramite.personal.inicio'), $tituloBandeja => $volver];
@endphp

@section('title', $expediente->codigo)

@section('pantalla')
    <livewire:tramite.personal.detalle-expediente :expediente="$expediente" :desde="$desde" :volver="$volver" />
@endsection
