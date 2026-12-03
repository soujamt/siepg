{{-- Tipos de constancia (Administración). El contenido es el componente tramite.personal.tipos. --}}
@extends('tramite.layouts.personal')

@php($menuActivo = 'tipos')

@section('title', 'Tipos de constancia')
@section('titulo', 'Tipos de constancia')

@section('content')
    <p class="text-gray-600 fs-6 mb-6">Las constancias que pueden pedir los estudiantes: su costo, los documentos que adjuntan y las áreas que las revisan.</p>
    <livewire:tramite.personal.tipos />
@endsection
