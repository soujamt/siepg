{{--
    Paso 2: qué estudió. El código se busca con su nombre en la lista de la Escuela: si hay uno, ya está; si hay más, elige; si no hay, lo
    escribe o lo deja para que Secretaría lo complete. Usa $codigos.
--}}
@php
    use App\Http\Livewire\Tramite\Cuenta\Crear;
    use App\Services\Tramite\ProgramasDeLaEscuela;
    use App\Services\Tramite\Texto;

    $encontrado = $codigos->count() === 1 && ! $noEsMio;
    $varios = $codigos->count() > 1;
    $siNoLoSabe = 'Está en tu récord académico; si no lo tienes a la mano, sigue: Secretaría lo completa.';
@endphp
<h1 class="registro-titulo" tabindex="-1" data-registro-titulo>¿Qué estudiaste?</h1>
<p class="registro-texto">El programa que debe decir tu constancia.</p>

@if ($fueraDeLista)
    <x-tramite.cuenta.campo id="programa" etiqueta="Programa" wire:model.defer="escrito" maxlength="200" ayuda="Escríbelo como está en tu récord académico.">
        <x-slot name="enlace"><button type="button" class="acceso-enlace" wire:click="escribirPrograma(false)">Volver a la lista</button></x-slot>
    </x-tramite.cuenta.campo>
@else
    <x-tramite.cuenta.campo id="programa" etiqueta="Programa" control="select" wire:model.defer="programa">
        <option value="">Elige el tuyo</option>
        @foreach (ProgramasDeLaEscuela::nombres() as $id => $nombre)
            <option value="{{ $id }}">{{ $nombre }}</option>
        @endforeach
    </x-tramite.cuenta.campo>
@endif

<x-tramite.cuenta.campo id="ingreso" etiqueta="Año en que ingresaste" control="select" wire:model.defer="ingreso">
    <option value="">Elige el año</option>
    @foreach (ProgramasDeLaEscuela::ingresos() as $valor => $texto)
        <option value="{{ $valor }}">{{ $texto }}</option>
    @endforeach
</x-tramite.cuenta.campo>

@if ($encontrado)
    <div class="registro-campo" wire:key="codigo-encontrado">
        <div class="tramite-doc listo">
            <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="id" /></span>
            <div class="tramite-doc-cuerpo">
                <div class="tramite-doc-titulo">Tu código<x-tramite.badge tono="success" icono="check" class="fw-semibold">Encontrado</x-tramite.badge></div>
                <div class="tramite-doc-texto"><b class="text-gray-900">{{ $codigos->first()->codigo_estudiante }}</b> · a tu nombre en la lista de la Escuela</div>
            </div>
            <div class="tramite-doc-accion"><x-tramite.boton color="light" tamano="sm" icono="x" wire:click="noEsElMio">No es el mío</x-tramite.boton></div>
        </div>
    </div>
@elseif ($varios)
    <fieldset class="registro-campo" aria-describedby="{{ $errors->has('elegido') ? 'elegido-error ' : '' }}elegido-ayuda" wire:key="codigos-varios">
        <legend class="form-label fs-6 fw-semibold text-gray-900 mb-1">Hay {{ Texto::numero($codigos->count()) }} códigos a tu nombre</legend>
        <div class="form-text mt-0 mb-3" id="elegido-ayuda">Elige el de este programa: está en tu récord académico.</div>
        <div class="registro-elegir" @error('elegido') data-registro-mal @enderror>
            @foreach ($codigos as $uno)
                <x-tramite.casilla type="radio" borde name="elegido" value="{{ $uno->codigo_estudiante }}" wire:model.defer="elegido">{{ $uno->codigo_estudiante }}</x-tramite.casilla>
            @endforeach
            <x-tramite.casilla type="radio" borde name="elegido" value="{{ Crear::NO_SE }}" wire:model.defer="elegido" dato="Secretaría lo completa con tu récord académico.">No sé cuál es</x-tramite.casilla>
        </div>
        @error('elegido')
            <div class="invalid-feedback d-block" id="elegido-error" role="alert">{{ $message }}</div>
        @enderror
    </fieldset>
@else
    <x-tramite.cuenta.campo id="codigo" etiqueta="Tu código" opcional wire:model.defer="codigo" maxlength="20" autocapitalize="characters"
        :ayuda="$noEsMio ? $siNoLoSabe : 'No lo encontramos con tu nombre. ' . $siNoLoSabe" />
@endif

<div class="tramite-navegacion mt-2">
    <x-tramite.boton color="light" tamano="lg" icono="chevron-left" wire:click="atras">Atrás</x-tramite.boton>
    <x-tramite.boton type="submit" tamano="lg" target="continuar" class="fw-semibold">Continuar</x-tramite.boton>
</div>
@unless ($fueraDeLista)
    <div class="registro-pie"><p><button type="button" class="acceso-enlace" wire:click="escribirPrograma(true)">No encuentro mi programa</button></p></div>
@endunless
