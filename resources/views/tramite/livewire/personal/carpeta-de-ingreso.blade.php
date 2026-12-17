{{--
    Documentos de la carpeta de ingreso que Coordinación puede pedir al observar (App\Services\Tramite\CarpetaDeIngreso).
    El estudiante los trae en físico; en su trámite y en el correo los ve en lista, debajo de la observación.
--}}
@php
    $documentosDeIngreso = \App\Services\Tramite\CarpetaDeIngreso::documentos($expediente->admitido?->programa_proceso?->programa_plan?->programa);
@endphp
<fieldset class="mb-5" wire:key="carpeta-de-ingreso">
    <legend class="form-label fs-6 fw-semibold mb-1">Documentos de la carpeta de ingreso que faltan
        <span class="tramite-sub fw-semibold">(opcional)</span></legend>
    <p class="fs-7 tramite-sub mb-4">Se le pedirá traerlos en físico a la Escuela de Posgrado y avisar en su trámite cuando los entregue.</p>
    <div class="row g-3">
        @foreach ($documentosDeIngreso as $codigo => [$corto, $documento])
            <div class="col-md-6">
                <label class="form-check form-check-custom form-check-solid align-items-start gap-3">
                    <input class="form-check-input mt-1 flex-none" type="checkbox" value="{{ $codigo }}" wire:model.defer="documentosIngreso">
                    <span class="form-check-label fw-semibold text-gray-900 ms-0">{{ $documento }}</span>
                </label>
            </div>
        @endforeach
    </div>
</fieldset>
