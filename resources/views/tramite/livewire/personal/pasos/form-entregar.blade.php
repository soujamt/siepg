{{-- Secretaría: a quién se la entrega. Si es otra persona, deja su nombre y su documento. --}}
<x-tramite.alerta etiqueta="form" tono="turno" icono="package" titulo="¿Quién recibe la constancia?" texto="Pídele su DNI antes de entregársela."
    wire:key="{{ $clave }}" wire:submit.prevent="enviar">
    <x-slot name="cuerpo">
        <fieldset class="tramite-quien"><legend class="visually-hidden">Quién la recibe</legend>
            <label class="tramite-check"><input class="form-check-input" type="radio" name="recibe" value="titular" wire:model.defer="recibe">
                <span class="texto">{{ $expediente->nombreEstudiante() }}<span class="dato cifra"><span class="sep"> · </span>{{ \App\Services\Tramite\Identidad::de($expediente->persona) }}</span></span></label>
            <label class="tramite-check"><input class="form-check-input" type="radio" name="recibe" value="otra" wire:model.defer="recibe"><span class="texto">Otra persona</span></label>
            <div class="otra">
                <div><label class="form-label fs-6 fw-semibold text-gray-900 required" for="recibe-nombre">Nombre completo</label>
                    <x-tramite.input id="recibe-nombre" wire:model.defer="recibeNombre" maxlength="{{ \App\Http\Livewire\Tramite\Personal\DetalleExpediente::LARGO_NOMBRE }}" autocomplete="off" />
                    <x-tramite.error campo="recibeNombre" /></div>
                <div><label class="form-label fs-6 fw-semibold text-gray-900 required" for="recibe-dni">DNI</label>
                    <x-tramite.input id="recibe-dni" wire:model.defer="recibeDni" class="cifra" maxlength="12" autocomplete="off" />
                    <x-tramite.error campo="recibeDni" /></div>
            </div>
        </fieldset>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton type="submit" icono="package" target="enviar" cargando="Registrando…">Registrar entrega</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
