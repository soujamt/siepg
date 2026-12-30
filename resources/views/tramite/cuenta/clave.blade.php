{{-- Se abre con el enlace del correo: su dirección lleva la clave para cambiar la contraseña, y no debe salir de aquí. --}}
@extends('tramite.layouts.registro')

@section('titulo', 'Crea tu contraseña nueva')

@push('estilos')
    <meta name="referrer" content="same-origin" />
    <meta name="robots" content="noindex" />
@endpush

@section('content')
    <livewire:tramite.cuenta.clave-nueva :token="$token" />
@endsection
