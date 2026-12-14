{{--
    Personal por área (App\Http\Livewire\Tramite\Personal\Areas).
    Arriba, las reglas; luego una tarjeta por área con su color, lo que hace y quienes pertenecen a ella. Agregar a
    alguien es otra página (AgregarPersona); el cargo y el responsable se editan en el modal #modalPersonal.
    La tarjeta de Dirección solo informa: el director no entra al módulo y firma a mano las constancias.
--}}
@php
    use App\Models\Tramite\Area;

    $sinPrefijo = fn (string $nombre) => preg_replace('/^constancia\s+(de\s+)?/iu', '', $nombre);
    $titulo = fn (?string $texto) => \App\Services\Tramite\Texto::titulo($texto);
    $queHace = fn (Area $area) => match (true) {
        $area->codigo === Area::SECRETARIA => 'Recibe las solicitudes, genera las constancias y registra su firma y entrega.',
        $area->codigo === Area::ADMINISTRACION => 'Configura los tipos de constancia y el personal de cada área, y carga las firmas de los responsables. Ve las constancias emitidas y los reportes.',
        $area->evalua && $area->tipos->isNotEmpty() => 'Evalúa las solicitudes de las constancias de abajo: da su conformidad u observa.',
        $area->evalua => 'Evalúa las solicitudes de los tipos que la tengan marcada. Por ahora, ninguno.',
        default => null,
    };
    $etapas = fn (Area $area) => match ($area->codigo) {
        Area::SECRETARIA => ['Recepción', 'Constancia y firma', 'Entrega'],
        Area::ADMINISTRACION => ['Tipos de constancia', 'Personal y firmas', 'Reportes'],
        default => [],
    };
    $llenanSolas = $areas->filter(fn (Area $area) => $area->areaAdministrativo)
        ->map(fn (Area $area) => $titulo($area->areaAdministrativo->area_administrativo))
        ->join(', ', ' y ');
    $conFirma = $firmantes->filter(fn (Area $area) => $area->id_usuario_responsable && $firmas->has($area->id_usuario_responsable))->count();
    // Dirección va después de las áreas que evalúan, antes de Administración
    $antesDeDireccion = $areas->filter(fn (Area $area) => $area->codigo !== Area::ADMINISTRACION)->last()?->id_tramite_area;
@endphp
<div>
    <div class="card card-flush mb-6">
        <div class="card-body p-6">
            <div class="tramite-reglas">
                <div class="tramite-regla">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-azul"><x-tramite.icon name="user-check" /></span>
                    <div>
                        <div class="fw-bold text-gray-900">Cada uno ve lo de su área</div>
                        <div class="fs-7 tramite-sub">Entra con su correo y contraseña de SIEPG y solo ve las bandejas de su área.</div>
                    </div>
                </div>
                <div class="tramite-regla">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-verde"><x-tramite.icon name="buildings" /></span>
                    <div>
                        <div class="fw-bold text-gray-900">Algunas áreas se llenan solas</div>
                        <div class="fs-7 tramite-sub">
                            @if ($llenanSolas !== '')
                                Los administrativos de {{ $llenanSolas }} de SIEPG ya pertenecen a su área del trámite.
                            @else
                                Solo pertenecen quienes agregues aquí.
                            @endif
                        </div>
                    </div>
                </div>
                <div class="tramite-regla">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-morado"><x-tramite.icon name="signature" /></span>
                    <div>
                        <div class="fw-bold text-gray-900">El responsable firma</div>
                        <div class="fs-7 tramite-sub">Firma los informes de su área, aunque los genere otra persona. Con su firma cargada salen firmados; sin ella, se firman a mano.</div>
                        @if ($firmantes->isNotEmpty())
                            <span class="tramite-chip fs-8 mt-2"><x-tramite.icon name="signature" />Firmas cargadas: {{ $conFirma }} de {{ $firmantes->count() }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-5">
        @foreach ($areas as $area)
            @php
                $personas = $miembros[$area->id_tramite_area];
                $descripcion = $queHace($area);
            @endphp
            <div class="col-xl-6" wire:key="area-{{ $area->id_tramite_area }}">
                <div class="card card-flush h-100 tramite-area {{ $area->tono() }}">
                    <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                        <span class="tramite-simbolo"><x-tramite.icon :name="$area->icono()" /></span>
                        <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                            <h3 class="fw-bold fs-4 text-gray-900 mb-1">{{ $area->nombre }}</h3>
                            <span class="fs-7 tramite-sub fw-semibold">{{ $personas->count() }} {{ $personas->count() === 1 ? 'persona' : 'personas' }}</span>
                        </div>
                        <div class="card-toolbar m-0 flex-none">
                            <a href="{{ route('tramite.personal.areas.agregar', ['area' => $area->codigo]) }}"
                                class="btn btn-sm btn-light-primary fw-semibold d-inline-flex align-items-center gap-2"
                                aria-label="Agregar una persona a {{ $area->nombre }}">
                                <x-tramite.icon name="user-plus" />Agregar persona
                            </a>
                        </div>
                    </div>
                    <div class="card-body pt-3 d-flex flex-column">
                        @if ($descripcion)
                            <p class="fs-6 text-gray-800 mb-3">{{ $descripcion }}</p>
                        @endif
                        @if ($area->evalua && $area->tipos->isNotEmpty())
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach ($area->tipos as $tipo)
                                    <span class="tramite-chip tono-gris fs-8 {{ $tipo->activo ? '' : 'opacity-75' }}">
                                        <span class="tramite-punto {{ $tipo->tono }}"></span>{{ ucfirst($sinPrefijo($tipo->nombre)) }}{{ $tipo->activo ? '' : ' (sin publicar)' }}
                                    </span>
                                @endforeach
                            </div>
                        @elseif ($etapas($area))
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach ($etapas($area) as $etapa)
                                    <span class="tramite-chip fs-8">{{ $etapa }}</span>
                                @endforeach
                            </div>
                        @endif

                        @if ($personas->isEmpty())
                            <x-tramite.vacio icono="group">
                                Aún no hay nadie en esta área.{{ $area->evalua && $area->tipos->where('activo', true)->isNotEmpty() ? ' Las solicitudes que debe evaluar quedarán esperando.' : '' }}
                            </x-tramite.vacio>
                        @else
                            <ul class="tramite-personas">
                                @foreach ($personas as $persona)
                                    @php
                                        $esUsted = $persona['id'] === $idSesion;
                                        $bloqueado = $esUsted && $area->codigo === Area::ADMINISTRACION && ! $persona['porSiepg'];
                                        $firma = $persona['responsable'] ? $firmas->get($persona['id']) : null;
                                    @endphp
                                    <li class="tramite-persona" wire:key="miembro-{{ $area->id_tramite_area }}-{{ $persona['id'] }}">
                                        <span class="tramite-avatar" aria-hidden="true">{{ $persona['iniciales'] }}</span>
                                        <div class="tramite-persona-datos">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="fw-bold text-gray-900 fs-6">{{ $persona['nombre'] }}</span>
                                                @if ($persona['responsable'])
                                                    <span class="tramite-chip fs-8"><x-tramite.icon name="star" />Responsable del área</span>
                                                @endif
                                                @if ($esUsted)
                                                    <span class="tramite-chip tono-gris fs-8">Tú</span>
                                                @endif
                                            </div>
                                            <div class="fs-7 tramite-sub text-break">{{ $persona['cargo'] ?: 'Sin cargo' }} · {{ $persona['correo'] }}</div>
                                            <div class="d-flex flex-wrap gap-2 mt-2">
                                                @if ($persona['asignado'])
                                                    <span class="tramite-chip tono-gris fs-8"><x-tramite.icon name="user-check" />Asignado aquí</span>
                                                @endif
                                                @if ($persona['porSiepg'])
                                                    <span class="tramite-chip tono-gris fs-8" title="{{ $persona['perfil'] }}">
                                                        <x-tramite.icon name="buildings" />Por su área en SIEPG</span>
                                                @endif
                                            </div>
                                            @if ($persona['inactivo'])
                                                <span class="text-danger fs-7 d-flex align-items-center gap-1 mt-2">
                                                    <x-tramite.icon name="info-circle" class="fs-7" />Su usuario está inactivo en SIEPG: no puede ingresar</span>
                                            @endif
                                        </div>

                                        @if ($persona['responsable'] && $area->puedeTenerResponsable())
                                            <div class="tramite-persona-firma">
                                                @if ($firma)
                                                    <span class="tramite-firma-mini">
                                                        <img src="{{ route('tramite.personal.firma', ['firma' => $firma, 'v' => $firma->updated_at?->timestamp]) }}" alt="Firma de {{ $persona['nombre'] }}">
                                                    </span>
                                                    <div class="d-flex flex-column align-items-start gap-1">
                                                        <span class="tramite-chip tono-verde fs-8"><x-tramite.icon name="check-circle" />Firma cargada</span>
                                                        <a href="{{ route('tramite.personal.areas.firma', $area) }}" class="fs-8 fw-semibold">Cambiar o quitar</a>
                                                    </div>
                                                @else
                                                    <span class="tramite-firma-vacia"><x-tramite.icon name="signature" />Sin firma: firma a mano</span>
                                                    <a href="{{ route('tramite.personal.areas.firma', $area) }}"
                                                        class="btn btn-sm btn-light-primary fw-semibold d-inline-flex align-items-center gap-2">
                                                        <x-tramite.icon name="image-plus" />Subir firma
                                                    </a>
                                                @endif
                                            </div>
                                        @endif

                                        <div class="tramite-persona-acciones">
                                            <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                                wire:click="editar({{ $area->id_tramite_area }}, {{ $persona['id'] }})" wire:loading.attr="disabled" wire:target="editar"
                                                data-bs-toggle="modal" data-bs-target="#modalPersonal"
                                                title="Editar" aria-label="Editar el cargo de {{ $persona['nombre'] }}{{ $area->puedeTenerResponsable() ? ' y si es responsable' : '' }}">
                                                <x-tramite.icon name="pencil" class="fs-4" />
                                            </button>
                                            @if ($persona['asignado'])
                                                @if ($bloqueado)
                                                    <span class="d-inline-block" tabindex="0" title="No puedes quitarte de Administración: pídeselo a otro administrador.">
                                                        <button type="button" class="btn btn-icon btn-sm btn-light" disabled aria-label="Quitar a {{ $persona['nombre'] }} de {{ $area->nombre }}">
                                                            <x-tramite.icon name="user-x" class="fs-4" />
                                                        </button>
                                                    </span>
                                                @else
                                                    <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-danger"
                                                        wire:loading.attr="disabled" wire:target="quitar" x-data="{}"
                                                        x-on:click="$confirmar({ titulo: {{ Js::from('¿Quitar a '.$persona['nombre'].'?') }}, texto: {{ Js::from($persona['porSiepg']
                                                            ? 'Se borra su cargo. Sigue en '.$area->nombre.' por su área de SIEPG.'
                                                            : 'Deja de pertenecer a '.$area->nombre.'.'.($persona['responsable'] ? ' El área queda sin responsable.' : '').($area->evalua ? ' Si registró evaluaciones, quedan en el historial.' : '')) }}, confirmar: 'Sí, quitar', icono: 'warning' }).then(ok => ok && $wire.quitar({{ $area->id_tramite_area }}, {{ $persona['id'] }}))"
                                                        title="Quitar del área" aria-label="Quitar a {{ $persona['nombre'] }} de {{ $area->nombre }}">
                                                        <x-tramite.icon name="user-x" class="fs-4" />
                                                    </button>
                                                @endif
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($area->puedeTenerResponsable() && ! $area->id_usuario_responsable)
                            <div class="tramite-nota mb-3">
                                <x-tramite.icon name="star" />
                                <span>Aún no tiene responsable. Edita a una persona del área y márcala como responsable para que firme sus informes.</span>
                            </div>
                        @endif

                        <div class="tramite-nota mt-auto">
                            <x-tramite.icon name="info-circle" />
                            @if ($area->areaAdministrativo)
                                <span>Los administrativos del área {{ $titulo($area->areaAdministrativo->area_administrativo) }} de SIEPG pertenecen sin agregarlos: se cambian en Gestión de trabajadores.</span>
                            @else
                                <span>Solo pertenecen quienes agregues aquí.</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if ($area->id_tramite_area === $antesDeDireccion)
                <div class="col-xl-6" wire:key="area-direccion">
                    <div class="card card-flush h-100 tramite-area tono-ambar">
                        <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                            <span class="tramite-simbolo"><x-tramite.icon name="certification" /></span>
                            <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                                <h3 class="fw-bold fs-4 text-gray-900 mb-1">Dirección de la Escuela</h3>
                                <span class="fs-7 tramite-sub fw-semibold">Firma a mano las constancias</span>
                            </div>
                        </div>
                        <div class="card-body pt-3 d-flex flex-column">
                            <p class="fs-6 text-gray-800 mb-3">
                                Secretaría le lleva las constancias impresas para que las firme a mano. Luego registra en el sistema que ya están
                                firmadas y se avisa al estudiante para que la recoja.
                            </p>
                            <div class="tramite-nota mt-auto">
                                <x-tramite.icon name="info-circle" />
                                <span>La constancia no lleva firma escaneada: la válida es la firmada a mano. El director no entra al módulo.</span>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    <x-tramite.modal id="modalPersonal" icono="pencil" cargando="editar" :estatico="true"
        :titulo="$areaModal ? 'Datos en '.$areaModal->nombre : 'Datos de la persona'">
        <div class="d-flex align-items-center gap-3 bg-light rounded px-4 py-3 mb-7 {{ $areaModal?->tono() }}">
            <span class="tramite-avatar" aria-hidden="true">{{ $personaModal['iniciales'] ?? '' }}</span>
            <div class="min-w-0">
                <div class="text-gray-900 fw-bold">{{ $personaModal['nombre'] ?? '' }}</div>
                <div class="tramite-sub fs-7 text-break">{{ $personaModal['correo'] ?? '' }}</div>
            </div>
        </div>

        <x-tramite.campo label="Cargo" campo="cargo" :class="$areaModal?->puedeTenerResponsable() ? 'mb-7' : 'mb-0'"
            :ayuda="$areaModal?->evalua
                ? 'Así figura en las evaluaciones que registre. Si lo dejas vacío, figura el nombre del área.'
                : 'Para identificarlo en esta lista. Es opcional.'">
            <x-tramite.input wire:model.defer="cargo" maxlength="150" placeholder="Ej.: Coordinadora académica" />
        </x-tramite.campo>

        @if ($areaModal?->puedeTenerResponsable())
            <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1">
                <input class="form-check-input mt-1" type="checkbox" wire:model="responsable" />
                <span class="form-check-label">
                    <span class="fw-semibold text-gray-900 d-block">Es responsable del área</span>
                    <span class="fs-7 tramite-sub">Firma los informes de {{ $areaModal->nombre }}, aunque los genere otra persona.</span>
                </span>
            </label>
            @if ($responsable && $otroResponsable)
                <div class="tramite-nota mt-4">
                    <x-tramite.icon name="info-circle" />
                    <span><strong class="text-gray-900">{{ $otroResponsable }}</strong> dejará de ser responsable, y los informes llevarán el nombre y la
                        firma de <strong class="text-gray-900">{{ $personaModal['nombre'] ?? '' }}</strong>.</span>
                </div>
            @endif
        @endif

        <x-slot name="pie">
            <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cancelar</x-tramite.boton>
            <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando...">Guardar</x-tramite.boton>
        </x-slot>
    </x-tramite.modal>
</div>
