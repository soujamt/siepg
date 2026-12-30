{{--
    Tipos de constancia (App\Http\Livewire\Tramite\Personal\Tipos): una fila por tipo, en el orden en que los ven los estudiantes.
    El interruptor dice si está publicada y lo cambia: se mueve cuando el servidor lo confirma. Crear y editar se hace en su
    página (tramite.personal.tipos.nuevo/editar).
--}}
@php
    use App\Http\Livewire\Tramite\Personal\Tipos;
    use App\Services\Tramite\Texto;

    $hayPublicadas = $tipos->contains('activo', true);
@endphp
<div>
    @if ($tipos->isEmpty())
        <x-tramite.mensaje icono="certificate" titulo="Todavía no hay ninguna constancia"
            texto="Crea la primera: cuánto cuesta, qué adjunta el estudiante y qué dice. Los estudiantes la verán cuando la publiques.">
            <x-tramite.enlace :href="route('tramite.personal.tipos.nuevo')" color="primary" icono="plus">Nueva constancia</x-tramite.enlace>
        </x-tramite.mensaje>
    @else
        <x-tramite.tarjeta cuerpo="pt-4" :titulo="$hayPublicadas ? 'En el orden en que las ve el estudiante' : 'Ninguna se puede pedir todavía'"
            :sub="$hayPublicadas ? 'La primera es la que sale arriba en su inicio.' : 'Al publicar una, los estudiantes la ven en su inicio, en este mismo orden.'">
            <ol class="tramite-tipos">
                @foreach ($tipos as $tipo)
                    @php
                        $id = $tipo->id_tramite_tipo;
                        $nombre = Texto::minuscula($tipo->nombre);
                        $adjunta = $tipo->requisitos->isEmpty() ? 'Ningún documento'
                            : 'Adjunta ' . Texto::enumerar($tipo->requisitos->map(fn ($requisito) => Texto::minuscula($requisito->nombre)));
                        $falta = $tipo->activo ? null : Tipos::loQueFalta($tipo);
                        $sigue = $tipo->en_tramite_count === 1 ? ' La que está en trámite sigue su curso.'
                            : ($tipo->en_tramite_count ? " Las {$tipo->en_tramite_count} que están en trámite siguen su curso." : '');
                        // Solo se pregunta para dejar de publicarla
                        $pregunta = ['titulo' => '¿Dejar de publicarla?', 'texto' => "Los estudiantes ya no podrán pedir la {$nombre}.{$sigue}", 'icono' => 'eye-off', 'confirmar' => 'Sí, dejar de publicar'];
                    @endphp
                    <li class="tramite-tipo" id="tipo-{{ $id }}" wire:key="tipo-{{ $id }}">
                        <div class="orden">
                            <button type="button" id="subir-{{ $id }}" class="btn btn-icon btn-light" title="Mostrarla antes" aria-label="Mostrar antes la {{ $nombre }}"
                                wire:click="mover({{ $id }}, -1)" wire:loading.attr="disabled" wire:target="mover" @disabled($loop->first)><x-tramite.icon name="arrow-up" /></button>
                            <button type="button" id="bajar-{{ $id }}" class="btn btn-icon btn-light" title="Mostrarla después" aria-label="Mostrar después la {{ $nombre }}"
                                wire:click="mover({{ $id }}, 1)" wire:loading.attr="disabled" wire:target="mover" @disabled($loop->last)><x-tramite.icon name="arrow-down" /></button>
                        </div>
                        <x-tramite.icon :name="$tipo->simbolo" />
                        <div class="que">
                            <h3 class="nombre">{{ $tipo->nombre }}</h3>
                            <p class="detalle">{{ $tipo->descripcion ?: 'Sin descripción para el estudiante.' }}</p>
                            @if ($tipo->activo || $tipo->emitidas_count || $tipo->en_tramite_count)
                                <p class="datos"><span class="d-inline-block">{{ $adjunta }}&nbsp;·</span>
                                    <span class="d-inline-block">{{ $tipo->emitidas_count === 1 ? '1 emitida' : number_format($tipo->emitidas_count) . ' emitidas' }} este año&nbsp;· {{ $tipo->en_tramite_count }} en trámite</span></p>
                            @else
                                <p class="datos">{{ $adjunta }}</p>
                            @endif
                            @if ($falta)
                                <p class="tramite-ojo"><x-tramite.icon name="alert-triangle" /><span>{{ $falta }}</span></p>
                            @elseif (! $tipo->activo)
                                <p class="tramite-lista-para"><x-tramite.icon name="circle-check" /><span>Lista para publicar</span></p>
                            @elseif ((int) $tipo->conceptoPago?->concepto_pago_estado !== 1)
                                <p class="tramite-ojo"><x-tramite.icon name="alert-triangle" /><span>Su concepto de pago está inactivo en SIEPG: hoy nadie podría pagarla.</span></p>
                            @endif
                        </div>
                        <div class="precio">{{ $tipo->costo === null ? '—' : Texto::soles($tipo->costo) }}</div>
                        <label class="tramite-interruptor" for="publicada-{{ $id }}" wire:loading.class="ocupado" wire:target="publicar">
                            <input id="publicada-{{ $id }}" class="form-check-input" type="checkbox" role="switch" aria-label="{{ $tipo->nombre }}: publicada" @checked($tipo->activo)
                                data-publicada="{{ $tipo->activo ? 1 : 0 }}" data-pregunta="{{ json_encode($pregunta, JSON_UNESCAPED_UNICODE) }}" x-data="{}"
                                x-on:click.prevent="$el.dataset.publicada === '1' ? $confirmar(JSON.parse($el.dataset.pregunta)).then(si => si && $wire.publicar({{ $id }}, false)) : $wire.publicar({{ $id }}, true)">
                            <span class="si">Publicada</span><span class="no">Sin publicar</span>
                        </label>
                        <x-tramite.enlace :href="route('tramite.personal.tipos.editar', $tipo)" icono="pencil" tamano="sm" aria-label="Editar la {{ $nombre }}">Editar</x-tramite.enlace>
                    </li>
                @endforeach
            </ol>
            <p class="tramite-nota-pie">El costo sale del concepto de pago de SIEPG. Todas siguen la misma ruta: Secretaría la recibe, Coordinación la revisa, Contabilidad ve los pagos, Coordinación informa a Dirección y Secretaría la genera, la lleva a firmar y la entrega.</p>
        </x-tramite.tarjeta>
        <p class="visually-hidden" role="status">{{ $anuncio }}</p>
    @endif
</div>
