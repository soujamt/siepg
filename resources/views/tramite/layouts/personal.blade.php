{{--
    Layout del personal (Secretaría, Coordinación, Contabilidad, Administrador) en el módulo de trámites.
    La página indica la opción activa definiendo $menuActivo = 'bandeja'.
    Pendiente: mostrar cada opción según el rol del usuario cuando se conecte la autenticación.
--}}
@extends('tramite.layouts.base')

@php($menuActivo = $menuActivo ?? '')

@section('menu')
    <x-tramite.menu-item href="#" icon="home" titulo="Bandeja de entrada" :active="$menuActivo === 'bandeja'"
        :badge="$bandejaPendientes ?? null" />
    <x-tramite.menu-item href="#" icon="folder" titulo="Expedientes" :active="$menuActivo === 'expedientes'" />
    <x-tramite.menu-item href="#" icon="document" titulo="Constancias emitidas" :active="$menuActivo === 'constancias'" />
    <x-tramite.menu-item href="#" icon="chart-simple" titulo="Reportes" :active="$menuActivo === 'reportes'" />

    <x-tramite.menu-heading>Administración</x-tramite.menu-heading>
    <x-tramite.menu-item href="#" icon="setting-2" titulo="Tipos de constancia" :active="$menuActivo === 'tipos'" />
    <x-tramite.menu-item href="{{ route('administrador.concepto-pago') }}" icon="dollar" titulo="Conceptos de pago" :active="$menuActivo === 'conceptos'" />
@endsection

@section('sidebar-footer')
    <a href="{{ route('administrador.dashboard') }}"
        class="btn btn-flex flex-center btn-custom btn-primary overflow-hidden text-nowrap px-0 h-40px w-100">
        <span class="btn-label">Volver a SIEPG</span>
        <x-tramite.icon name="exit-left" class="btn-icon fs-2 m-0" />
    </a>
@endsection
