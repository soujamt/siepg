@extends('layouts.acceso', ['login' => 'estudiantes'])
@section('titulo', 'Iniciar sesión · Plataforma del Estudiante')
@section('content')
    @livewire('modulo-plataforma.auth.login')
@endsection
