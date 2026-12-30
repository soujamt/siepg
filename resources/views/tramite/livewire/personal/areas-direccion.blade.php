{{-- Dirección, en «Personal por área»: el director no entra al módulo; aquí se escribe a quién van los informes y el nombre del año. --}}
<section class="card tramite-area" aria-labelledby="area-direccion" wire:key="tarjeta-direccion">
    <div class="card-body">
        <div class="de-que">
            <h2 id="area-direccion">Dirección de la Escuela</h2>
            <p>Firma a mano las constancias que le lleva Secretaría. El director no entra al módulo.</p>
        </div>
        <div class="quienes">
            @if ($editando === 'direccion')
                <form class="tramite-en-sitio" wire:submit.prevent="guardarDireccion" wire:key="direccion-edita" novalidate>
                    <x-tramite.campo label="Director" campo="directorNombre" para="dir-nombre" class="mb-0" ayuda="Con su grado, como debe ir en los documentos.">
                        <x-tramite.input id="dir-nombre" wire:model.defer="directorNombre" maxlength="150" autocomplete="off" aria-describedby="dir-nombre-ayuda" />
                    </x-tramite.campo>
                    <x-tramite.campo label="Cargo" campo="directorCargo" para="dir-cargo" requerido class="mb-0">
                        <x-tramite.input id="dir-cargo" wire:model.defer="directorCargo" maxlength="150" autocomplete="off" />
                    </x-tramite.campo>
                    <x-tramite.campo :label="'Nombre del año ' . $anio" campo="nombreAnio" para="dir-anio" class="mb-0" ayuda="El oficial, sin comillas: las pone el sistema.">
                        <x-tramite.input id="dir-anio" tipo="textarea" class="corto" wire:model.defer="nombreAnio" rows="2" maxlength="250" placeholder="Año de…" aria-describedby="dir-anio-ayuda" />
                    </x-tramite.campo>
                    <div class="tramite-acciones">
                        <x-tramite.boton color="light" tamano="sm" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
                        <x-tramite.boton type="submit" tamano="sm" icono="check" target="guardarDireccion" cargando="Guardando…">Guardar</x-tramite.boton>
                    </div>
                </form>
            @else
                <div wire:key="direccion-lee">
                    <dl class="tramite-dl">
                        <dt>Director</dt>
                        <dd>@if ($director['nombre']){{ $director['nombre'] }}<div class="text-muted fw-normal">{{ $director['cargo'] }}</div>@else<x-tramite.badge tono="warning" icono="alert-circle">Falta registrarlo</x-tramite.badge><div class="text-muted fw-normal mt-1">Sin él, los informes van solo al cargo.</div>@endif</dd>
                        <dt>Nombre del año {{ $anio }}</dt>
                        <dd>@if ($delAnio){{ $delAnio }}<div class="text-muted fw-normal">Va arriba de los informes, entre comillas.</div>@else<x-tramite.badge tono="warning" icono="alert-circle">Falta registrarlo</x-tramite.badge><div class="text-muted fw-normal mt-1">Mientras falte, los informes salen sin esa línea.</div>@endif</dd>
                    </dl>
                    <x-tramite.boton color="light" tamano="sm" icono="pencil" id="editar-direccion" wire:click="editarDireccion" class="mt-4" aria-label="Editar los datos de Dirección">Editar</x-tramite.boton>
                </div>
            @endif
            <p class="nota">Los informes de Contabilidad y Coordinación van dirigidos al director. La constancia no lleva firma escaneada.</p>
        </div>
    </div>
</section>
