{{--
    Editor de un tipo de constancia (App\Http\Livewire\Tramite\Personal\EditarTipo). A la izquierda los datos por secciones; a la
    derecha, lo que cambia mientras se escribe: la fila como la ve el estudiante y la constancia, con una estudiante ficticia.
--}}
@php
    use App\Models\Tramite\Tipo;
    use App\Services\Tramite\AlmacenDocumentos;
    use App\Services\Tramite\Texto;

    $costo = $concepto ? Texto::soles($concepto->concepto_pago_monto) : '—';
    $comparten = Texto::enumerar(array_map(fn ($otro) => 'la ' . Texto::minuscula($otro), $compartenConcepto));
    $color = $color === Tipo::COLOR_DE_SOBRA ? null : $color;
@endphp
<div class="tramite-editor">
    <div class="d-grid gap-6 gap-xl-8">
        <x-tramite.tarjeta titulo="Datos" cuerpo="pt-4">
            <div class="row g-5">
                <x-tramite.campo label="Nombre" campo="nombre" para="tipo-nombre" requerido class="col-12 mb-0">
                    <x-tramite.input id="tipo-nombre" wire:model.debounce.400ms="nombre" maxlength="150" placeholder="Constancia de…" autocomplete="off" />
                </x-tramite.campo>
                <x-tramite.campo label="Qué acredita" campo="descripcion" para="tipo-descripcion" class="col-12 mb-0" ayuda="La lee el estudiante debajo del nombre.">
                    <x-tramite.input id="tipo-descripcion" tipo="textarea" class="corto" wire:model.debounce.400ms="descripcion" rows="2" maxlength="500" aria-describedby="tipo-descripcion-ayuda" />
                </x-tramite.campo>
                <fieldset class="col-12">
                    <legend class="form-label fs-6 fw-semibold text-gray-900">Ícono</legend>
                    <div class="tramite-iconos">
                        @foreach (Tipo::ICONOS as $opcion => $nombreIcono)
                            <label class="tramite-icono" title="{{ $nombreIcono }}" wire:key="icono-{{ $opcion }}"><input type="radio" class="visually-hidden" name="tipo-icono" value="{{ $opcion }}" wire:model="icono"><span class="visually-hidden">{{ $nombreIcono }}</span><x-tramite.icon :name="$opcion" /></label>
                        @endforeach
                    </div>
                    <x-tramite.error campo="icono" />
                </fieldset>
                <x-tramite.campo label="Sigla del número" campo="sigla" para="tipo-sigla" class="col-sm-5 mb-0">
                    <x-tramite.input id="tipo-sigla" class="text-uppercase" wire:model.debounce.400ms="sigla" maxlength="6" autocomplete="off" aria-describedby="tipo-sigla-ayuda" />
                </x-tramite.campo>
                <div class="col-sm-7"><p class="text-muted fs-7 tramite-al-lado" id="tipo-sigla-ayuda"><span>Va antes del número: la próxima será la <b class="text-gray-900 text-nowrap">N° {{ $hoja['numero'] }}</b>.{{ $tipo ? '' : ' Si no la escribes, se toma del nombre.' }}</span></p></div>
            </div>
            <p class="tramite-nota-pie"><span class="tramite-punto {{ Tipo::serieDe($color) }} me-2"></span>@if ($tipo)
                    {{ $color ? ucfirst($color) . ' es su color en los reportes y no cambia.' : 'En los reportes va en gris: los otros cuatro colores ya los usan las demás.' }}
                    Su código, «{{ $codigo }}», {{ $color ? 'tampoco' : 'no cambia' }}: lo usan las solicitudes ya hechas.
                @else
                    En los reportes irá en {{ $color ? "{$color}, el primer color libre" : 'gris: los otros cuatro colores ya los usan las demás' }}.
                    Su código{{ $codigo ? ", «{$codigo}»," : '' }} se toma del nombre y después no cambia.
                @endif</p>
        </x-tramite.tarjeta>

        <x-tramite.tarjeta titulo="Costo y requisitos" cuerpo="pt-4">
            <div class="row g-5">
                <x-tramite.campo label="Concepto de pago" campo="idConceptoPago" para="tipo-concepto" :requerido="(bool) $tipo" class="col-sm-8 mb-0">
                    <x-tramite.select id="tipo-concepto" wire:model="idConceptoPago" vacio="Elige el concepto">
                        @foreach ($conceptos as $opcion)
                            <option value="{{ $opcion->id_concepto_pago }}">{{ Texto::legible($opcion->concepto_pago) }}{{ (int) $opcion->concepto_pago_estado !== 1 ? ' (inactivo en SIEPG)' : '' }}</option>
                        @endforeach
                    </x-tramite.select>
                </x-tramite.campo>
                <div class="col-sm-4"><div class="tramite-paga"><span>El estudiante paga</span><b>{{ $costo }}</b></div></div>
                @if ($concepto && (int) $concepto->concepto_pago_estado !== 1)
                    <p class="col-12 mt-3 mb-0 tramite-ojo"><x-tramite.icon name="alert-triangle" /><span>Está inactivo en SIEPG: mientras siga así, nadie podría pagarla.</span></p>
                @endif
                @if ($compartenConcepto)
                    <p class="col-12 mt-3 mb-0 tramite-ojo"><x-tramite.icon name="alert-triangle" /><span>También {{ count($compartenConcepto) === 1 ? 'lo usa' : 'lo usan' }} {{ $comparten }}: un mismo pago serviría para cualquiera de {{ count($compartenConcepto) === 1 ? 'las dos' : 'ellas' }}.</span></p>
                @endif
                <div class="col-12 mt-2"><p class="text-muted fs-7 m-0">El costo es el monto del concepto. Si no existe, créalo en <a href="{{ route('administrador.concepto-pago') }}" target="_blank" rel="noopener" class="fw-semibold text-nowrap">Conceptos de pago</a>.</p></div>
            </div>

            <h3 class="tramite-subtitulo-seccion mt-7">Lo que adjunta el estudiante, en PDF</h3>
            @if ($elegidos->isEmpty())
                <p class="tramite-ojo mb-0"><x-tramite.icon name="alert-triangle" /><span>Todavía no pide ningún documento: agrega al menos uno.</span></p>
            @else
                <ol class="tramite-requisitos">
                    @foreach ($elegidos as $requisito)
                        @php
                            $id = $requisito->id_tramite_requisito;
                            $cual = Texto::minuscula($requisito->nombre);
                        @endphp
                        <li wire:key="requisito-{{ $id }}">
                            <div class="que"><div class="nombre">{{ $requisito->nombre }}</div>
                                <div class="detalle">{{ $requisito->descripcion }} Hasta {{ AlmacenDocumentos::tamanoLegible($requisito->maximoEnBytes()) }}.</div></div>
                            <div class="tramite-acciones">
                                <button type="button" id="subir-requisito-{{ $id }}" class="btn btn-sm btn-icon btn-light" title="Subir" aria-label="Subir {{ $cual }}"
                                    wire:click="moverRequisito({{ $id }}, -1)" @disabled($loop->first)><x-tramite.icon name="arrow-up" /></button>
                                <button type="button" id="bajar-requisito-{{ $id }}" class="btn btn-sm btn-icon btn-light" title="Bajar" aria-label="Bajar {{ $cual }}"
                                    wire:click="moverRequisito({{ $id }}, 1)" @disabled($loop->last)><x-tramite.icon name="arrow-down" /></button>
                                <button type="button" id="quitar-requisito-{{ $id }}" class="btn btn-sm btn-icon btn-light" title="Quitar" aria-label="Quitar {{ $cual }}"
                                    wire:click="quitarRequisito({{ $id }})"><x-tramite.icon name="trash" /></button>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
            <x-tramite.error campo="requisitos" class="is-invalid mt-3" tabindex="-1" />
            @if ($disponibles->isNotEmpty())
                <div class="d-flex flex-wrap gap-2 mt-3">
                    @foreach ($disponibles as $requisito)
                        <button type="button" class="btn btn-sm btn-light" wire:key="agregar-{{ $requisito->id_tramite_requisito }}"
                            wire:click="agregarRequisito({{ $requisito->id_tramite_requisito }})"><x-tramite.icon name="plus" />Agregar {{ Texto::minuscula($requisito->nombre) }}</button>
                    @endforeach
                </div>
            @endif
        </x-tramite.tarjeta>

        <x-tramite.tarjeta titulo="Texto de la constancia" sub="Todas usan el formato de la Oficina de Posgrado: solo cambian el título, el número y este texto." cuerpo="pt-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <label class="form-label m-0 fs-6 fw-semibold text-gray-900 required" for="tipo-texto">Después de «HACE CONSTAR QUE:»</label>
                {{-- El desplegable es de Metronic: Livewire no lo toca --}}
                <div wire:ignore><button type="button" class="btn btn-sm btn-light" data-kt-menu-trigger="click" data-kt-menu-placement="bottom-end"><x-tramite.icon name="plus" />Insertar un dato</button>
                    <div class="menu menu-sub menu-sub-dropdown tramite-datos-menu" data-kt-menu="true">
                        @foreach ($datosPlantilla as $clave => [$que, $ejemplo])
                            <button type="button" class="tramite-dato" data-insertar="{{ $clave }}" data-insertar-en="tipo-texto"><span>{{ $que }}</span><small>{{ $ejemplo }}</small></button>
                        @endforeach
                    </div></div>
            </div>
            <x-tramite.input id="tipo-texto" tipo="textarea" wire:model.debounce.600ms="plantilla" rows="6" maxlength="1500" aria-describedby="tipo-texto-ayuda" />
            <x-tramite.error campo="plantilla" />
            <p class="text-muted fs-7 mt-2 mb-0" id="tipo-texto-ayuda">Lo que va entre corchetes lo llena el sistema con los datos de cada estudiante. Lo que va entre guiones bajos sale en negrita.</p>
            <h3 class="tramite-subtitulo-seccion mt-6">Así se lee, con una estudiante de ejemplo</h3>
            <p class="tramite-recuadro suave tramite-leido">{!! $hoja['parrafo'] !!}</p>
            @if (! $esPredeterminado)
                <div class="tramite-vuelve" wire:key="vuelve"><span>{{ $esDeLaOficina ? 'Lo cambiaste: ya no es el de la Oficina de Posgrado.' : 'Cambiaste el texto general.' }}</span><button type="button" class="btn btn-sm btn-light" wire:click="textoPredeterminado"><x-tramite.icon name="arrow-back-up" />Volver al texto predeterminado</button></div>
            @endif
        </x-tramite.tarjeta>

        <div class="card tramite-guardar">
            <div class="card-body">
                <label class="tramite-interruptor" for="tipo-publicada"><input id="tipo-publicada" class="form-check-input" type="checkbox" role="switch" aria-label="Publicada" wire:model="activo">
                    <span class="si">Publicada</span><span class="no">Sin publicar</span></label>
                <p>@if (! $tipo) Para publicarla necesita su concepto de pago. Puedes crearla ahora y publicarla después.
                    @elseif ($tipo->activo) Los estudiantes pueden pedirla. Si la dejas sin publicar, las que están en trámite siguen su curso.
                    @else Los estudiantes no la ven. Al publicarla, podrán pedirla desde su inicio. @endif</p>
                <div class="tramite-acciones">
                    <x-tramite.enlace :href="route('tramite.personal.tipos')">Cancelar</x-tramite.enlace>
                    <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando…">{{ $tipo ? 'Guardar cambios' : 'Crear constancia' }}</x-tramite.boton>
                </div>
            </div>
        </div>
    </div>

    <div>
        <x-tramite.tarjeta titulo="Vista previa" sub="Cambia mientras escribes." cuerpo="pt-4" class="tramite-fija">
            <h3 class="tramite-subtitulo-seccion">Así la ve el estudiante</h3>
            <div class="tramite-recuadro tramite-como-estudiante" inert>
                <div class="tramite-pedir"><x-tramite.icon :name="$icono" />
                    <div class="que"><div class="nombre">{{ trim($nombre) !== '' ? trim($nombre) : 'Nombre de la constancia' }}</div>
                        <div class="detalle">{{ trim($descripcion) }}</div></div>
                    <div class="precio">{{ $costo }}</div><span class="btn btn-sm btn-light-primary">Pedir<x-tramite.icon name="chevron-right" class="ti-fin" /></span></div>
            </div>
            <h3 class="tramite-subtitulo-seccion mt-6">Así sale la constancia</h3>
            <x-tramite.hoja :dice="$hoja" />
            <p class="tramite-nota-pie pt-4">El número va bajo el título. El espacio después de la fecha queda libre para la firma y el sello del director.</p>
        </x-tramite.tarjeta>
    </div>
</div>
