{{--
    Campos del informe en los formularios de DetalleExpediente que lo generan (sin deuda, con deuda, informe).
    Usa $informe (Informes::borrador), $claseInforme, $sufijoInforme, $editables y $faltaEnInforme (lo que
    Administración aún no registra: el informe saldría sin eso y ya no cambia).
--}}
@php
    $etiquetas = ['para' => 'Para', 'asunto' => 'Asunto', 'analisis' => 'Análisis', 'conclusion' => 'Conclusión', 'recomendacion' => 'Recomendación'];
    $filas = ['para' => 2, 'asunto' => 2, 'analisis' => 4, 'conclusion' => 3, 'recomendacion' => 3];
    $largos = ['para' => 255, 'asunto' => 255, 'analisis' => 3000, 'conclusion' => 1500, 'recomendacion' => 1500];
@endphp
<div class="row g-5 mb-5" wire:key="campos-informe-{{ $claseInforme->value }}">
    @if ($faltaEnInforme)
        <div class="col-12">
            <div class="tramite-nota tono-ambar" role="note">
                <x-tramite.icon name="alert-triangle" />
                <span>
                    <strong>{{ count($faltaEnInforme) === 1 ? 'Falta un dato' : 'Faltan datos' }} de Administración.</strong> Aún no registra {{ implode(' ni ', $faltaEnInforme) }} en
                    Personal por área. Si generas el informe ahora, saldrá sin {{ count($faltaEnInforme) === 1 ? 'él' : 'ellos' }}
                    y ya no cambia.
                </span>
            </div>
        </div>
    @endif
    <div class="col-sm-6">
        <x-tramite.campo label="Número del informe" campo="informe.correlativo" :requerido="true" para="informe-numero" class="mb-0"
            ayuda="Lo propone el sistema: el siguiente del año. Puedes cambiarlo si continúas una numeración.">
            <div class="input-group input-group-solid">
                <x-tramite.input id="informe-numero" wire:model.defer="informe.correlativo" inputmode="numeric" maxlength="4" class="fw-bold" />
                <span class="input-group-text fw-bold text-gray-700">{{ $sufijoInforme }}</span>
            </div>
        </x-tramite.campo>
    </div>
    <div class="col-sm-6">
        <x-tramite.campo label="Fecha" campo="informe.fecha" :requerido="true" para="informe-fecha" class="mb-0">
            <x-tramite.input id="informe-fecha" type="date" wire:model.defer="informe.fecha"
                max="{{ now()->toDateString() }}" min="{{ $expediente->created_at->toDateString() }}" />
        </x-tramite.campo>
    </div>
    @foreach ($editables as $campo)
        <div class="col-12">
            <x-tramite.campo :label="$etiquetas[$campo]" campo="informe.{{ $campo }}" :requerido="true" para="informe-{{ $campo }}" class="mb-0">
                <x-tramite.input tipo="textarea" id="informe-{{ $campo }}" wire:model.defer="informe.{{ $campo }}"
                    rows="{{ $filas[$campo] }}" maxlength="{{ $largos[$campo] }}" />
            </x-tramite.campo>
        </div>
    @endforeach
    @if ($claseInforme === \App\Enums\Tramite\ClaseInforme::Direccion)
        <div class="col-12">
            <x-tramite.campo campo="informe.confirmado" class="mb-0">
                <label class="form-check form-check-custom form-check-solid align-items-start gap-3">
                    <input class="form-check-input mt-1 @error('informe.confirmado') is-invalid @enderror" type="checkbox" wire:model.defer="informe.confirmado">
                    <span class="form-check-label fw-semibold text-gray-900 ms-0">El estudiante no tiene documentos administrativos pendientes de regularizar</span>
                </label>
            </x-tramite.campo>
        </div>
    @endif
    <div class="col-12">
        <p class="text-gray-600 fs-7 mb-0">
            @php($fijos = collect(['antecedentes' => 'los antecedentes', 'analisis' => 'el análisis', 'recomendacion' => 'la recomendación'])->except($editables)->push('la firma')->values())
            {{ Str::ucfirst($fijos->slice(0, -1)->implode(', ')) }} y {{ $fijos->last() }} los completa el sistema
            con los datos del expediente. Lo firma el responsable del área; si tiene su firma cargada, sale firmado.
        </p>
    </div>
</div>
