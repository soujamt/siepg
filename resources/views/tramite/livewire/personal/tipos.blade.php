{{--
    Mantenedor de tipos de constancia (App\Http\Livewire\Tramite\Personal\Tipos).
    La lista va en el orden que ven los estudiantes; crear y editar se hace en el modal #modalTipo.
--}}
@php
    $soles = fn ($monto) => 'S/ '.number_format((float) $monto, 2);
@endphp
<div>
    <div class="card card-flush">
        <div class="card-header pt-5 align-items-center gap-3">
            <div class="card-title flex-column">
                <h3 class="fw-bold fs-5 mb-0">{{ $tipos->count() }} {{ $tipos->count() === 1 ? 'tipo' : 'tipos' }} de constancia</h3>
                <span class="text-gray-500 fs-7 fw-semibold mt-1">En el orden en que los ven los estudiantes</span>
            </div>
            <div class="card-toolbar gap-2">
                <a href="{{ route('administrador.concepto-pago') }}" class="btn btn-light fw-semibold d-inline-flex align-items-center gap-2">
                    <x-tramite.icon name="dollar-circle" />Conceptos de pago
                </a>
                <x-tramite.boton icono="plus" wire:click="nuevo" data-bs-toggle="modal" data-bs-target="#modalTipo"
                    x-data="{}" x-on:click="$dispatch('tramite-titulo-tipo', 'Nuevo tipo de constancia')"
                    cargando="Abriendo...">Nuevo tipo</x-tramite.boton>
            </div>
        </div>
        <div class="card-body pt-4">
            @if ($tipos->isEmpty())
                <x-tramite.vacio icono="cog">Aún no hay tipos de constancia. Crea el primero con "Nuevo tipo".</x-tramite.vacio>
            @else
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla">
                        <thead>
                            <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                <th class="min-w-175px">Constancia</th>
                                <th class="min-w-100px">Costo</th>
                                <th class="min-w-150px">Adjunta y la evalúa</th>
                                <th>Solicitudes</th>
                                <th class="min-w-100px">Estado</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="fw-semibold text-gray-600">
                            @foreach ($tipos as $tipo)
                                @php
                                    $falta = $tipo->activo ? [] : $tipo->faltaParaActivar();
                                    $conceptoInactivo = $tipo->conceptoPago && (int) $tipo->conceptoPago->concepto_pago_estado !== 1;
                                @endphp
                                <tr wire:key="tipo-{{ $tipo->id_tramite_tipo }}">
                                    <td data-label="Constancia">
                                        <div class="d-flex flex-column">
                                            <span class="text-gray-900 fw-bold">{{ $tipo->nombre }}</span>
                                            @if ($tipo->descripcion)
                                                <span class="text-gray-600 fs-7">{{ $tipo->descripcion }}</span>
                                            @endif
                                            <span class="text-muted fs-8">Código: {{ $tipo->codigo }}</span>
                                        </div>
                                    </td>
                                    <td data-label="Costo">
                                        @if ($tipo->conceptoPago)
                                            <div class="d-flex flex-column">
                                                <span class="text-gray-900">{{ $soles($tipo->conceptoPago->concepto_pago_monto) }}</span>
                                                <span class="text-muted fs-7">{{ $tipo->conceptoPago->concepto_pago }}</span>
                                            </div>
                                        @else
                                            <span class="text-warning fs-7">Sin concepto de pago</span>
                                        @endif
                                    </td>
                                    <td data-label="Adjunta y la evalúa">
                                        <div class="d-flex flex-column">
                                            @if ($tipo->requisitos->isNotEmpty())
                                                <span class="text-gray-800 fs-7">{{ $tipo->requisitos->pluck('nombre')->join(', ', ' y ') }}</span>
                                            @else
                                                <span class="text-warning fs-7">Sin requisitos</span>
                                            @endif
                                            @if ($tipo->areas->isNotEmpty())
                                                <span class="text-muted fs-7">Evalúa {{ $tipo->areas->pluck('nombre')->join(', ', ' y ') }}</span>
                                            @else
                                                <span class="text-warning fs-7">Ningún área la evalúa</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="Solicitudes">
                                        <div class="d-flex flex-column">
                                            <span class="text-gray-800">{{ number_format($tipo->expedientes_count) }}</span>
                                            @if ($tipo->en_tramite_count)
                                                <span class="text-muted fs-7">{{ $tipo->en_tramite_count }} en trámite</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="Estado">
                                        <div class="d-flex flex-column align-items-end align-items-sm-start gap-1">
                                            @if ($tipo->activo)
                                                <span class="badge badge-light-success d-inline-flex align-items-center gap-1">
                                                    <x-tramite.icon name="check-circle" class="fs-7" />Publicada</span>
                                                @if ($conceptoInactivo)
                                                    <span class="text-warning fs-7">El concepto de pago está inactivo en SIEPG</span>
                                                @endif
                                            @else
                                                <span class="badge badge-light d-inline-flex align-items-center gap-1">
                                                    <x-tramite.icon name="eye-slash" class="fs-7" />Sin publicar</span>
                                                @if ($falta)
                                                    <span class="text-muted fs-7">Falta {{ collect($falta)->join(', ', ' y ') }}</span>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td class="acciones text-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                                wire:click="mover({{ $tipo->id_tramite_tipo }}, -1)" wire:loading.attr="disabled" wire:target="mover"
                                                title="Subir" aria-label="Subir {{ $tipo->nombre }}" @disabled($loop->first)>
                                                <x-tramite.icon name="arrow-up" class="fs-4" />
                                            </button>
                                            <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                                wire:click="mover({{ $tipo->id_tramite_tipo }}, 1)" wire:loading.attr="disabled" wire:target="mover"
                                                title="Bajar" aria-label="Bajar {{ $tipo->nombre }}" @disabled($loop->last)>
                                                <x-tramite.icon name="arrow-down" class="fs-4" />
                                            </button>
                                            <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                                wire:click="editar({{ $tipo->id_tramite_tipo }})" wire:loading.attr="disabled" wire:target="editar"
                                                data-bs-toggle="modal" data-bs-target="#modalTipo"
                                                x-data="{}" x-on:click="$dispatch('tramite-titulo-tipo', 'Editar tipo de constancia')"
                                                title="Editar" aria-label="Editar {{ $tipo->nombre }}">
                                                <x-tramite.icon name="pencil" class="fs-4" />
                                            </button>
                                            {{-- Cada botón con su wire:key: si Livewire reutilizara el nodo, el wire:click no se engancharía al cambiar de uno a otro --}}
                                            @if ($tipo->activo)
                                                <x-tramite.boton wire:key="despublicar-{{ $tipo->id_tramite_tipo }}" color="light" tamano="sm" target="cambiarEstado" cargando="..." x-data="{}"
                                                    x-on:click="$confirmar({ titulo: '¿Dejar de publicarla?', texto: {{ Js::from('Los estudiantes ya no podrán pedir la '.$tipo->nombre.'.'.($tipo->en_tramite_count ? ' Las '.$tipo->en_tramite_count.' solicitudes en trámite siguen su curso.' : '')) }}, confirmar: 'Sí, despublicar', icono: 'warning' }).then(ok => ok && $wire.cambiarEstado({{ $tipo->id_tramite_tipo }}))">
                                                    Despublicar</x-tramite.boton>
                                            @else
                                                <x-tramite.boton wire:key="publicar-{{ $tipo->id_tramite_tipo }}" color="light-success" tamano="sm" wire:click="cambiarEstado({{ $tipo->id_tramite_tipo }})"
                                                    cargando="...">Publicar</x-tramite.boton>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- El título se cambia al hacer clic, sin esperar a Livewire, para que no se vea el del uso anterior mientras carga.
         El que escucha va fuera del modal, sin x-data alrededor de los campos (regla 6 de tramite.js). --}}
    <span class="d-none" x-data="{}" x-on:tramite-titulo-tipo.window="document.getElementById('modalTipo_titulo').textContent = $event.detail"></span>
    <x-tramite.modal id="modalTipo" :titulo="$idTipo ? 'Editar tipo de constancia' : 'Nuevo tipo de constancia'" icono="cog"
        subtitulo="Los cambios valen para las solicitudes nuevas" cargando="nuevo, editar" :estatico="true">
        <x-tramite.campo label="Nombre" campo="nombre" :requerido="true">
            <x-tramite.input wire:model.defer="nombre" maxlength="150" placeholder="Constancia de ..." />
        </x-tramite.campo>

        <x-tramite.campo label="Código" campo="codigo"
            :ayuda="$idTipo ? 'No se cambia: identifica la plantilla de la constancia.' : 'Identificador interno, en minúsculas y sin espacios. Si lo dejas vacío, se toma del nombre.'">
            <x-tramite.input wire:model.defer="codigo" maxlength="30" placeholder="Se toma del nombre" :disabled="(bool) $idTipo" />
        </x-tramite.campo>

        <x-tramite.campo label="Descripción" campo="descripcion" ayuda="La ve el estudiante al elegir la constancia.">
            <x-tramite.input tipo="textarea" wire:model.defer="descripcion" rows="2" maxlength="500" />
        </x-tramite.campo>

        <x-tramite.campo label="Concepto de pago" campo="idConceptoPago">
            <x-tramite.select wire:model="idConceptoPago" placeholder="Elige el concepto" :limpiar="true" :buscar="true">
                @foreach ($conceptos as $concepto)
                    <option value="{{ $concepto->id_concepto_pago }}">
                        {{ $concepto->concepto_pago }} — {{ $soles($concepto->concepto_pago_monto) }}{{ (int) $concepto->concepto_pago_estado !== 1 ? ' (inactivo en SIEPG)' : '' }}
                    </option>
                @endforeach
            </x-tramite.select>
            <div class="form-text">
                El costo de la constancia es el monto de este concepto. Si aún no existe, créalo en
                <a href="{{ route('administrador.concepto-pago') }}" target="_blank" rel="noopener">Conceptos de pago</a>.
            </div>
            @if ($compartenConcepto)
                <div class="form-text text-warning d-flex align-items-start gap-1">
                    <x-tramite.icon name="info-circle" class="fs-6 mt-1" />
                    <span>También lo usa {{ collect($compartenConcepto)->join(', ', ' y ') }}: un mismo pago serviría para cualquiera de ellas.</span>
                </div>
            @endif
        </x-tramite.campo>

        <x-tramite.campo label="Documentos que adjunta el estudiante" campo="requisitos" :requerido="true">
            <div class="d-flex flex-column gap-4 mt-1">
                @foreach ($catalogoRequisitos as $requisito)
                    <label class="form-check form-check-custom form-check-solid align-items-start gap-1" wire:key="requisito-{{ $requisito->id_tramite_requisito }}">
                        <input class="form-check-input mt-1" type="checkbox" value="{{ $requisito->id_tramite_requisito }}" wire:model.defer="requisitos" />
                        <span class="form-check-label d-flex flex-column">
                            <span class="fw-semibold text-gray-800">{{ $requisito->nombre }}</span>
                            @if ($requisito->descripcion)
                                <span class="text-muted fs-7">{{ $requisito->descripcion }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
        </x-tramite.campo>

        <x-tramite.campo label="Áreas que la evalúan" campo="areas" :requerido="true"
            ayuda="Revisan en paralelo. Se asignan cuando Secretaría recibe la solicitud.">
            <div class="d-flex flex-wrap gap-6 mt-1">
                @foreach ($catalogoAreas as $area)
                    <label class="form-check form-check-custom form-check-solid" wire:key="area-{{ $area->id_tramite_area }}">
                        <input class="form-check-input" type="checkbox" value="{{ $area->id_tramite_area }}" wire:model.defer="areas" />
                        <span class="form-check-label fw-semibold text-gray-800">{{ $area->nombre }}</span>
                    </label>
                @endforeach
            </div>
        </x-tramite.campo>

        <div class="fv-row mb-0">
            <label class="form-check form-switch form-check-custom form-check-solid">
                <input class="form-check-input" type="checkbox" wire:model.defer="activo" />
                <span class="form-check-label fw-semibold text-gray-800">Publicada: los estudiantes pueden pedirla</span>
            </label>
        </div>

        <x-slot name="pie">
            <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cancelar</x-tramite.boton>
            <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando...">Guardar</x-tramite.boton>
        </x-slot>
    </x-tramite.modal>
</div>
