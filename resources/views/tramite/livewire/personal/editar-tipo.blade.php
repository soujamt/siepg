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
                    <div class="row g-6 mt-0">
                        <div class="col-md-5">
                            <x-tramite.campo label="Sigla del número" campo="sigla" para="tipo-sigla" class="mb-0"
                                ayuda="Va antes del número de la constancia: N° CNA816. De una a seis letras, distinta en cada constancia. Si la dejas vacía, se toma del nombre.">
                                <x-tramite.input id="tipo-sigla" wire:model.debounce.400ms="sigla" maxlength="6" placeholder="Se toma del nombre"
                                    class="text-uppercase fw-bold" autocomplete="off" />
                            </x-tramite.campo>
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

            {{-- Texto de la constancia --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="pen" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Texto de la constancia</h2>
                        <span class="fs-7 tramite-sub fw-semibold">A la derecha, con los datos de una estudiante ficticia</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <p class="fs-7 tramite-sub mb-3">Va después de «HACE CONSTAR QUE:». Todas las constancias usan el formato de la Oficina
                        de Posgrado; solo cambian el título, el número y este texto.</p>
                    <label class="visually-hidden" for="tipo-plantilla">Texto de la constancia</label>
                    <x-tramite.input id="tipo-plantilla" tipo="textarea" wire:model.debounce.600ms="plantilla" rows="6" maxlength="1500"
                        class="tramite-plantilla" />
                    @error('plantilla')
                        <div class="invalid-feedback d-flex align-items-center gap-1">
                            <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                        </div>
                    @enderror

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3" x-data="{
                        insertar(clave) {
                            const campo = document.getElementById('tipo-plantilla');
                            const desde = campo.selectionStart ?? campo.value.length;
                            const hasta = campo.selectionEnd ?? desde;
                            campo.value = campo.value.slice(0, desde) + clave + campo.value.slice(hasta);
                            campo.dispatchEvent(new Event('input', { bubbles: true }));
                            campo.focus();
                            campo.setSelectionRange(desde + clave.length, desde + clave.length);
                        }
                    }">
                        <span class="fs-7 fw-semibold text-gray-800 me-1">Insertar un dato:</span>
                        {{-- Sin $descripcion: es la del tipo, que usa la vista previa de la tarjeta --}}
                        @foreach ($datosPlantilla as $clave => [$nombreDato, $ejemploDato])
                            <button type="button" class="tramite-chip tono-gris border-0 fs-8" x-on:click="insertar({{ Js::from($clave) }})"
                                title="{{ $nombreDato }}. Ejemplo: {{ $ejemploDato }}">
                                <x-tramite.icon name="plus" />{{ $clave }}
                            </button>
                        @endforeach
                    </div>
                    <div class="form-text mt-3">
                        Lo que va entre corchetes se llena con los datos de cada estudiante; el nombre y el programa salen en negrita.
                        Entre guiones bajos va en negrita: _no registra deuda pendiente_. [PROGRAMA] ya lleva su artículo: escribe
                        «de [PROGRAMA]» y saldrá «de la MAESTRÍA…» o «del DOCTORADO…». [O/A] es la letra según el estudiante:
                        egresad[O/A]. Las fechas de matrícula y de egreso y el ciclo no están en SIEPG: si el texto los lleva,
                        Secretaría los toma del récord académico al generar la constancia.
                    </div>
                    <div class="fs-8 fw-bold text-uppercase text-gray-700 mt-5 mb-2">Así se lee, con una estudiante ficticia</div>
                    <p class="tramite-plantilla-vista mb-0" wire:loading.class="opacity-50" wire:target="plantilla">{!! $parrafo !!}</p>
                    @unless ($esPredeterminado)
                        <button type="button" class="btn btn-sm btn-light fw-semibold d-inline-flex align-items-center gap-2 mt-4"
                            wire:click="textoPredeterminado" wire:loading.attr="disabled" wire:target="textoPredeterminado">
                            <x-tramite.icon name="undo" />Volver al texto predeterminado
                        </button>
                    @endunless
                </div>
            </div>

            {{-- Ruta --}}
            <div class="card card-flush">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon name="git-branch" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Ruta</h2>
                        <span class="fs-7 tramite-sub fw-semibold">La misma para todas las constancias, una etapa tras otra</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <ol class="tramite-ruta">
                        @foreach (\App\Services\Tramite\Ruta::ETAPAS as [$etapa, $quien, $simbolo])
                            <li><x-tramite.icon :name="$simbolo" /><span><span class="fw-semibold text-gray-900">{{ $etapa }}</span> · {{ $quien }}</span></li>
                        @endforeach
                    </ol>
                </div>
            </div>

            {{-- Publicación --}}
            <div class="card card-flush">
                <div class="card-body p-6">
                    <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1">
                        <input class="form-check-input mt-1" type="checkbox" wire:model="activo" />
                        <span class="form-check-label">
                            <span class="fw-semibold text-gray-900 d-block">Publicada: los estudiantes pueden pedirla</span>
                            <span class="fs-7 tramite-sub">Para publicarla necesita su concepto de pago y un requisito. Si la despublicas, las solicitudes en trámite siguen su curso.</span>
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
                            <div class="fs-8 fw-semibold tramite-sub mb-2">En Mis trámites</div>
                            <x-tramite.tipo-opcion mini :nombre="$nombreVista" :texto="trim($descripcion)" :icono="$icono" :tono="$tono"
                                :costo="$concepto?->concepto_pago_monto" :documentos="$elegidos->count()" />
                        </div>
                        <div class="col-sm-6">
                            <div class="fs-8 fw-semibold tramite-sub mb-2">Al pedirla, elegida</div>
                            <x-tramite.tipo-opcion elegida :nombre="$nombreVista" :texto="trim($descripcion)" :icono="$icono" :tono="$tono"
                                :costo="$concepto?->concepto_pago_monto" :documentos="$elegidos->count()" />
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
                        Con una estudiante ficticia y el cargo del director que registró Administración. El número va bajo el título,
                        con la sigla de esta constancia; el espacio después de la fecha queda libre para la firma y el sello del director.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
