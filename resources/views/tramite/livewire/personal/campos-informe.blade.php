{{--
    El número, la fecha y los párrafos que se pueden cambiar de un informe, en los formularios de DetalleExpediente que lo generan.
    Usa $informe (Informes::borrador), $claseInforme, $sufijoInforme, $editables y $faltaEnInforme (lo que Administración todavía no
    registra: el informe saldría sin eso y ya no cambia).
--}}
@php
    use App\Enums\Tramite\ClaseInforme;

    $direccion = $claseInforme === ClaseInforme::Direccion;
    // Campo => [etiqueta, filas (1: de una línea), largo]
    $parrafos = [
        'para' => ['Para', 2, 255],
        'asunto' => ['Asunto', 1, 255],
        'analisis' => ['Análisis', 4, 3000],
        'conclusion' => ['Conclusión', $direccion ? 4 : 2, 1500],
        'recomendacion' => ['Recomendación', 4, 1500],
    ];
    $fijos = array_values(array_diff_key(['antecedentes' => 'los antecedentes', 'analisis' => 'el análisis', 'recomendacion' => 'la recomendación'], array_flip($editables)));
    $anio = (int) substr((string) ($informe['fecha'] ?? now()->toDateString()), 0, 4);
@endphp
@if ($faltaEnInforme)
    @php($uno = count($faltaEnInforme) === 1)
    <p class="tramite-ojo mb-6"><x-tramite.icon name="alert-triangle" /><span><b>{{ $uno ? 'Falta' : 'Faltan' }} {{ \App\Services\Tramite\Texto::enumerar($faltaEnInforme) }}.</b>
        Si generas el informe ahora, sale sin {{ $uno ? 'ese dato' : 'esos datos' }} y ya no cambia. {{ $uno ? 'Lo' : 'Los' }} registra Administración, en «Personal por área».</span></p>
@endif
<div class="row g-5" wire:key="campos-informe-{{ $claseInforme->value }}">
    <div class="col-sm-6">
        <label class="form-label fs-6 fw-semibold text-gray-900 required" for="informe-numero">Número del informe</label>
        <div class="input-group">
            <x-tramite.input id="informe-numero" wire:model.defer="informe.correlativo" inputmode="numeric" maxlength="4" class="fw-bold cifra" aria-describedby="informe-sufijo informe-ayuda" />
            <span class="input-group-text fw-bold text-gray-700" id="informe-sufijo">{{ $sufijoInforme }}</span>
        </div>
        <x-tramite.error campo="informe.correlativo" />
        <div class="form-text" id="informe-ayuda">{{ (int) ($informe['propuesto'] ?? 0) === 1 ? "El primero de {$anio}: la numeración vuelve a empezar cada año." : 'El siguiente del año. Cámbialo si continúas otra numeración.' }}</div>
    </div>
    <div class="col-sm-6">
        <label class="form-label fs-6 fw-semibold text-gray-900 required" for="informe-fecha">Fecha</label>
        <x-tramite.input id="informe-fecha" type="date" wire:model.defer="informe.fecha" class="cifra" max="{{ now()->toDateString() }}" min="{{ $expediente->created_at->toDateString() }}" />
        <x-tramite.error campo="informe.fecha" />
    </div>
    @foreach ($editables as $campo)
        @php([$etiqueta, $filas, $largo] = $parrafos[$campo])
        <div class="col-12">
            <label class="form-label fs-6 fw-semibold text-gray-900 required" for="informe-{{ $campo }}">{{ $etiqueta }}</label>
            @if ($filas === 1)
                <x-tramite.input id="informe-{{ $campo }}" wire:model.defer="informe.{{ $campo }}" maxlength="{{ $largo }}" />
            @else
                <x-tramite.input tipo="textarea" id="informe-{{ $campo }}" wire:model.defer="informe.{{ $campo }}" rows="{{ $filas }}" maxlength="{{ $largo }}" />
            @endif
            <x-tramite.error campo="informe.{{ $campo }}" />
        </div>
    @endforeach
</div>
@if ($direccion)
    <div class="tramite-confirma mt-5">
        <x-tramite.casilla wire:model.defer="informe.confirmado" id="informe-confirmado" class="{{ $errors->has('informe.confirmado') ? 'is-invalid' : '' }}">{{ $corto }} no tiene documentos administrativos pendientes</x-tramite.casilla>
        <div class="si-no"><span>¿Le falta alguno?</span><x-tramite.boton color="light-danger" tamano="sm" icono="message-report" wire:click="abrir('observar')">Observar</x-tramite.boton></div>
    </div>
    <x-tramite.error campo="informe.confirmado" />
@endif
<p class="text-muted fs-7 mt-4 mb-0">El sistema agrega {{ \App\Services\Tramite\Texto::enumerar([...$fijos, 'la firma del responsable de ' . ($direccion ? 'Coordinación' : 'Contabilidad')]) }}, si la tiene cargada.</p>
