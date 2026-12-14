{{-- Agregar a una persona a un área (Administración). El contenido es el componente tramite.personal.agregar-persona. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'areas';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null, 'Personal por área' => route('tramite.personal.areas')];
@endphp

@section('title', 'Agregar persona')
@section('titulo', 'Agregar persona')
@section('descripcion', 'Elige el área, busca a la persona entre los usuarios de SIEPG y, si quieres, anota su cargo. Entra al módulo con su mismo correo y contraseña.')

@section('content')
    <livewire:tramite.personal.agregar-persona />
@endsection
