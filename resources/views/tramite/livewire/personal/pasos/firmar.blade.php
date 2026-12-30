{{-- Secretaría: la constancia está con el director. El día que se genera toca imprimirla; después, registrar que volvió firmada. --}}
@php
    $constancia = $expediente->constancia;
    $hoy = $expediente->emitido_at?->isToday() ?? true;
    $avisa = \App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente);
@endphp
<x-tramite.alerta tono="turno" icono="signature" wire:key="{{ $clave }}"
    :titulo="$hoy ? 'Imprímela y llévala a firma del director' : '¿Ya volvió firmada?'"
    :texto="$hoy
        ? 'Es la constancia N° ' . $constancia?->numero . '. Cuando vuelva firmada, regístralo: ' . ($avisa ? 'a ' . $corto . ' le llega un correo para que la recoja.' : $corto . ' lo verá en su trámite.')
        : 'Es la constancia N° ' . $constancia?->numero . '. Regístralo: ' . ($avisa ? 'a ' . $corto . ' le llega un correo.' : $corto . ' lo verá en su trámite.')">
    <x-slot name="acciones">
        @unless ($hoy)
            @include('tramite.livewire.personal.imprimir', ['color' => 'light-primary'])
        @endunless
        <x-tramite.boton-pregunta accion="firmar" icono="signature" :color="$hoy ? 'light-primary' : 'primary'" cargando="Registrando…" pregunta="¿Registrar la firma?"
            :texto="$avisa ? 'A ' . $corto . ' le llegará un correo para que la recoja.' : $corto . ' verá en su trámite que ya puede recogerla: no tiene un correo registrado.'"
            si="Sí, registrar">Registrar firma</x-tramite.boton-pregunta>
        @if ($hoy)
            @include('tramite.livewire.personal.imprimir', ['color' => 'primary'])
        @endif
    </x-slot>
</x-tramite.alerta>
