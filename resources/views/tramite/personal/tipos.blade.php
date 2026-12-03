{{-- Tipos de constancia (Administración). El contenido es el componente tramite.personal.tipos. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'tipos';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null];
@endphp

@section('title', 'Tipos de constancia')
@section('titulo', 'Tipos de constancia')
@section('descripcion', 'Las constancias que pueden pedir los estudiantes: su costo, los documentos que adjuntan y las áreas que las revisan.')

@section('content')
    <livewire:tramite.personal.tipos />
@endsection
