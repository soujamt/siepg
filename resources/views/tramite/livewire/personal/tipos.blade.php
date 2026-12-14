{{--
    Tipos de constancia (App\Http\Livewire\Tramite\Personal\Tipos): una tarjeta por tipo con su color e ícono, en
    el orden en que los ven los estudiantes. Crear y editar se hace en su página (tramite.personal.tipos.nuevo/editar).
--}}
@php
    $soles = fn ($monto) => 'S/ '.number_format((float) $monto, 2);
    $publicadas = $tipos->where('activo', true)->count();
@endphp
<div>
    @if ($tipos->isEmpty())
        <div class="card card-flush">
            <div class="card-body">
                <x-tramite.vacio icono="certification">Aún no hay tipos de constancia. Crea el primero con "Nueva constancia".</x-tramite.vacio>
            </div>
        </div>
    @else
        <p class="fs-6 tramite-sub fw-semibold mb-6">
            {{ $tipos->count() === 1 ? '1 constancia' : $tipos->count().' constancias' }}
            ({{ $publicadas === 1 ? '1 publicada' : $publicadas.' publicadas' }}), en el orden en que las ven los estudiantes.
            Todas siguen la misma ruta: Secretaría la recibe, las áreas la revisan y Secretaría la emite para la firma del director.
        </p>

        <div class="row g-5">
            @foreach ($tipos as $tipo)
                @php
                    $falta = $tipo->activo ? [] : $tipo->faltaParaActivar();
                    $conceptoInactivo = $tipo->conceptoPago && (int) $tipo->conceptoPago->concepto_pago_estado !== 1;
                @endphp
                <div class="col-lg-6" wire:key="tipo-{{ $tipo->id_tramite_tipo }}">
                    <div class="card card-flush h-100 tramite-tipo-tarjeta {{ $tipo->tono }}">
                        <div class="card-body p-6 p-lg-8 d-flex flex-column gap-5">
                            <div class="d-flex align-items-start gap-4">
                                <span class="tramite-simbolo"><x-tramite.icon :name="$tipo->simbolo" /></span>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <h3 class="fs-4 fw-bold text-gray-900 mb-0">{{ $tipo->nombre }}</h3>
                                        @if ($tipo->activo)
                                            <span class="badge badge-light-success fw-bold d-inline-flex align-items-center gap-1 fs-8">
                                                <x-tramite.icon name="check-circle" />Publicada</span>
                                        @else
                                            <span class="badge badge-light fw-bold text-gray-800 d-inline-flex align-items-center gap-1 fs-8">
                                                <x-tramite.icon name="eye-slash" />Sin publicar</span>
                                        @endif
                                    </div>
                                    @if ($tipo->descripcion)
                                        <p class="fs-6 text-gray-700 mb-0">{{ $tipo->descripcion }}</p>
                                    @else
                                        <p class="fs-6 tramite-sub fst-italic mb-0">Sin descripción para el estudiante.</p>
                                    @endif
                                </div>
                            </div>

                            <div class="tramite-tipo-datos">
                                <div>
                                    <div class="fs-8 fw-bold text-uppercase text-gray-700">Costo</div>
                                    @if ($tipo->conceptoPago)
                                        <div class="fs-3 fw-bolder text-gray-900 mt-1">{{ $soles($tipo->conceptoPago->concepto_pago_monto) }}</div>
                                        <div class="fs-8 tramite-sub">{{ $tipo->conceptoPago->concepto_pago }}</div>
                                    @else
                                        <div class="fs-7 fw-semibold text-gray-800 mt-1 d-flex align-items-start gap-1">
                                            <x-tramite.icon name="alert-triangle" class="tono-ambar tramite-texto mt-1" />Sin concepto de pago</div>
                                    @endif
                                </div>
                                <div>
                                    <div class="fs-8 fw-bold text-uppercase text-gray-700">Adjunta</div>
                                    @if ($tipo->requisitos->isNotEmpty())
                                        <ul class="tramite-lista-mini">
                                            @foreach ($tipo->requisitos as $requisito)
                                                <li><x-tramite.icon name="file-detail" />{{ $requisito->nombre }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <div class="fs-7 fw-semibold text-gray-800 mt-1">Ningún documento</div>
                                    @endif
                                </div>
                                <div>
                                    <div class="fs-8 fw-bold text-uppercase text-gray-700">La revisan</div>
                                    @if ($tipo->areas->isNotEmpty())
                                        <ul class="tramite-lista-mini">
                                            @foreach ($tipo->areas as $area)
                                                <li><x-tramite.icon :name="$area->icono()" />{{ $area->nombre }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <div class="fs-7 fw-semibold text-gray-800 mt-1">Ningún área</div>
                                    @endif
                                </div>
                            </div>

                            @if ($falta)
                                <div class="tramite-nota">
                                    <x-tramite.icon name="info-circle" />
                                    <span>Para publicarla falta {{ collect($falta)->join(', ', ' y ') }}.</span>
                                </div>
                            @elseif ($tipo->activo && $conceptoInactivo)
                                <div class="tramite-nota">
                                    <x-tramite.icon name="alert-triangle" />
                                    <span>Su concepto de pago está inactivo en SIEPG: los estudiantes no podrán registrar el pago.</span>
                                </div>
                            @endif

                            <div class="d-flex flex-wrap align-items-center gap-3 mt-auto">
                                <span class="fs-7 fw-semibold tramite-sub me-auto d-inline-flex align-items-center gap-1">
                                    <x-tramite.icon name="chart-bar-columns" />
                                    {{ $tipo->emitidas_count === 1 ? '1 emitida' : number_format($tipo->emitidas_count).' emitidas' }} en {{ $anio }}
                                    · {{ $tipo->en_tramite_count }} en trámite
                                </span>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                        wire:click="mover({{ $tipo->id_tramite_tipo }}, -1)" wire:loading.attr="disabled" wire:target="mover"
                                        title="Mostrarla antes" aria-label="Mostrar antes la {{ $tipo->nombre }}" @disabled($loop->first)>
                                        <x-tramite.icon name="arrow-up" class="fs-4" />
                                    </button>
                                    <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-primary"
                                        wire:click="mover({{ $tipo->id_tramite_tipo }}, 1)" wire:loading.attr="disabled" wire:target="mover"
                                        title="Mostrarla después" aria-label="Mostrar después la {{ $tipo->nombre }}" @disabled($loop->last)>
                                        <x-tramite.icon name="arrow-down" class="fs-4" />
                                    </button>
                                    {{-- Cada botón con su wire:key: si Livewire reutilizara el nodo, el wire:click no se engancharía al cambiar de uno a otro --}}
                                    @if ($tipo->activo)
                                        <x-tramite.boton wire:key="despublicar-{{ $tipo->id_tramite_tipo }}" color="light" tamano="sm" icono="eye-slash" target="cambiarEstado" cargando="..." x-data="{}"
                                            x-on:click="$confirmar({ titulo: '¿Dejar de publicarla?', texto: {{ Js::from('Los estudiantes ya no podrán pedir la '.$tipo->nombre.'.'.($tipo->en_tramite_count ? ' Las '.$tipo->en_tramite_count.' solicitudes en trámite siguen su curso.' : '')) }}, confirmar: 'Sí, despublicar', icono: 'warning' }).then(ok => ok && $wire.cambiarEstado({{ $tipo->id_tramite_tipo }}))">
                                            Despublicar</x-tramite.boton>
                                    @else
                                        <x-tramite.boton wire:key="publicar-{{ $tipo->id_tramite_tipo }}" color="light-success" tamano="sm" icono="eye"
                                            wire:click="cambiarEstado({{ $tipo->id_tramite_tipo }})" cargando="...">Publicar</x-tramite.boton>
                                    @endif
                                    <a href="{{ route('tramite.personal.tipos.editar', $tipo) }}" class="btn btn-sm btn-light-primary fw-semibold d-inline-flex align-items-center gap-1">
                                        <x-tramite.icon name="pencil" />Editar
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
