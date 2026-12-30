{{-- Se anuló su solicitud: por qué, en palabras de la oficina, y qué puede hacer. Su pago quedó libre: puede pedirla de nuevo. --}}
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Texto;

    // Puede que la Escuela ya no la ofrezca
    $disponible = $expediente->tipo()->disponibles()->exists();
@endphp
<x-tramite.alerta :tono="$ahora->tono" :titulo="$ahora->titulo" :texto="$ahora->texto" class="grande" wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        @if (filled($expediente->motivo_anulacion))
            <x-tramite.cita :quien="$expediente->areaQueAnulo()?->oficina() ?? 'Escuela de Posgrado'" :cuando="$expediente->anulado_at">{{ $expediente->motivo_anulacion }}</x-tramite.cita>
        @endif
        <ul class="tramite-lista en-dos mt-7">
            <li><x-tramite.icon name="credit-card" /><span><b>Tu pago de {{ Texto::soles($expediente->pago?->pago_monto ?? $expediente->monto) }} quedó libre.</b><br>Si todavía la necesitas, pídela de nuevo: no pagas otra vez.</span></li>
            <li><x-tramite.icon name="mail" /><span><b>¿Fue un error o tienes dudas?</b><br>Escribe a <a href="mailto:{{ Contacto::MESA_DE_PARTES }}">{{ Contacto::MESA_DE_PARTES }}</a>.</span></li>
        </ul>
    </x-slot>
    @if ($disponible)
        <x-slot name="pie">
            <x-tramite.enlace :href="route('tramite.estudiante.nueva', ['tipo' => $expediente->id_tramite_tipo])" icono="file-plus" color="light-primary">Pedirla de nuevo</x-tramite.enlace>
        </x-slot>
    @endif
</x-tramite.alerta>
