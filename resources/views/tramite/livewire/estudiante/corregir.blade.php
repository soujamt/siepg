{{--
    El formulario con que el estudiante responde lo que le pidieron (App\Http\Livewire\Tramite\Estudiante\RespondePedido): solo los
    documentos que observaron. Va dentro de la alerta que se lo pide, debajo de las palabras de la oficina. Usa $pedido (Pedido).
--}}
@php
    use App\Services\Tramite\AlmacenDocumentos;
    use App\Services\Tramite\Texto;

    $porAdjuntar = $pedido->porAdjuntar();
    // La oficina no marcó cuál: puede cambiar cualquiera, o solo responder
    $cualquiera = $pedido->requisitos->isEmpty();
    $corregido = fn ($requisito) => $requisito->nombre.' corregid'.Texto::terminacion([$requisito->nombre]);
    $hasta = AlmacenDocumentos::tamanoLegible((int) $porAdjuntar->min(fn ($requisito) => $requisito->maximoEnBytes()));
    $varios = $porAdjuntar->count() > 1;
    $corta = strtok($pedido->oficina(), ' ');
@endphp
<form wire:submit.prevent="enviarCorreccion" novalidate>
    @if ($porAdjuntar->isNotEmpty())
        <div class="d-flex flex-column gap-3">
            @foreach ($porAdjuntar as $requisito)
                <x-tramite.archivo :requisito="$requisito" :archivo="$archivos[$requisito->codigo] ?? null" :problema="$problemas[$requisito->codigo] ?? null"
                    :nombre="$corregido($requisito)" :ayuda="false" :opcional="$cualquiera" />
            @endforeach
        </div>
        <div class="text-muted fs-7 mt-2">
            @if ($cualquiera && $varios)
                En PDF, hasta {{ $hasta }} cada uno. Adjunta solo el que corregiste; lo demás de tu solicitud queda igual.
            @elseif ($varios)
                En PDF, hasta {{ $hasta }} cada uno. Reemplazan a los que observaron; lo demás de tu solicitud queda igual.
            @else
                En PDF, hasta {{ $hasta }}. Reemplaza {{ Texto::terminacion([$porAdjuntar->first()->nombre]) === 'a' ? 'a la' : 'al' }} que observaron; lo demás de tu solicitud queda igual.
            @endif
        </div>
    @endif
    @if ($pedido->fisico !== [])
        <fieldset class="mt-7">
            <legend class="form-label fw-semibold fs-6 text-gray-900 mb-1">Documentos en físico</legend>
            <p class="text-muted fs-7 mb-3">Marca los que ya dejaste en la Escuela. {{ $corta }} comprobará que los tenga.</p>
            @include('tramite.livewire.estudiante.entregados')
        </fieldset>
    @endif
    <x-tramite.campo :label="'Mensaje para '.$corta" campo="comentario" para="mensaje-correccion" opcional class="mt-5 mb-0">
        <x-tramite.input tipo="textarea" id="mensaje-correccion" campo="comentario" wire:model.defer="comentario" rows="2" maxlength="500" class="bg-body" />
    </x-tramite.campo>
    <div class="d-flex flex-column flex-sm-row justify-content-end gap-3 mt-7">
        <x-tramite.boton color="light" icono="x" wire:click="cancelar">Cancelar</x-tramite.boton>
        <fieldset class="tramite-si-termino" x-data x-bind:disabled="$store.subidas.hay">
            <x-tramite.boton type="submit" color="danger" icono="send" target="enviarCorreccion" cargando="Enviando…">Enviar corrección</x-tramite.boton>
        </fieldset>
    </div>
</form>
