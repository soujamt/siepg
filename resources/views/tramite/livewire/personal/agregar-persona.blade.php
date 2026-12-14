{{--
    Agregar persona (App\Http\Livewire\Tramite\Personal\AgregarPersona): el área, la persona y su cargo, en tres
    pasos. A la derecha, el resumen con lo que podrá hacer en el área. Todo lo dibuja Livewire: el resumen cambia al
    elegir y, con el cargo, cuando se deja de escribir (reglas de tramite.js: nada de Alpine en bloques que cambian).
--}}
<div class="row g-5">
    <div class="col-xl-8">
        <div class="card card-flush">
            <div class="card-body p-6 p-lg-8">
                <h2 class="tramite-paso-titulo" id="paso-area"><span class="tramite-paso-num" aria-hidden="true">1</span>¿A qué área?</h2>
                <div class="tramite-opciones" role="group" aria-labelledby="paso-area">
                    @foreach ($areas as $area)
                        @php($cantidad = $miembros[$area->codigo]->count())
                        <button type="button" class="tramite-opcion {{ $area->tono() }}" wire:key="opcion-{{ $area->codigo }}"
                            wire:click="elegirArea('{{ $area->codigo }}')" aria-pressed="{{ $area->codigo === $elegida?->codigo ? 'true' : 'false' }}">
                            <span class="tramite-simbolo tramite-simbolo-sm"><x-tramite.icon :name="$area->icono()" /></span>
                            <span class="d-flex flex-column min-w-0">
                                <span class="fw-bold text-gray-900">{{ $area->nombre }}</span>
                                <span class="fs-8 tramite-sub">{{ $cantidad }} {{ $cantidad === 1 ? 'persona' : 'personas' }}</span>
                            </span>
                            <span class="tramite-opcion-marca" aria-hidden="true"><x-tramite.icon name="check" /></span>
                        </button>
                    @endforeach
                </div>
                @error('area')
                    <div class="text-danger fs-7 fw-semibold d-flex align-items-center gap-1 mt-3"><x-tramite.icon name="info-circle" />{{ $message }}</div>
                @enderror

                <h2 class="tramite-paso-titulo mt-10"><span class="tramite-paso-num" aria-hidden="true">2</span><label for="agregar-buscar" class="m-0">¿Quién?</label></h2>
                <div class="position-relative">
                    <x-tramite.icon name="search" class="fs-3 text-gray-700 position-absolute top-50 translate-middle-y ms-4" />
                    <input id="agregar-buscar" type="search" class="form-control form-control-solid ps-12" wire:model.debounce.350ms="buscar"
                        placeholder="Busca por nombre, correo o DNI" autocomplete="off" aria-describedby="agregar-buscar-ayuda">
                </div>
                <div id="agregar-buscar-ayuda" class="form-text">Usuarios activos de SIEPG con trabajador asignado: entran al módulo con su mismo correo y contraseña.</div>
                @error('idUsuario')
                    <div class="text-danger fs-7 fw-semibold d-flex align-items-center gap-1 mt-3"><x-tramite.icon name="info-circle" />{{ $message }}</div>
                @enderror

                <div class="position-relative" aria-live="polite">
                    <div class="tramite-capa-carga" wire:loading.flex wire:target="buscar">
                        <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                    </div>
                    @if ($resultados === null)
                        <div class="tramite-nota mt-4"><x-tramite.icon name="search" /><span>Escribe al menos {{ $minimo }} letras del nombre, el correo o el DNI.</span></div>
                    @elseif ($resultados->isEmpty())
                        <div class="tramite-nota mt-4"><x-tramite.icon name="info-circle" /><span>Nadie coincide con «{{ $buscar }}». Si no tiene usuario en SIEPG, primero hay que crearlo allí.</span></div>
                    @else
                        <ul class="tramite-resultados">
                            @foreach ($resultados as $resultado)
                                @php($yaEsta = $elegida && isset($resultado['en'][$elegida->codigo]))
                                <li wire:key="resultado-{{ $resultado['id'] }}">
                                    <button type="button" class="tramite-opcion tono-azul" wire:click="elegirPersona({{ $resultado['id'] }})"
                                        aria-pressed="{{ $persona && $persona['id'] === $resultado['id'] ? 'true' : 'false' }}" @disabled($yaEsta)>
                                        <span class="tramite-avatar" aria-hidden="true">{{ $resultado['iniciales'] }}</span>
                                        <span class="d-flex flex-column min-w-0 flex-grow-1">
                                            <span class="fw-bold text-gray-900">{{ $resultado['nombre'] }}</span>
                                            <span class="fs-7 tramite-sub text-truncate">{{ $resultado['correo'] }} · {{ $resultado['perfil'] }}</span>
                                            @if ($resultado['en'])
                                                <span class="d-flex flex-wrap gap-1 mt-2">
                                                    @foreach ($resultado['en'] as $codigo => $nombreArea)
                                                        <span class="tramite-chip tono-gris fs-8">
                                                            <x-tramite.icon :name="$codigo === $elegida?->codigo ? 'lock' : 'info-circle'" />Ya está en {{ $nombreArea }}
                                                        </span>
                                                    @endforeach
                                                </span>
                                            @endif
                                        </span>
                                        <span class="tramite-opcion-marca" aria-hidden="true"><x-tramite.icon name="check" /></span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                        @if ($mas)
                            <div class="fs-7 tramite-sub mt-3">Y {{ $mas }} más. Escribe más letras para encontrar a quien buscas.</div>
                        @endif
                    @endif
                </div>

                <h2 class="tramite-paso-titulo mt-10"><span class="tramite-paso-num" aria-hidden="true">3</span>{{ $elegida?->puedeTenerResponsable() ? 'Cargo y responsabilidad' : 'Cargo' }}</h2>
                <x-tramite.campo label="Cargo (opcional)" campo="cargo" para="agregar-cargo" class="mb-0"
                    :ayuda="$elegida?->evalua
                        ? 'Así figura en las evaluaciones que registre. Si lo dejas vacío, figura el nombre del área.'
                        : 'Para reconocerlo en la lista del área.'">
                    <x-tramite.input id="agregar-cargo" wire:model.debounce.500ms="cargo" maxlength="150" placeholder="Ej.: Asistente administrativo" />
                </x-tramite.campo>
                @if ($sugeridos->isNotEmpty())
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <span class="fs-7 fw-semibold text-gray-800 me-1">Ya usados en el área:</span>
                        @foreach ($sugeridos as $sugerido)
                            <button type="button" class="tramite-chip tramite-filtro tono-gris fs-8" wire:click="$set('cargo', {{ Js::from($sugerido) }})"
                                aria-pressed="{{ $cargo === $sugerido ? 'true' : 'false' }}">{{ $sugerido }}</button>
                        @endforeach
                    </div>
                @endif

                @if ($elegida?->puedeTenerResponsable())
                    <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1 mt-7">
                        <input class="form-check-input mt-1" type="checkbox" wire:model="responsable">
                        <span class="form-check-label">
                            <span class="fw-semibold text-gray-900 d-block">Es responsable del área</span>
                            <span class="fs-7 tramite-sub">
                                Firma los informes de {{ $elegida->nombre }}, aunque los genere otra persona.
                                @if ($responsableActual)
                                    Ahora lo es <strong class="text-gray-900">{{ $responsableActual }}</strong>.
                                @else
                                    Aún no tiene responsable.
                                @endif
                            </span>
                        </span>
                    </label>
                    @if ($responsableActual && $responsable)
                        <div class="tramite-nota mt-4">
                            <x-tramite.icon name="info-circle" />
                            <span><strong class="text-gray-900">{{ $responsableActual }}</strong> dejará de ser responsable, y los informes llevarán el nombre
                                y la firma de <strong class="text-gray-900">{{ $persona['nombre'] ?? 'la persona que agregues' }}</strong>.</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card card-flush {{ $elegida?->tono() ?? 'tono-gris' }}">
            <div class="card-header pt-6">
                <h2 class="card-title fw-bold fs-5 text-gray-900">Resumen</h2>
            </div>
            <div class="card-body pt-2">
                @if ($persona)
                    <div class="d-flex align-items-center gap-3">
                        <span class="tramite-avatar" aria-hidden="true">{{ $persona['iniciales'] }}</span>
                        <div class="min-w-0">
                            <div class="fw-bold text-gray-900 fs-5">{{ $persona['nombre'] }}</div>
                            <div class="fs-7 tramite-sub text-break">{{ trim($cargo) !== '' ? trim($cargo) : 'Sin cargo' }}</div>
                        </div>
                    </div>
                @else
                    <div class="tramite-nota"><x-tramite.icon name="user" /><span>Aún no eliges a la persona.</span></div>
                @endif

                <div class="separator my-5"></div>

                @if ($elegida)
                    <div class="fs-7 fw-bold text-uppercase text-gray-700 mb-3">En {{ $elegida->nombre }} podrá</div>
                    <ul class="tramite-podra">
                        @foreach ($podra as $linea)
                            <li><x-tramite.icon name="check-circle" /><span>{{ $linea }}</span></li>
                        @endforeach
                        @if ($elegida->puedeTenerResponsable() && $responsable)
                            <li><x-tramite.icon name="star" /><span>Firmar los informes del área, como responsable</span></li>
                        @endif
                    </ul>
                    <div class="tramite-nota mt-5"><x-tramite.icon name="lock" /><span>No verá las bandejas de las otras áreas.</span></div>
                @else
                    <div class="tramite-nota"><x-tramite.icon name="info-circle" /><span>Elige el área para ver qué podrá hacer.</span></div>
                @endif

                <x-tramite.boton icono="user-plus" wire:click="guardar" cargando="Agregando..." class="w-100 mt-6" :disabled="! $elegida || ! $persona">
                    Agregar{{ $elegida ? ' a '.$elegida->nombre : '' }}
                </x-tramite.boton>
                <a href="{{ route('tramite.personal.areas') }}" class="btn btn-light fw-semibold w-100 mt-3">Cancelar</a>
            </div>
        </div>
    </div>
</div>
