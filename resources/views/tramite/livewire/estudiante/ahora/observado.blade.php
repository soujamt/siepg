{{--
    Una oficina le pidió corregir un documento, traer otros en físico o las dos cosas (Pedido): sus palabras, qué traer y a dónde, y el
    formulario para responder. Si solo son documentos en físico, no hay dónde subir nada: los lleva y avisa.
--}}
@php
    use App\Services\Tramite\Contacto;

    $abierto = $formulario === 'corregir';
    $corta = strtok($pedido->oficina(), ' ');
    $uno = count($pedido->fisico) === 1;
@endphp
@if ($abierto && $pedido->soloFisico())
    <x-tramite.alerta tono="turno" icono="check" etiqueta="form" :titulo="$uno ? '¿Ya entregaste el documento?' : '¿Qué documentos entregaste?'"
        :texto="$uno ? 'Márcalo si ya lo dejaste en la Escuela. ' . $corta . ' comprobará que lo tenga.' : 'Marca los que ya dejaste en la Escuela. ' . $corta . ' comprobará que los tenga.'"
        wire:submit.prevent="enviarCorreccion" wire:key="{{ $clave }}">
        <x-slot name="cuerpo">
            <fieldset class="mb-5">
                <legend class="visually-hidden">Documentos que entregaste</legend>
                @include('tramite.livewire.estudiante.entregados')
            </fieldset>
            <x-tramite.campo :label="'Mensaje para ' . $corta" campo="comentario" para="mensaje-entregados" opcional class="mb-0">
                <x-tramite.input tipo="textarea" id="mensaje-entregados" campo="comentario" wire:model.defer="comentario" rows="2" maxlength="500" class="bg-body"
                    placeholder="Ej.: {{ $uno ? 'lo entregué' : 'los entregué' }} el lunes en la Escuela" />
            </x-tramite.campo>
        </x-slot>
        <x-slot name="pie">
            <x-tramite.boton color="light" icono="x" wire:click="cancelar">Cancelar</x-tramite.boton>
            <x-tramite.boton type="submit" icono="send" target="enviarCorreccion" cargando="Enviando…">Avisar que {{ $uno ? 'lo' : 'los' }} entregué</x-tramite.boton>
        </x-slot>
    </x-tramite.alerta>
@else
    <x-tramite.alerta :tono="$ahora->tono" :titulo="$ahora->titulo" :texto="$ahora->texto" class="grande" wire:key="{{ $clave }}">
        <x-slot name="cuerpo">
            @if (filled($pedido->texto))
                <x-tramite.cita :quien="$pedido->oficina()" :cuando="$pedido->cuando()">{{ $pedido->texto }}</x-tramite.cita>
            @endif
            @if ($pedido->fisico !== [])
                <div @class(['tramite-alerta-columnas pareja', 'mt-7' => filled($pedido->texto)])>
                    <div>
                        <h3 class="tramite-alerta-sub">Qué traer</h3>
                        <ul class="tramite-lista">
                            @foreach ($pedido->fisico as $documento)
                                <li><x-tramite.icon name="file-text" /><span>{{ $documento }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <div>
                        <h3 class="tramite-alerta-sub">A dónde</h3>
                        <ul class="tramite-lista">
                            <li><x-tramite.icon name="map-pin" /><span><b>{{ $pedido->oficina() }} de la Escuela de Posgrado</b><br>{{ Contacto::DIRECCION }}</span></li>
                            <li><x-tramite.icon name="mail" /><span>¿Dudas? Escribe a <a href="mailto:{{ Contacto::MESA_DE_PARTES }}">{{ Contacto::MESA_DE_PARTES }}</a>.</span></li>
                        </ul>
                    </div>
                </div>
            @endif
            @if ($abierto)
                @include('tramite.livewire.estudiante.corregir')
            @endif
        </x-slot>
        @unless ($abierto)
            @if ($pedido->soloFisico())
                <x-slot name="queda">Cuando {{ $uno ? 'lo entregues' : 'los entregues' }}, avísalo aquí: tu trámite sigue cuando {{ $corta }} lo sepa.</x-slot>
            @elseif ($pedido->fisico !== [])
                <x-slot name="queda">Primero trae {{ $uno ? 'el documento' : 'los documentos' }}: la corrección y el aviso se envían juntos.</x-slot>
            @endif
            <x-slot name="pie">
                @if ($pedido->soloFisico())
                    <x-tramite.boton color="danger" icono="check" wire:click="abrir('corregir')">Ya {{ $uno ? 'lo' : 'los' }} entregué</x-tramite.boton>
                @else
                    <x-tramite.boton color="danger" icono="upload" wire:click="abrir('corregir')">Corregir ahora</x-tramite.boton>
                @endif
            </x-slot>
        @endunless
    </x-tramite.alerta>
@endif
