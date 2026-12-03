{{--
    Reportes del módulo (App\Http\Livewire\Tramite\Personal\Reportes).
    Los filtros van en una sola fila sobre todo lo que filtran; mientras se recalcula, el contenido se atenúa sin saltar.
    El gráfico lo dibuja Alpine (tramiteGraficoMensual, en la página) con los datos de $grafico; sus mismos datos
    están en la tabla de abajo, para leerlos sin pasar el mouse.
--}}
@php
    $cifra = fn (int|float $n) => number_format($n);
    $soles = fn (float $n) => 'S/ '.number_format($n, 2);
    $dias = fn (?float $n) => $n === null ? '—' : number_format($n, 1).' '.($n == 1 ? 'día' : 'días');
    $porcentaje = $resumen['registradas'] > 0 ? round($resumen['entregadas'] * 100 / $resumen['registradas']) : null;
    $enTramite = array_filter([
        $resumen['observadas'] ? $resumen['observadas'].' '.($resumen['observadas'] === 1 ? 'observada' : 'observadas') : null,
        $resumen['listas'] ? $resumen['listas'].' '.($resumen['listas'] === 1 ? 'lista' : 'listas').' para recoger' : null,
    ]);
@endphp
<div class="tramite-reportes">
    {{-- Filtros --}}
    <div class="d-flex flex-column flex-md-row flex-wrap align-items-stretch align-items-md-center gap-3 mb-6">
        <x-tramite.select wire:model="periodo" class="w-100 w-md-175px">
            @foreach ($periodos as $clave => $texto)
                <option value="{{ $clave }}">{{ $texto }}</option>
            @endforeach
        </x-tramite.select>

        <div wire:ignore class="position-relative w-100 w-md-250px"
            x-data="tramiteRangoFechas({ desde: $wire.entangle('desde'), hasta: $wire.entangle('hasta'), accion: 'elegirRango' })">
            <x-tramite.icon name="calendar" class="fs-3 text-gray-500 position-absolute top-50 translate-middle-y ms-4 z-index-1 pe-none" />
            <input x-ref="input" type="text" class="form-control form-control-solid ps-12" aria-label="Fechas del periodo" readonly />
        </div>

        <x-tramite.select wire:model="tipo" placeholder="Todas las constancias" :limpiar="true" class="w-100 w-md-225px">
            @foreach ($tipos as $tipoConstancia)
                <option value="{{ $tipoConstancia->id_tramite_tipo }}">{{ $tipoConstancia->nombre }}</option>
            @endforeach
        </x-tramite.select>

        <x-tramite.boton color="light-success" icono="arrow-to-bottom" wire:click="exportar" cargando="Generando..."
            class="ms-md-auto w-100 w-md-auto text-nowrap">Exportar Excel</x-tramite.boton>
    </div>

    <div wire:loading.class="opacity-50" wire:target="periodo, tipo, elegirRango">
        {{-- Resumen --}}
        <div class="row g-5 mb-6">
            @foreach ([
                ['Solicitudes registradas', $cifra($resumen['registradas']), $resumen['con_observaciones'] ? $resumen['con_observaciones'].' con alguna observación' : '—', null],
                ['Entregadas', $cifra($resumen['entregadas']), $porcentaje === null ? '—' : $porcentaje.'% de las registradas', 1],
                ['En trámite', $cifra($resumen['en_tramite']), $enTramite ? implode(' · ', $enTramite) : '—', 2],
                ['Anuladas', $cifra($resumen['anuladas']), $resumen['anuladas'] ? $soles($resumen['monto_anuladas']).' en pagos liberados' : '—', 3],
                ['Recaudado', $soles($resumen['recaudado']), 'Sin contar las anuladas', null],
                ['Atención promedio', $dias($resumen['dias_atencion']), 'Del registro a la constancia firmada', null],
            ] as [$etiqueta, $valor, $detalle, $serie])
                <div class="col-6 col-lg-4 col-xxl-2">
                    <div class="card card-flush h-100">
                        <div class="card-body d-flex flex-column gap-2 p-6">
                            <span class="d-flex align-items-center gap-2 text-gray-600 fw-semibold fs-7">
                                @if ($serie)
                                    <span class="tramite-serie tramite-serie-{{ $serie }}" aria-hidden="true"></span>
                                @endif
                                {{ $etiqueta }}
                            </span>
                            <span class="fs-2x fw-bold text-gray-900 lh-1 text-nowrap">{{ $valor }}</span>
                            <span class="text-gray-500 fs-8">{{ $detalle }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Por mes --}}
        <div class="card card-flush mb-6">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0">Solicitudes por mes de registro</h3>
                    <span class="text-gray-500 fs-7 fw-semibold mt-1">{{ $descripcionPeriodo }} · cada columna muestra cómo están hoy las solicitudes de ese mes</span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div wire:ignore x-data="tramiteGraficoMensual($wire.entangle('grafico'))">
                    <div x-ref="grafico" x-show="total > 0" class="tramite-grafico" role="img"
                        aria-label="Gráfico de columnas apiladas: solicitudes por mes de registro, entregadas, en trámite y anuladas. Los datos están en la tabla de abajo."></div>
                    <div x-show="total === 0" style="display: none;">
                        <x-tramite.vacio icono="chart-bar-columns">No hay solicitudes registradas en este periodo.</x-tramite.vacio>
                    </div>
                </div>

                <details wire:ignore.self class="tramite-datos-grafico mt-2">
                    <summary class="text-primary fw-semibold fs-7 py-2">Ver los datos del gráfico en una tabla</summary>
                    <div class="table-responsive mt-2">
                        <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0 tramite-tabla tramite-cifras">
                            <thead>
                                <tr class="text-gray-500 fw-bold fs-8 text-uppercase gs-0">
                                    <th>Mes</th>
                                    <th class="text-end">Registradas</th>
                                    <th class="text-end">Entregadas</th>
                                    <th class="text-end">En trámite</th>
                                    <th class="text-end">Anuladas</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-700">
                                @foreach ($meses as $mes)
                                    <tr wire:key="mes-{{ $loop->index }}-{{ $mes['mes'] }}">
                                        <td data-label="Mes" class="text-gray-900">{{ $mes['mes'] }}</td>
                                        <td data-label="Registradas" class="text-end">{{ $cifra($mes['registradas']) }}</td>
                                        <td data-label="Entregadas" class="text-end">{{ $cifra($mes['entregadas']) }}</td>
                                        <td data-label="En trámite" class="text-end">{{ $cifra($mes['en_tramite']) }}</td>
                                        <td data-label="Anuladas" class="text-end">{{ $cifra($mes['anuladas']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </div>

        {{-- Por tipo --}}
        <div class="card card-flush mb-6">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0">Por tipo de constancia</h3>
                    <span class="text-gray-500 fs-7 fw-semibold mt-1">De la más pedida a la menos pedida</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @if ($porTipo === [])
                    <x-tramite.vacio icono="certification">No hay solicitudes registradas en este periodo.</x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras">
                            <thead>
                                <tr class="text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                    <th class="min-w-175px">Constancia</th>
                                    <th class="text-end">Registradas</th>
                                    <th class="text-end"><span class="d-inline-flex align-items-center gap-2"><span class="tramite-serie tramite-serie-1"></span>Entregadas</span></th>
                                    <th class="text-end"><span class="d-inline-flex align-items-center gap-2"><span class="tramite-serie tramite-serie-2"></span>En trámite</span></th>
                                    <th class="text-end"><span class="d-inline-flex align-items-center gap-2"><span class="tramite-serie tramite-serie-3"></span>Anuladas</span></th>
                                    <th class="text-end">Recaudado</th>
                                    <th class="text-end min-w-100px">Atención</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-700">
                                @foreach ($porTipo as $fila)
                                    <tr wire:key="tipo-{{ $fila['tipo'] }}">
                                        <td data-label="Constancia" class="text-gray-900">{{ $fila['tipo'] }}</td>
                                        <td data-label="Registradas" class="text-end">{{ $cifra($fila['registradas']) }}</td>
                                        <td data-label="Entregadas" class="text-end">{{ $cifra($fila['entregadas']) }}</td>
                                        <td data-label="En trámite" class="text-end">{{ $cifra($fila['en_tramite']) }}</td>
                                        <td data-label="Anuladas" class="text-end">{{ $cifra($fila['anuladas']) }}</td>
                                        <td data-label="Recaudado" class="text-end text-nowrap">{{ $soles($fila['recaudado']) }}</td>
                                        <td data-label="Atención" class="text-end text-nowrap">{{ $dias($fila['dias_atencion']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @if (count($porTipo) > 1)
                                <tfoot>
                                    <tr class="fw-bold text-gray-900 border-top border-gray-300">
                                        <td data-label="Constancia">Total</td>
                                        <td data-label="Registradas" class="text-end">{{ $cifra($resumen['registradas']) }}</td>
                                        <td data-label="Entregadas" class="text-end">{{ $cifra($resumen['entregadas']) }}</td>
                                        <td data-label="En trámite" class="text-end">{{ $cifra($resumen['en_tramite']) }}</td>
                                        <td data-label="Anuladas" class="text-end">{{ $cifra($resumen['anuladas']) }}</td>
                                        <td data-label="Recaudado" class="text-end text-nowrap">{{ $soles($resumen['recaudado']) }}</td>
                                        <td data-label="Atención" class="text-end text-nowrap">{{ $dias($resumen['dias_atencion']) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    <p class="text-gray-500 fs-8 mt-4 mb-0">Atención: días promedio del registro a la constancia firmada, de las que ya se firmaron.</p>
                @endif
            </div>
        </div>

        {{-- Por área --}}
        <div class="card card-flush">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0">Evaluación por área</h3>
                    <span class="text-gray-500 fs-7 fw-semibold mt-1">Revisiones de las solicitudes del periodo</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @if ($porArea === [])
                    <x-tramite.vacio icono="clipboard-detail">No hay áreas que evalúen expedientes.</x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras">
                            <thead>
                                <tr class="text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                                    <th class="min-w-175px">Área</th>
                                    <th class="text-end">Revisiones</th>
                                    <th class="text-end">Conformes</th>
                                    <th class="text-end">Observaciones</th>
                                    <th class="text-end">Pendientes</th>
                                    <th class="text-end min-w-125px">Hasta la conformidad</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-700">
                                @foreach ($porArea as $fila)
                                    <tr wire:key="area-{{ $fila['area'] }}">
                                        <td data-label="Área" class="text-gray-900">{{ $fila['area'] }}</td>
                                        <td data-label="Revisiones" class="text-end">{{ $cifra($fila['revisiones']) }}</td>
                                        <td data-label="Conformes" class="text-end">{{ $cifra($fila['conformes']) }}</td>
                                        <td data-label="Observaciones" class="text-end">{{ $cifra($fila['observaciones']) }}</td>
                                        <td data-label="Pendientes" class="text-end">{{ $cifra($fila['pendientes']) }}</td>
                                        <td data-label="Hasta la conformidad" class="text-end text-nowrap">{{ $dias($fila['dias_conformidad']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-gray-500 fs-8 mt-4 mb-0">
                        Observaciones: veces que el área observó (un expediente puede observarse más de una vez).
                        Hasta la conformidad: días promedio desde que Secretaría deriva el expediente, incluido el tiempo que tardó el estudiante en corregir.
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>
