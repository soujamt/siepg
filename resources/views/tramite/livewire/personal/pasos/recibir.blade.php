{{-- Secretaría: recibir la solicitud u observarla. Si ya la corrigieron, con lo que pidió y lo que le respondieron. --}}
@php($corregida = $ultimo?->accion === \App\Enums\Tramite\AccionMovimiento::Subsanar && $pedido)
<x-tramite.alerta tono="turno" icono="inbox" wire:key="{{ $clave }}"
    :titulo="$corregida ? $corto . ' corrigió lo que observaste' : 'Comprueba el pago y los documentos'"
    :texto="$corregida
        ? 'Comprueba que lo que envió corresponda a la ' . $tipo . '. Si está bien, recíbela: pasa a Coordinación Académica.'
        : 'Si corresponden a la ' . $tipo . ', recíbela: pasa a Coordinación Académica. Si algo está mal, obsérvala.'">
    @if ($corregida)
        <x-slot name="cuerpo">@include('tramite.livewire.personal.aviso-estudiante')</x-slot>
    @endif
    <x-slot name="acciones">
        <x-tramite.boton color="light-danger" icono="message-report" wire:click="abrir('observar-recepcion')">Observar</x-tramite.boton>
        <x-tramite.boton-pregunta accion="recibir" icono="circle-check" cargando="Recibiendo…" pregunta="¿Recibir la solicitud?"
            texto="Pasará a Coordinación Académica para la revisión académica." si="Sí, recibir">Recibir y enviar a Coordinación</x-tramite.boton-pregunta>
    </x-slot>
</x-tramite.alerta>
