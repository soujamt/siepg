{{--
    Una persona del área, en «Personal por área»: quién es, qué hace y, si es responsable, su firma. Se edita en la misma fila.
    Usa $area, $persona (Equipo), $actual (el responsable de hoy, o null), $firmas y $idSesion.
--}}
@php
    $clave = "{$area->id_tramite_area}-{$persona['id']}";
    $firma = $firmas->get($persona['id']);
    $firman = $area->puedeTenerResponsable();
    $responde = $firman && $persona['responsable'];
    $soyYo = $persona['id'] === $idSesion;
    // Quien administra el módulo no puede quedarse fuera por su cuenta
    $noPuede = $soyYo && $area->codigo === \App\Models\Tramite\Area::ADMINISTRACION && ! $persona['porSiepg'];
    $pregunta = ['titulo' => "¿Quitar a {$persona['nombre']}?", 'icono' => 'user-minus', 'confirmar' => 'Sí, quitar', 'texto' => $persona['porSiepg']
        ? "Se borra su cargo. Sigue en {$area->nombre} por su área de SIEPG."
        : "Deja de pertenecer a {$area->nombre}" . ($responde ? ', que queda sin responsable' : '') . '. Lo que ya registró queda en el historial.'];
@endphp
<li wire:key="persona-{{ $clave }}" @class(['inactiva' => $persona['inactivo']]) @if ($responde) data-responde @endif>
    @if ($editando === 'persona' && $idArea === $area->id_tramite_area && $idUsuario === $persona['id'])
        <form class="tramite-en-sitio" wire:submit.prevent="guardar" wire:key="persona-{{ $clave }}-edita" novalidate>
            <div><b>{{ $persona['nombre'] }}</b></div>
            <x-tramite.campo label="Cargo" campo="cargo" :para="'cargo-' . $clave" opcional class="mb-0"
                :ayuda="$firman ? 'Así figura en lo que registre. Si lo dejas vacío, figura el nombre del área.' : 'Para reconocer a la persona en esta lista.'">
                <x-tramite.input :id="'cargo-' . $clave" wire:model.defer="cargo" maxlength="150" autocomplete="off" :aria-describedby="'cargo-' . $clave . '-ayuda'" />
            </x-tramite.campo>
            @if ($firman)
                <div>
                    <x-tramite.casilla al-borde wire:model.defer="responsable" data-responsable :dato="'Firma los informes de ' . $area->nombre . ', aunque los genere otra persona.'">Es responsable del área</x-tramite.casilla>
                    @if ($actual && $actual['id'] !== $persona['id'])
                        <p class="tramite-ojo m-0 si-la-marcas"><x-tramite.icon name="alert-triangle" /><span>{{ $actual['nombre'] }} dejará de ser responsable, y los informes llevarán el nombre{{ $firma ? ' y la firma' : '' }} de {{ $persona['nombre'] }}.{{ $firma ? '' : ' Se firman a mano hasta que cargues su firma.' }}</span></p>
                    @endif
                </div>
            @endif
            <div class="tramite-acciones">
                <x-tramite.boton color="light" tamano="sm" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
                <x-tramite.boton type="submit" tamano="sm" icono="check" target="guardar" cargando="Guardando…">Guardar</x-tramite.boton>
            </div>
        </form>
    @else
        <div class="tramite-persona" wire:key="persona-{{ $clave }}-lee">
            <span class="tramite-iniciales" aria-hidden="true">{{ $persona['iniciales'] }}</span>
            <div class="que">
                <div class="nombre">{{ $persona['nombre'] }}@if ($responde)<x-tramite.badge icono="star">Responsable</x-tramite.badge>@endif @if ($soyYo)<x-tramite.badge>Tú</x-tramite.badge>@endif</div>
                <div class="detalle">{{ $persona['cargo'] ?: 'Sin cargo' }} · {{ $persona['correo'] }}</div>
                @if ($responde && $firma)
                    <div class="firma"><span class="tramite-firma-mini"><img src="{{ route('tramite.personal.firma', ['firma' => $firma, 'v' => $firma->updated_at?->timestamp]) }}" alt="Firma de {{ $persona['nombre'] }}"></span><span>Firma cargada el {{ $firma->updated_at->format('d/m/Y') }}</span></div>
                @elseif ($responde)
                    <div class="firma"><x-tramite.icon name="signature" /><span>Sin firma cargada: firma a mano</span></div>
                @endif
                @if ($persona['inactivo'])
                    <p class="tramite-ojo mt-2 mb-0"><x-tramite.icon name="user-off" /><span>Su usuario está inactivo en SIEPG: no puede ingresar{{ $responde ? ', y los informes salen a nombre de quien los genera' : '' }}.</span></p>
                @endif
            </div>
            <div class="tramite-acciones">
                @if ($responde)
                    <x-tramite.enlace :href="route('tramite.personal.areas.firma', $area)" tamano="sm" :icono="$firma ? 'signature' : 'upload'"
                        :aria-label="($firma ? 'Cambiar o quitar la firma de ' : 'Subir firma de ') . $persona['nombre']">{{ $firma ? 'Cambiar firma' : 'Subir firma' }}</x-tramite.enlace>
                @endif
                <button type="button" id="editar-{{ $clave }}" class="btn btn-sm btn-icon btn-light" title="Editar" aria-label="Editar los datos de {{ $persona['nombre'] }}"
                    wire:click="editar({{ $area->id_tramite_area }}, {{ $persona['id'] }})" wire:loading.attr="disabled" wire:target="editar"><x-tramite.icon name="pencil" /></button>
                @if ($persona['asignado'] && $noPuede)
                    <span class="d-inline-block" title="No puedes quitarte tú: pídeselo a otro administrador"><button type="button" class="btn btn-sm btn-icon btn-light" disabled aria-label="Quitar a {{ $persona['nombre'] }}: pídeselo a otro administrador"><x-tramite.icon name="user-minus" /></button></span>
                @elseif ($persona['asignado'])
                    <button type="button" class="btn btn-sm btn-icon btn-light" title="Quitar del área" aria-label="Quitar a {{ $persona['nombre'] }} de {{ $area->nombre }}"
                        wire:loading.attr="disabled" wire:target="quitar" data-pregunta="{{ json_encode($pregunta, JSON_UNESCAPED_UNICODE) }}" x-data="{}"
                        x-on:click="$confirmar(JSON.parse($el.dataset.pregunta)).then(si => si && $wire.quitar({{ $area->id_tramite_area }}, {{ $persona['id'] }}))"><x-tramite.icon name="user-minus" /></button>
                @endif
            </div>
        </div>
    @endif
</li>
