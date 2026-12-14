{{--
    Editor de un tipo de constancia (App\Http\Livewire\Tramite\Personal\EditarTipo). A la izquierda los datos por
    secciones; a la derecha la vista previa: las dos tarjetas en que la ve el estudiante y la constancia, con una
    estudiante ficticia. El nombre y la descripción se envían al dejar de escribir para que la vista previa cambie.
--}}
@php
    use App\Models\Tramite\Tipo;

    $soles = fn ($monto) => 'S/ '.number_format((float) $monto, 2);
    $nombresIconos = [
        'certification' => 'Certificado', 'user-id-card' => 'Carné', 'school' => 'Birrete', 'wallet' => 'Billetera',
        'book-open' => 'Libro', 'file-detail' => 'Documento', 'badge-check' => 'Insignia', 'clipboard-check' => 'Portapapeles',
        'credit-card' => 'Tarjeta',
    ];
    $nombreVista = trim($nombre) !== '' ? trim($nombre) : 'Nombre de la constancia';
    $documentos = $elegidos->count() === 1 ? '1 documento' : $elegidos->count().' documentos';
@endphp
<div>
    <div class="tramite-nota mb-6">
        <x-tramite.icon name="info-circle" />
        <span>Los cambios valen para las solicitudes nuevas; las que están en trámite siguen con lo que tenían.</span>
    </div>

    <div class="row g-5">
        <div class="col-xl-7 d-flex flex-column gap-5">
            {{-- Lo que ve el estudiante --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="file-detail" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Datos de la constancia</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Lo que ve el estudiante</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <x-tramite.campo label="Nombre" campo="nombre" para="tipo-nombre" :requerido="true" class="mb-6">
                        <x-tramite.input id="tipo-nombre" wire:model.debounce.400ms="nombre" maxlength="150" placeholder="Constancia de ..." />
                    </x-tramite.campo>
                    <x-tramite.campo label="Descripción" campo="descripcion" para="tipo-descripcion" class="mb-6"
                        ayuda="La ve el estudiante en su inicio, entre las constancias que puede pedir.">
                        <x-tramite.input id="tipo-descripcion" tipo="textarea" wire:model.debounce.400ms="descripcion" rows="2" maxlength="500" />
                    </x-tramite.campo>
                    <div class="row g-6">
                        <div class="col-md-5">
                            <x-tramite.campo label="Código" campo="codigo" para="tipo-codigo" class="mb-0"
                                :ayuda="$idTipo ? 'No se cambia: lo usan las solicitudes y el texto de la constancia.' : 'En minúsculas y sin espacios. Si lo dejas vacío, se toma del nombre.'">
                                <x-tramite.input id="tipo-codigo" wire:model.defer="codigo" maxlength="30" placeholder="Se toma del nombre" :disabled="(bool) $idTipo" />
                            </x-tramite.campo>
                        </div>
                        <div class="col-md-7">
                            <span class="form-label fs-6 fw-semibold d-block" id="tipo-icono">Ícono</span>
                            <div class="tramite-iconos {{ $tono }}" role="group" aria-labelledby="tipo-icono">
                                @foreach (Tipo::ICONOS as $opcion)
                                    <button type="button" class="tramite-icono-op" wire:click="elegirIcono('{{ $opcion }}')"
                                        aria-pressed="{{ $icono === $opcion ? 'true' : 'false' }}" aria-label="{{ $nombresIconos[$opcion] ?? $opcion }}"
                                        title="{{ $nombresIconos[$opcion] ?? $opcion }}">
                                        <x-tramite.icon :name="$opcion" />
                                    </button>
                                @endforeach
                            </div>
                            <div class="form-text d-flex align-items-start gap-2">
                                <span class="tramite-punto {{ $tono }} mt-1"></span>
                                <span>
                                    @if ($color === Tipo::COLOR_DE_SOBRA)
                                        Gris: los cuatro colores del gráfico de reportes ya los usan otras constancias.
                                    @else
                                        Color {{ $color }}: {{ $tipo ? 'es propio de esta constancia' : 'le toca por ser el primero libre' }} y es el de su columna en el gráfico de reportes.
                                    @endif
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Costo --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="credit-card" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Costo</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Sale del concepto de pago de SIEPG</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <div class="row g-5 align-items-end">
                        <div class="col-md-8">
                            <x-tramite.campo label="Concepto de pago" campo="idConceptoPago" class="mb-0">
                                <x-tramite.select wire:model="idConceptoPago" placeholder="Elige el concepto" :limpiar="true" :buscar="true">
                                    @foreach ($conceptos as $opcion)
                                        <option value="{{ $opcion->id_concepto_pago }}">
                                            {{ $opcion->concepto_pago }} — {{ $soles($opcion->concepto_pago_monto) }}{{ (int) $opcion->concepto_pago_estado !== 1 ? ' (inactivo en SIEPG)' : '' }}
                                        </option>
                                    @endforeach
                                </x-tramite.select>
                            </x-tramite.campo>
                        </div>
                        <div class="col-md-4">
                            <div class="tramite-costo">
                                <span class="fs-7 fw-semibold text-gray-700">El estudiante paga</span>
                                <span class="tramite-costo-monto">{{ $concepto ? $soles($concepto->concepto_pago_monto) : '—' }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="form-text mt-3">
                        El costo es el monto de este concepto. Si aún no existe, créalo en
                        <a href="{{ route('administrador.concepto-pago') }}" target="_blank" rel="noopener">Conceptos de pago</a>.
                    </div>
                    @if ($compartenConcepto)
                        <div class="tramite-nota mt-4">
                            <x-tramite.icon name="alert-triangle" />
                            <span>También lo usa {{ collect($compartenConcepto)->join(', ', ' y ') }}: un mismo pago serviría para cualquiera de ellas.</span>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Requisitos --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="clipboard-check" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Requisitos</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Los adjunta el estudiante en PDF, en este orden</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    @if ($elegidos->isEmpty())
                        <div class="tramite-nota"><x-tramite.icon name="info-circle" /><span>Aún no pide ningún documento. Agrega al menos uno.</span></div>
                    @else
                        <ol class="tramite-requisitos">
                            @foreach ($elegidos as $i => $requisito)
                                <li class="tramite-requisito" wire:key="requisito-{{ $requisito->id_tramite_requisito }}">
                                    <span class="tramite-paso-num" aria-hidden="true">{{ $i + 1 }}</span>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="fw-bold text-gray-900">{{ $requisito->nombre }}</div>
                                        @if ($requisito->descripcion)
                                            <div class="fs-7 tramite-sub">{{ $requisito->descripcion }}</div>
                                        @endif
                                    </div>
                                    <div class="d-flex gap-1 flex-none">
                                        <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary" wire:click="moverRequisito({{ $requisito->id_tramite_requisito }}, -1)"
                                            title="Subir" aria-label="Subir {{ $requisito->nombre }}" @disabled($loop->first)>
                                            <x-tramite.icon name="arrow-up" class="fs-4" />
                                        </button>
                                        <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary" wire:click="moverRequisito({{ $requisito->id_tramite_requisito }}, 1)"
                                            title="Bajar" aria-label="Bajar {{ $requisito->nombre }}" @disabled($loop->last)>
                                            <x-tramite.icon name="arrow-down" class="fs-4" />
                                        </button>
                                        <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-danger" wire:click="quitarRequisito({{ $requisito->id_tramite_requisito }})"
                                            title="Quitar" aria-label="Quitar {{ $requisito->nombre }}">
                                            <x-tramite.icon name="trash" class="fs-4" />
                                        </button>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    {{-- is-invalid: para que tramite.js lleve la página hasta aquí si es el primer error --}}
                    @error('requisitos')
                        <div class="is-invalid text-danger fs-7 fw-semibold d-flex align-items-center gap-1 mt-3"><x-tramite.icon name="info-circle" />{{ $message }}</div>
                    @enderror
                    @if ($disponibles->isNotEmpty())
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
                            <span class="fs-7 fw-semibold text-gray-800 me-1">Agregar:</span>
                            @foreach ($disponibles as $requisito)
                                <button type="button" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-1"
                                    wire:click="agregarRequisito({{ $requisito->id_tramite_requisito }})" wire:key="disponible-{{ $requisito->id_tramite_requisito }}">
                                    <x-tramite.icon name="plus" />{{ $requisito->nombre }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Áreas --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="group" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Áreas que la evalúan</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Revisan en paralelo cuando Secretaría recibe la solicitud</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <div class="d-flex flex-wrap gap-6" role="group" aria-label="Áreas que la evalúan">
                        @foreach ($catalogoAreas as $area)
                            <label class="form-check form-check-custom form-check-solid align-items-center gap-3" wire:key="area-{{ $area->id_tramite_area }}">
                                <input class="form-check-input" type="checkbox" value="{{ $area->id_tramite_area }}" wire:model="areas" />
                                <span class="tramite-simbolo tramite-simbolo-sm {{ $area->tono() }}"><x-tramite.icon :name="$area->icono()" /></span>
                                <span class="form-check-label fw-semibold text-gray-800 m-0">{{ $area->nombre }}</span>
                            </label>
                        @endforeach
                    </div>
                    {{-- is-invalid: para que tramite.js lleve la página hasta aquí si es el primer error --}}
                    @error('areas')
                        <div class="is-invalid text-danger fs-7 fw-semibold d-flex align-items-center gap-1 mt-3"><x-tramite.icon name="info-circle" />{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Publicación --}}
            <div class="card card-flush">
                <div class="card-body p-6">
                    <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1">
                        <input class="form-check-input mt-1" type="checkbox" wire:model="activo" />
                        <span class="form-check-label">
                            <span class="fw-semibold text-gray-900 d-block">Publicada: los estudiantes pueden pedirla</span>
                            <span class="fs-7 tramite-sub">Para publicarla necesita su concepto de pago, un requisito y un área. Si la despublicas, las solicitudes en trámite siguen su curso.</span>
                        </span>
                    </label>
                    <div class="d-flex flex-wrap justify-content-end gap-3 mt-6">
                        <a href="{{ route('tramite.personal.tipos') }}" class="btn btn-light fw-semibold">Cancelar</a>
                        <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando...">{{ $idTipo ? 'Guardar cambios' : 'Crear constancia' }}</x-tramite.boton>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card card-flush tramite-vista-previa">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="eye" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Vista previa</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Cambia mientras la editas</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <div class="fs-7 fw-bold text-uppercase text-gray-700 mb-3">Así la ve el estudiante</div>
                    <div class="row g-4" aria-hidden="true">
                        <div class="col-sm-6">
                            <div class="fs-8 fw-semibold tramite-sub mb-2">En su inicio</div>
                            <div class="card card-flush h-100 tramite-tipo-disponible">
                                <div class="card-body d-flex flex-column gap-2 p-5">
                                    <x-tramite.icon :name="$icono" class="fs-2x {{ $tono }} tramite-texto mb-1 align-self-start" />
                                    <span class="fs-6 fw-bold text-gray-900">{{ $nombreVista }}</span>
                                    @if ($concepto)
                                        <span class="fs-4 fw-bold text-gray-800">{{ $soles($concepto->concepto_pago_monto) }}</span>
                                    @endif
                                    @if (trim($descripcion) !== '')
                                        <span class="fs-7 fw-semibold text-gray-700">{{ trim($descripcion) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="fs-8 fw-semibold tramite-sub mb-2">Al pedirla</div>
                            <div class="btn btn-outline btn-outline-dashed tramite-tipo d-flex flex-column align-items-start text-start w-100 p-5 pe-none">
                                <span class="d-flex align-items-center gap-2 fs-6 fw-bold text-gray-900">
                                    <x-tramite.icon :name="$icono" class="fs-3 {{ $tono }} tramite-texto" />{{ $nombreVista }}
                                </span>
                                <span class="fs-2 fw-bold text-gray-900 my-2">{{ $concepto ? $soles($concepto->concepto_pago_monto) : 'S/ —' }}</span>
                                <span class="fs-7 fw-semibold text-gray-700">Revisa: {{ $areasElegidas->isNotEmpty() ? $areasElegidas->pluck('nombre')->join(', ', ' y ') : '—' }}</span>
                                <span class="fs-7 fw-semibold text-gray-700">{{ $documentos }} y el pago</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-8 mb-3">
                        <span class="fs-7 fw-bold text-uppercase text-gray-700">Así sale la constancia</span>
                        <span class="tramite-chip fs-8"><x-tramite.icon name="info-circle" />Datos de ejemplo</span>
                    </div>
                    {{-- La hoja A4 (794 px de ancho) se reduce al ancho de la tarjeta; Alpine calcula la escala.
                         El iframe no corre scripts; allow-same-origin es para que cargue los logos de la página. --}}
                    <div class="tramite-vista-constancia" wire:ignore.self x-data="{}"
                        x-init="new ResizeObserver(() => $el.style.setProperty('--escala', $el.clientWidth / 794)).observe($el)">
                        <iframe srcdoc="{{ $constancia }}" sandbox="allow-same-origin" title="Vista previa de la constancia, con una estudiante ficticia" tabindex="-1"></iframe>
                    </div>
                    <p class="fs-7 tramite-sub mt-3 mb-0">
                        Con una estudiante ficticia. El texto de cada constancia aún no se edita aquí: llegará con su nuevo formato.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
