{{--
    Layout del estudiante en el módulo de trámites.
    La página indica la opción activa con $menuActivo: 'tramites' o 'nueva'.
    El nombre del estudiante y sus avisos los pone LayoutEstudiante (app/View/Composers/Tramite).
--}}
@extends('tramite.layouts.base')

@php($menuActivo = $menuActivo ?? '')

@section('inicio-url', route('tramite.estudiante.inicio'))
@section('notificaciones-url', route('tramite.estudiante.inicio'))

@section('menu')
    <x-tramite.menu-item :href="route('tramite.estudiante.inicio')" icon="home" titulo="Mis trámites" :active="$menuActivo === 'tramites'" />
    <x-tramite.menu-item :href="route('tramite.estudiante.nueva')" icon="file-plus" titulo="Nueva solicitud" :active="$menuActivo === 'nueva'" />

    <x-tramite.menu-heading>Plataforma</x-tramite.menu-heading>
    <x-tramite.menu-item :href="route('plataforma.pago')" icon="wallet" titulo="Mis pagos" />
    <x-tramite.menu-item :href="route('plataforma.perfil')" icon="user-circle" titulo="Mi perfil" />
@endsection

@section('usuario-menu')
    <div class="menu-item px-3">
        <a href="{{ route('plataforma.perfil') }}" class="menu-link px-5">
            <span class="menu-icon"><x-tramite.icon name="user-circle" class="fs-3" /></span>
            <span class="menu-title">Mi perfil</span>
        </a>
    </div>
    <div class="menu-item px-3">
        <a href="{{ route('plataforma.inicio') }}" class="menu-link px-5">
            <span class="menu-icon"><x-tramite.icon name="arrow-out-left-square-half" class="fs-3" /></span>
            <span class="menu-title">Volver a la plataforma</span>
        </a>
    </div>
@endsection

@section('sidebar-footer')
    <a href="{{ route('plataforma.inicio') }}"
        class="btn btn-flex flex-center btn-custom btn-primary overflow-hidden text-nowrap px-0 h-40px w-100">
        <span class="btn-label">Volver a la plataforma</span>
        <x-tramite.icon name="arrow-out-left-square-half" class="btn-icon fs-2 m-0" />
    </a>
@endsection
