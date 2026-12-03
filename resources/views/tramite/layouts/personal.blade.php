{{--
    Layout del personal (Secretaría, Coordinación, Contabilidad, Administración) en el módulo de trámites.
    La página indica la opción activa con $menuActivo: 'inicio', 'recepcion', 'evaluacion', 'expedientes', 'constancias',
    'reportes', 'tipos' o 'areas'. El menú va en grupos: Bandejas (trabajo diario), Consultas y Administración.

    Cada opción se muestra según las políticas (app/Policies/Tramite). El usuario, los pendientes de cada
    bandeja y el enlace de vuelta a SIEPG los pone LayoutPersonal (app/View/Composers/Tramite).
    Las vistas de muestra, sin sesión, definen $tramiteVistaPrevia = true para ver el menú completo.
--}}
@extends('tramite.layouts.base')

@php
    $menuActivo = $menuActivo ?? '';
    $vistaPrevia = $tramiteVistaPrevia ?? false;
    $pendientes = $tramitePendientes ?? [];
    $puede = fn (string $habilidad, ...$argumentos) => $vistaPrevia || Gate::allows($habilidad, $argumentos);
    $inicioSiepg = $tramiteInicioSiepg ?? ($vistaPrevia ? route('administrador.dashboard') : null);
@endphp

@section('inicio-url', route('tramite.personal.inicio'))
@section('notificaciones-url', route('tramite.personal.inicio'))

@section('menu')
    <x-tramite.menu-item :href="route('tramite.personal.inicio')" icon="home" titulo="Inicio" :active="$menuActivo === 'inicio'" />

    @if ($puede('tramite.recepcion') || $puede('tramite.evaluacion'))
        <x-tramite.menu-heading>Bandejas</x-tramite.menu-heading>
        @if ($puede('tramite.recepcion'))
            <x-tramite.menu-item :href="route('tramite.personal.recepcion')" icon="inbox" titulo="Bandeja de Secretaría"
                :active="$menuActivo === 'recepcion'" :badge="$pendientes['recepcion'] ?? null" contador="recepcion" />
        @endif
        @if ($puede('tramite.evaluacion'))
            <x-tramite.menu-item :href="route('tramite.personal.evaluacion')" icon="clipboard-detail" titulo="Por evaluar"
                :active="$menuActivo === 'evaluacion'" :badge="$pendientes['evaluacion'] ?? null" contador="evaluacion" />
        @endif
    @endif

    <x-tramite.menu-heading>Consultas</x-tramite.menu-heading>
    @if ($puede('viewAny', \App\Models\Tramite\Expediente::class))
        <x-tramite.menu-item :href="route('tramite.personal.expedientes')" icon="folder" titulo="Expedientes"
            :active="$menuActivo === 'expedientes'" />
    @endif
    @if ($puede('tramite.reportes'))
        <x-tramite.menu-item :href="route('tramite.personal.constancias')" icon="book-bookmark" titulo="Constancias emitidas"
            :active="$menuActivo === 'constancias'" />
        <x-tramite.menu-item :href="route('tramite.personal.reportes')" icon="chart-bar-columns" titulo="Reportes"
            :active="$menuActivo === 'reportes'" />
    @endif

    @if ($puede('tramite.administrar'))
        <x-tramite.menu-heading>Administración</x-tramite.menu-heading>
        <x-tramite.menu-item :href="route('tramite.personal.tipos')" icon="file-cog" titulo="Tipos de constancia"
            :active="$menuActivo === 'tipos'" />
        <x-tramite.menu-item :href="route('tramite.personal.areas')" icon="group" titulo="Personal por área"
            :active="$menuActivo === 'areas'" />
        <x-tramite.menu-item :href="route('administrador.concepto-pago')" icon="dollar-circle" titulo="Conceptos de pago" />
    @endif
@endsection

@section('usuario-menu')
    @if ($inicioSiepg)
        <div class="menu-item px-3">
            <a href="{{ $inicioSiepg }}" class="menu-link px-5">
                <span class="menu-icon"><x-tramite.icon name="arrow-out-left-square-half" class="fs-3" /></span>
                <span class="menu-title">Volver a SIEPG</span>
            </a>
        </div>
    @endif
@endsection

@section('sidebar-footer')
    @if ($inicioSiepg)
        <a href="{{ $inicioSiepg }}"
            class="btn btn-flex flex-center btn-custom btn-primary overflow-hidden text-nowrap px-0 h-40px w-100">
            <span class="btn-label">Volver a SIEPG</span>
            <x-tramite.icon name="arrow-out-left-square-half" class="btn-icon fs-2 m-0" />
        </a>
    @endif
@endsection
