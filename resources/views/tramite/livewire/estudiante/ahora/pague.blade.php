{{-- Avisa que ya pagó. Le muestra lo que debía y el pago que registró, para que avise cuando Contabilidad ya pueda verlo. --}}
<x-tramite.alerta tono="turno" icono="send" etiqueta="form" titulo="¿Ya pagaste? Avísale a Contabilidad"
    texto="Volverá a revisar tus pagos. Hazlo cuando tu pago ya figure validado en Mis pagos." wire:submit.prevent="avisarPago" wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        <dl class="tramite-respuesta">
            <div><dt>Te faltaba pagar</dt>@include('tramite.livewire.personal.lo-que-debia')</div>
            <div><dt>{{ $pagos->count() > 1 ? 'Tus pagos en Mis pagos' : 'Tu pago en Mis pagos' }}</dt>
                @forelse ($pagos as $pago)
                    @include('tramite.livewire.personal.pago-registrado', ['comoDocumento' => false, 'puedeValidar' => false])
                @empty
                    <dd>No figura ninguno nuevo
                        <div class="tramite-aclara">Regístralo en <a href="{{ route('plataforma.pago') }}">Mis pagos</a> con el concepto «Costo por Enseñanza» o, si te lo observaron, corrígelo ahí.</div></dd>
                @endforelse
            </div>
        </dl>
        <x-tramite.campo label="Comentario para Contabilidad" campo="comentario" para="comentario-pago" opcional class="mt-7 mb-0">
            <x-tramite.input tipo="textarea" id="comentario-pago" campo="comentario" wire:model.defer="comentario" rows="2" maxlength="500" class="bg-body" placeholder="Cuándo y cómo pagaste" />
        </x-tramite.campo>
    </x-slot>
    <x-slot name="pie">
        <x-tramite.boton color="light" icono="x" wire:click="cancelar">Cancelar</x-tramite.boton>
        <x-tramite.boton type="submit" icono="send" target="avisarPago" cargando="Avisando…">Avisar a Contabilidad</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
