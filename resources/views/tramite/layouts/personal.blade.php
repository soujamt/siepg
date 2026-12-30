{{--
    Layout del personal (Secretaría, Coordinación, Contabilidad, Administración) en el módulo de trámites.

    La página indica la opción activa con $menuActivo: 'inicio', 'recepcion', 'evaluacion', 'expedientes', 'constancias',
    'reportes', 'tipos' o 'areas'; y en una bandeja, la pestaña abierta con $menuCola.

    Cada opción se muestra según las políticas (app/Policies/Tramite). El usuario, las colas de cada bandeja, la campanita y
    el enlace de vuelta a SIEPG los pone LayoutPersonal (app/View/Composers/Tramite). Las vistas de muestra, sin sesión,
    definen $tramiteVistaPrevia = true para ver el menú completo.
--}}
@php
    $menuActivo = $menuActivo ?? '';
    $vistaPrevia = $tramiteVistaPrevia ?? false;
    $puede = fn (string $habilidad, ...$argumentos) => $vistaPrevia || Gate::allows($habilidad, $argumentos);
    $inicioSiepg = $tramiteInicioSiepg ?? ($vistaPrevia ? route('administrador.dashboard') : null);
    $conReportes = $puede('tramite.reportes');
    $tramiteRol = 'personal';
@endphp
@extends('tramite.layouts.base')

@section('inicio-url', route('tramite.personal.inicio'))

{{-- La ventanilla responde (App\Services\Tramite\Ventanilla): el buscador que se abre desde cualquier página, también con Ctrl K --}}
@if (! empty($tramiteVentanilla) || $vistaPrevia)
    @section('barra')
        <div class="app-navbar-item">
            <button type="button" class="tramite-buscador" data-ventanilla aria-haspopup="dialog" aria-keyshortcuts="Control+K Meta+K">
                <x-tramite.icon name="search" /><span class="visually-hidden">Buscar: </span><span class="texto">Nombre o DNI</span><kbd aria-hidden="true">Ctrl K</kbd></button>
        </div>
    @endsection
@endif

@section('menu')
    <x-tramite.menu-item :href="route('tramite.personal.inicio')" icon="home" titulo="Inicio" :active="$menuActivo === 'inicio'" relleno />

    @foreach ($tramiteMenu ?? [] as $seccion => $colas)
        <x-tramite.menu-bandeja :seccion="$seccion" :colas="$colas" :activa="$menuActivo === $seccion" :cola="$menuCola ?? null" />
    @endforeach

    {{-- La etiqueta solo va cuando agrupa dos opciones o más: Coordinación y Contabilidad ven una --}}
    @if ($conReportes)
        <x-tramite.menu-heading>Consultas</x-tramite.menu-heading>
    @endif
    @if ($puede('viewAny', \App\Models\Tramite\Expediente::class))
        <x-tramite.menu-item :href="route('tramite.personal.expedientes')" icon="folder" titulo="Expedientes"
            :active="$menuActivo === 'expedientes'" relleno />
    @endif
    @if ($conReportes)
        <x-tramite.menu-item :href="route('tramite.personal.constancias')" icon="file-certificate" titulo="Constancias emitidas"
            :active="$menuActivo === 'constancias'" />
        <x-tramite.menu-item :href="route('tramite.personal.reportes')" icon="chart-bar" titulo="Reportes"
            :active="$menuActivo === 'reportes'" />
    @endif

    @if ($puede('tramite.administrar'))
        <x-tramite.menu-heading>Administración</x-tramite.menu-heading>
        <x-tramite.menu-item :href="route('tramite.personal.tipos')" icon="file-settings" titulo="Tipos de constancia"
            :active="$menuActivo === 'tipos'" />
        <x-tramite.menu-item :href="route('tramite.personal.areas')" icon="users-group" titulo="Personal por área"
            :active="$menuActivo === 'areas'" />
        <x-tramite.menu-item :href="route('administrador.concepto-pago')" icon="receipt" titulo="Conceptos de pago" fuera />
    @endif
@endsection

@if ($inicioSiepg)
    @section('volver')
        <x-tramite.menu-item :href="$inicioSiepg" icon="arrow-back-up" titulo="Volver a SIEPG" />
    @endsection
@endif
