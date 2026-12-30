{{--
    Documentos de la carpeta de ingreso que Coordinación puede pedir al observar (App\Services\Tramite\CarpetaDeIngreso). El estudiante los
    trae en físico; en su trámite y en el correo los ve en lista, debajo de la observación.
--}}
@php($deIngreso = \App\Services\Tramite\CarpetaDeIngreso::documentos($expediente->estudios()->programa))
<details class="tramite-mas mt-5" wire:ignore.self @if ($documentosIngreso) open @endif>
    <summary>Pedir documentos de su carpeta de ingreso<x-tramite.icon name="chevron-down" /></summary>
    <p class="fs-7 text-muted mt-3 mb-2">Los trae en físico a la Escuela de Posgrado y avisa en su trámite cuando los entregue.</p>
    <div class="tramite-checks">
        @foreach ($deIngreso as $codigo => [, , $documento])
            <x-tramite.casilla wire:model.defer="documentosIngreso" value="{{ $codigo }}" id="carpeta-{{ $codigo }}" data-carpeta>{{ $documento }}</x-tramite.casilla>
        @endforeach
    </div>
</details>
