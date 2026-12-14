{{-- Nueva solicitud de constancia: el asistente de tres pasos es el componente Livewire tramite.estudiante.nueva-solicitud. --}}
@extends('tramite.layouts.estudiante')

@php
    $menuActivo = 'nueva';
    $breadcrumb = ['Mis trámites' => route('tramite.estudiante.inicio')];
@endphp

@section('title', 'Nueva solicitud')
@section('titulo', 'Nueva solicitud')

@section('content')
    <livewire:tramite.estudiante.nueva-solicitud :tipo="$tipo" />
@endsection
