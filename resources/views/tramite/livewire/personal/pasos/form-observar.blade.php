{{--
    Observar: qué tiene que corregir el estudiante. Marca los documentos con el problema (solo esos los reemplaza) y, en
    Coordinación, los de su carpeta de ingreso que tiene que traer en físico: con alguno marcado, el texto es opcional.
--}}
@php
    $recepcion = $formulario === 'observar-recepcion';
    $avisa = \App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente);
@endphp
<x-tramite.alerta etiqueta="form" tono="turno" icono="message-report" wire:key="{{ $clave }}" wire:submit.prevent="enviar"
    :titulo="'¿Qué debe corregir ' . $corto . '?'"
    :texto="($avisa ? 'Lo verá en su trámite y le llegará por correo.' : 'Lo verá en su trámite: no tiene un correo registrado.') . ($recepcion ? ' La solicitud se queda en Recepción hasta que la corrija.' : '')">
    <x-slot name="cuerpo">
        <fieldset class="mb-5">
            <legend class="form-label fs-6 fw-semibold text-gray-900 mb-1">Documento con el problema <span class="text-muted fw-normal">(opcional)</span></legend>
            <div class="tramite-checks juntas">
                @foreach ($expediente->requisitosPedidos() as $requisito)
                    <x-tramite.casilla wire:model.defer="requisitos" value="{{ $requisito->codigo }}" id="con-problema-{{ $requisito->codigo }}">{{ $requisito->nombre }}</x-tramite.casilla>
                @endforeach
            </div>
            <div class="text-muted fs-7 mt-1">Solo tendrá que reemplazar el que marques.</div>
        </fieldset>
        {{-- Con un documento de la carpeta marcado, el texto deja de ser obligatorio (.con-carpeta y .sin-carpeta, en tramite.css) --}}
        <label for="observacion" class="form-label fs-6 fw-semibold text-gray-900">Qué falta o qué está mal<span class="sin-carpeta required"></span><span class="con-carpeta text-muted fw-normal"> (opcional)</span></label>
        <x-tramite.input tipo="textarea" id="observacion" wire:model.defer="texto" rows="3" maxlength="1000" aria-describedby="observacion-ayuda" />
        <x-tramite.error campo="texto" />
        <div class="text-muted fs-7 mt-2" id="observacion-ayuda"><span class="sin-carpeta">Escríbelo como se lo dirías en ventanilla: verá este texto tal cual.</span><span class="con-carpeta">Va antes de la lista. Puedes dejarlo en blanco: la lista ya dice qué falta.</span></div>
        @unless ($recepcion)
            @include('tramite.livewire.personal.carpeta-de-ingreso')
        @endunless
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton type="submit" color="danger" icono="send" target="enviar" cargando="Enviando…">Enviar observación</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
