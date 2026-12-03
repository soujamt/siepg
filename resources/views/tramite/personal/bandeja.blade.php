{{-- Bandejas del personal (recepción, evaluación y expedientes). El contenido es el componente tramite.personal.bandeja. --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = $seccion;
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), ($seccion === 'expedientes' ? 'Consultas' : 'Bandejas') => null];
@endphp

@section('title', $titulo)
@section('titulo', $titulo)
@section('descripcion', $descripcion)

@section('content')
    <livewire:tramite.personal.bandeja :seccion="$seccion" />
@endsection
