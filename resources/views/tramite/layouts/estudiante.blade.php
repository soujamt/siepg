{{--
    Layout del estudiante en el módulo de trámites.
    La página indica la opción activa con $menuActivo: 'tramites' o 'nueva'.
    El nombre, el programa y los avisos del estudiante los pone LayoutEstudiante (app/View/Composers/Tramite).
--}}
@php
    $menuActivo = $menuActivo ?? '';
    $tramiteRol = 'estudiante';
@endphp
@extends('tramite.layouts.base')

@section('inicio-url', route('tramite.estudiante.inicio'))

@section('menu')
    <x-tramite.menu-item :href="route('tramite.estudiante.inicio')" icon="files" titulo="Mis trámites" :active="$menuActivo === 'tramites'" relleno
        :cantidad="$tramiteAvisos['total'] ?? 0" contador="tramites" />
    <x-tramite.menu-item :href="route('tramite.estudiante.nueva')" icon="file-plus" titulo="Nueva solicitud" :active="$menuActivo === 'nueva'" />

    <x-tramite.menu-heading>Plataforma</x-tramite.menu-heading>
    <x-tramite.menu-item :href="route('plataforma.pago')" icon="credit-card" titulo="Mis pagos" />
    <x-tramite.menu-item :href="route('plataforma.perfil')" icon="user-circle" titulo="Mi perfil" />
@endsection

@section('volver')
    <x-tramite.menu-item :href="route('plataforma.inicio')" icon="arrow-back-up" titulo="Volver a la Plataforma" />
@endsection
