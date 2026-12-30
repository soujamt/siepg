{{-- El registro corto. Se llega desde «Crea una para tus trámites», en el ingreso de la Plataforma del Estudiante. --}}
@extends('tramite.layouts.registro')

@section('titulo', 'Crea tu cuenta')

@section('content')
    <livewire:tramite.cuenta.crear />
@endsection
