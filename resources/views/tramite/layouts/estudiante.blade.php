{{--
    Layout del estudiante en el módulo de trámites.
    La página indica la opción activa definiendo $menuActivo = 'tramites'.
--}}
@extends('tramite.layouts.base')

@php($menuActivo = $menuActivo ?? '')

@section('menu')
    <x-tramite.menu-item href="#" icon="home" titulo="Mis trámites" :active="$menuActivo === 'tramites'" />
    <x-tramite.menu-item href="#" icon="file-added" titulo="Nueva solicitud" :active="$menuActivo === 'nueva'" />
    <x-tramite.menu-item href="#" icon="document" titulo="Mis constancias" :active="$menuActivo === 'constancias'" />

    <x-tramite.menu-heading>Plataforma</x-tramite.menu-heading>
    <x-tramite.menu-item href="{{ route('plataforma.pago') }}" icon="wallet" titulo="Mis pagos" />
    <x-tramite.menu-item href="{{ route('plataforma.perfil') }}" icon="profile-circle" titulo="Mi perfil" />
@endsection

@section('sidebar-footer')
    <a href="{{ route('plataforma.inicio') }}"
        class="btn btn-flex flex-center btn-custom btn-primary overflow-hidden text-nowrap px-0 h-40px w-100">
        <span class="btn-label">Volver a la plataforma</span>
        <x-tramite.icon name="exit-left" class="btn-icon fs-2 m-0" />
    </a>
@endsection
