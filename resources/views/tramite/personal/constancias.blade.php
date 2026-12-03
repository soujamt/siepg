{{-- Constancias emitidas. El contenido es el componente tramite.personal.constancias. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'constancias';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Consultas' => null];
@endphp

@section('title', $titulo)
@section('titulo', $titulo)
@section('descripcion', $descripcion)

@section('content')
    <livewire:tramite.personal.constancias />
@endsection
