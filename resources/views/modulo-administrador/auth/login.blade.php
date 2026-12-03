@extends('layouts.acceso', ['login' => 'personal'])
@section('titulo', 'Iniciar sesión · SIEPG')
@section('content')
    @livewire('modulo-administrador.auth.login')
@endsection
