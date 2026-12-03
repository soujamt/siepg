{{--
    Personal por área (App\Http\Livewire\Tramite\Personal\Areas).
    Una tarjeta por área con quienes pertenecen a ella; agregar y editar el cargo se hace en el modal #modalPersonal.
--}}
@php
    $sinPrefijo = fn (string $nombre) => preg_replace('/^constancia\s+(de\s+)?/iu', '', $nombre);
    $titulo = fn (?string $texto) => \App\Http\Livewire\Tramite\Personal\Areas::titulo($texto);
    $queHace = fn ($area) => match (true) {
        $area->codigo === \App\Models\Tramite\Area::SECRETARIA => 'Recibe las solicitudes, genera las constancias y registra su firma y entrega.',
        $area->codigo === \App\Models\Tramite\Area::ADMINISTRACION => 'Configura los tipos de constancia y el personal de cada área. Ve las constancias emitidas y los reportes.',
        $area->evalua && $area->tipos->isNotEmpty() => 'Evalúa las constancias de '.$area->tipos->map(fn ($tipo) => $sinPrefijo($tipo->nombre))->join(', ', ' y ').': da su conformidad u observa.',
        $area->evalua => 'Evalúa las solicitudes de los tipos que la tengan marcada. Por ahora, ninguno.',
        default => null,
    };
@endphp
<div>
    @foreach ($areas as $area)
        @php
            $personas = $miembros[$area->id_tramite_area];
        @endphp
        <div class="card card-flush mb-6" wire:key="area-{{ $area->id_tramite_area }}">
            <div class="card-header pt-5 align-items-center gap-3">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0 d-flex align-items-center gap-2">
                        {{ $area->nombre }}
                        <span class="badge badge-light fs-8">{{ $personas->count() }} {{ $personas->count() === 1 ? 'persona' : 'personas' }}</span>
                    </h3>
                    @if ($descripcion = $queHace($area))
                        <span class="text-gray-500 fs-7 fw-semibold mt-1">{{ $descripcion }}</span>
                    @endif
                </div>
                <div class="card-toolbar">
                    <x-tramite.boton icono="plus" color="light-primary" tamano="sm" wire:click="nuevo({{ $area->id_tramite_area }})"
                        data-bs-toggle="modal" data-bs-target="#modalPersonal"
                        x-data="{}" x-on:click="$dispatch('tramite-titulo-personal', {{ Js::from('Agregar a '.$area->nombre) }})"
                        cargando="Abriendo..." aria-label="Agregar a {{ $area->nombre }}">Agregar</x-tramite.boton>
                </div>
            </div>
            <div class="card-body pt-4">
                @if ($personas->isEmpty())
                    <x-tramite.vacio icono="group" class="py-6">
                        Aún no hay nadie en esta área.{{ $area->evalua && $area->tipos->where('activo', true)->isNotEmpty() ? ' Las solicitudes que debe evaluar quedarán esperando.' : '' }}
                    </x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla">
                            <thead>
                                <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                    {{-- Anchos fijos, para que las columnas coincidan de una tarjeta a otra --}}
                                    <th class="min-w-200px">Persona</th>
                                    <th class="min-w-150px w-25">Cargo</th>
                                    <th class="min-w-125px w-225px">Cómo pertenece</th>
                                    <th class="text-end w-100px">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-600">
                                @foreach ($personas as $persona)
                                    @php
                                        $esUsted = $persona['id'] === $idSesion;
                                        $bloqueado = $esUsted && $area->codigo === \App\Models\Tramite\Area::ADMINISTRACION && ! $persona['porSiepg'];
                                    @endphp
                                    <tr wire:key="miembro-{{ $area->id_tramite_area }}-{{ $persona['id'] }}">
                                        <td data-label="Persona">
                                            <div class="d-flex flex-column">
                                                <span class="text-gray-900 fw-bold">
                                                    {{ $persona['nombre'] }}@if ($esUsted) <span class="text-muted fw-semibold">(tú)</span>@endif
                                                </span>
                                                <span class="text-gray-600 fs-7">{{ $persona['correo'] }}</span>
                                                <span class="text-muted fs-8">{{ $persona['perfil'] }}</span>
                                                @if ($persona['inactivo'])
                                                    <span class="text-danger fs-7 d-flex align-items-center gap-1 mt-1">
                                                        <x-tramite.icon name="info-circle" class="fs-7" />Su usuario está inactivo en SIEPG: no puede ingresar</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td data-label="Cargo">
                                            @if ($persona['cargo'])
                                                <span class="text-gray-800">{{ $persona['cargo'] }}</span>
                                            @else
                                                <span class="text-muted fs-7">Sin cargo</span>
                                            @endif
                                        </td>
                                        <td data-label="Cómo pertenece">
                                            <div class="d-flex flex-wrap justify-content-end justify-content-sm-start gap-1">
                                                @if ($persona['asignado'])
                                                    <span class="badge badge-light-primary">Asignado aquí</span>
                                                @endif
                                                @if ($persona['porSiepg'])
                                                    <span class="badge badge-light-info" title="Administrativo de {{ $titulo($area->areaAdministrativo?->area_administrativo) }} en SIEPG">Área de SIEPG</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="acciones text-end">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                                    wire:click="editar({{ $area->id_tramite_area }}, {{ $persona['id'] }})" wire:loading.attr="disabled" wire:target="editar"
                                                    data-bs-toggle="modal" data-bs-target="#modalPersonal"
                                                    x-data="{}" x-on:click="$dispatch('tramite-titulo-personal', {{ Js::from('Cargo en '.$area->nombre) }})"
                                                    title="{{ $persona['asignado'] ? 'Editar cargo' : 'Registrar cargo' }}"
                                                    aria-label="{{ $persona['asignado'] ? 'Editar el cargo' : 'Registrar el cargo' }} de {{ $persona['nombre'] }}">
                                                    <x-tramite.icon name="pencil" class="fs-4" />
                                                </button>
                                                @if ($persona['asignado'])
                                                    @if ($bloqueado)
                                                        <span class="d-inline-block" tabindex="0" title="No puedes quitarte de Administración: pídeselo a otro administrador.">
                                                            <button type="button" class="btn btn-icon btn-sm btn-light" disabled aria-label="Quitar a {{ $persona['nombre'] }} de {{ $area->nombre }}">
                                                                <x-tramite.icon name="trash" class="fs-4" />
                                                            </button>
                                                        </span>
                                                    @else
                                                        <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-danger"
                                                            wire:loading.attr="disabled" wire:target="quitar" x-data="{}"
                                                            x-on:click="$confirmar({ titulo: {{ Js::from('¿Quitar a '.$persona['nombre'].'?') }}, texto: {{ Js::from($persona['porSiepg']
                                                                ? 'Se borra su cargo. Sigue en '.$area->nombre.' por su área de SIEPG.'
                                                                : 'Deja de pertenecer a '.$area->nombre.'.'.($area->evalua ? ' Si registró evaluaciones, quedan en el historial.' : '')) }}, confirmar: 'Sí, quitar', icono: 'warning' }).then(ok => ok && $wire.quitar({{ $area->id_tramite_area }}, {{ $persona['id'] }}))"
                                                            title="Quitar" aria-label="Quitar a {{ $persona['nombre'] }} de {{ $area->nombre }}">
                                                            <x-tramite.icon name="trash" class="fs-4" />
                                                        </button>
                                                    @endif
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="d-flex align-items-start gap-2 text-muted fs-7 mt-4">
                    <x-tramite.icon name="info-circle" class="fs-6 mt-1" />
                    @if ($area->areaAdministrativo)
                        <span>Los administrativos del área {{ $titulo($area->areaAdministrativo->area_administrativo) }} de SIEPG pertenecen sin agregarlos: se cambian en Gestión de trabajadores.</span>
                    @else
                        <span>Solo pertenecen quienes agregues aquí.</span>
                    @endif
                </div>
            </div>
        </div>
    @endforeach

    {{-- El título se cambia al hacer clic, sin esperar a Livewire, para que no se vea el del uso anterior mientras carga.
         El que escucha va fuera del modal: con x-data en el modal, el select que Livewire vuelve a agregar se quedaba sin select2 (regla 6 de tramite.js). --}}
    <span class="d-none" x-data="{}" x-on:tramite-titulo-personal.window="document.getElementById('modalPersonal_titulo').textContent = $event.detail"></span>
    <x-tramite.modal id="modalPersonal" icono="group" cargando="nuevo, editar" :estatico="true"
        :titulo="$areaModal ? ($editando ? 'Cargo en ' : 'Agregar a ').$areaModal->nombre : 'Agregar personal'">
        @if ($editando)
            <x-tramite.campo label="Persona" campo="idUsuario">
                <div class="d-flex flex-column bg-light rounded px-4 py-3">
                    <span class="text-gray-900 fw-bold">{{ $personaModal['nombre'] ?? '' }}</span>
                    <span class="text-gray-600 fs-7">{{ $personaModal['correo'] ?? '' }}</span>
                </div>
            </x-tramite.campo>
        @else
            <x-tramite.campo label="Persona" campo="idUsuario" :requerido="true"
                ayuda="Usuarios activos de SIEPG. Entra al módulo con su mismo correo y contraseña de SIEPG.">
                <x-tramite.select wire:key="personas-{{ $apertura }}" wire:model.defer="idUsuario"
                    placeholder="Busca por nombre o correo" :buscar="true">
                    @foreach ($candidatos as $candidato)
                        <option value="{{ $candidato['id'] }}">{{ $candidato['nombre'] }} — {{ $candidato['correo'] }} ({{ $candidato['perfil'] }})</option>
                    @endforeach
                </x-tramite.select>
            </x-tramite.campo>
        @endif

        <x-tramite.campo label="Cargo" campo="cargo" class="mb-0"
            :ayuda="$areaModal?->evalua
                ? 'Así figura en las evaluaciones que registre. Si lo dejas vacío, figura el nombre del área.'
                : 'Para identificarlo en esta lista. Es opcional.'">
            <x-tramite.input wire:model.defer="cargo" maxlength="150" placeholder="Ej.: Coordinadora académica" />
        </x-tramite.campo>

        <x-slot name="pie">
            <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cancelar</x-tramite.boton>
            <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando...">{{ $editando ? 'Guardar' : 'Agregar' }}</x-tramite.boton>
        </x-slot>
    </x-tramite.modal>
</div>
