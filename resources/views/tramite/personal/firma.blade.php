{{-- Firma del responsable de un área (Administración). El contenido es el componente tramite.personal.subir-firma. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'areas';
    $migaActual = 'Firma de '.$area->nombre;
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Administración' => null, 'Personal por área' => route('tramite.personal.areas')];
    $tramiteVolver = ['texto' => 'Personal por área', 'url' => route('tramite.personal.areas')];
@endphp

@section('title', 'Firma del responsable · '.$area->nombre)
@section('titulo', 'Firma del responsable de '.$area->nombre)
@section('descripcion', 'Es opcional. Con su firma cargada, los informes del área salen firmados; sin ella, se firman a mano.')

@section('content')
    <livewire:tramite.personal.subir-firma :area="$area" />
@endsection
