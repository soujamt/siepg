{{--
    Reportes del módulo (App\Http\Livewire\Tramite\Personal\Reportes).
    Los filtros van en una sola fila sobre todo lo que filtran; mientras se recalcula, el contenido se atenúa sin saltar.
    El gráfico de constancias emitidas lo dibuja Alpine (tramiteGraficoEmitidas, en la página) con $grafico; cada
    constancia lleva su color (Tipo::tono) y sus mismos datos están en la tabla de abajo, para leerlos sin el mouse.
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
    $tipoElegido = filled($tipo) ? $tipos->firstWhere('id_tramite_tipo', (int) $tipo) : null;
    $tipoPorNombre = $tipos->keyBy('nombre');
    $series = $grafico['series'];
    $totalMes = array_map(fn (int $i) => array_sum(array_map(fn (array $serie) => $serie['datos'][$i], $series)), array_keys($grafico['meses']));
    $emitidas = array_sum($totalMes);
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
            <x-tramite.icon name="calendar" class="fs-3 text-gray-600 position-absolute top-50 translate-middle-y ms-4 z-index-1 pe-none" />
            <input x-ref="input" type="text" class="form-control form-control-solid ps-12" aria-label="Fechas del periodo" readonly />
        </div>

        {{-- Cada constancia con su color: el mismo de su columna en el gráfico --}}
        <div class="tramite-filtros" role="group" aria-label="Constancia">
            <button type="button" class="tramite-chip tramite-filtro tono-gris" wire:click="elegirTipo" aria-pressed="{{ $tipoElegido ? 'false' : 'true' }}">
                <x-tramite.icon name="layers" />Todas
            </button>
            @foreach ($tipos as $opcion)
                <button type="button" class="tramite-chip tramite-filtro {{ $opcion->tono }}" wire:key="filtro-{{ $opcion->id_tramite_tipo }}"
                    wire:click="elegirTipo({{ $opcion->id_tramite_tipo }})" title="{{ $opcion->nombre }}"
                    aria-pressed="{{ $tipoElegido?->id_tramite_tipo === $opcion->id_tramite_tipo ? 'true' : 'false' }}">
                    <x-tramite.icon :name="$opcion->simbolo" />{{ $opcion->corto }}
                </button>
            @endforeach
        </div>

        <x-tramite.boton color="light-success" icono="arrow-to-bottom" wire:click="exportar" cargando="Generando..."
            class="ms-md-auto w-100 w-md-auto text-nowrap">Exportar Excel</x-tramite.boton>
    </div>

    <div wire:loading.class="opacity-50" wire:target="periodo, elegirTipo, elegirRango">
        {{-- Resumen: las solicitudes registradas en el periodo y cómo están hoy --}}
        <div class="row g-5 mb-6">
            @foreach ([
                ['Solicitudes registradas', 'file-detail', 'tono-azul', $cifra($resumen['registradas']), $resumen['con_observaciones'] ? $resumen['con_observaciones'].' con alguna observación' : 'En el periodo'],
                ['Entregadas', 'check-circle', 'tono-verde', $cifra($resumen['entregadas']), $porcentaje === null ? '—' : $porcentaje.'% de las registradas'],
                ['En trámite', 'hourglass', 'tono-ambar', $cifra($resumen['en_tramite']), $enTramite ? implode(' · ', $enTramite) : 'Ninguna observada'],
                ['Anuladas', 'x-circle', 'tono-rojo', $cifra($resumen['anuladas']), $resumen['anuladas'] ? $soles($resumen['monto_anuladas']).' en pagos liberados' : '—'],
                ['Recaudado', 'credit-card', 'tono-gris', $soles($resumen['recaudado']), 'Sin contar las anuladas'],
                ['Atención promedio', 'clock', 'tono-gris', $dias($resumen['dias_atencion']), 'Del registro a la constancia firmada'],
            ] as [$etiqueta, $icono, $tono, $valor, $detalle])
                <div class="col-6 col-lg-4 col-xxl-2">
                    <div class="card card-flush h-100">
                        <div class="card-body d-flex flex-column gap-2 p-6">
                            <span class="d-flex align-items-center gap-2 text-gray-700 fw-semibold fs-7">
                                <x-tramite.icon :name="$icono" class="fs-4 {{ $tono }} tramite-texto" />{{ $etiqueta }}
                            </span>
                            <span class="fs-2x fw-bold text-gray-900 lh-1 text-nowrap">{{ $valor }}</span>
                            <span class="tramite-sub fs-8">{{ $detalle }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Constancias emitidas por mes, por tipo --}}
        <div class="card card-flush mb-6">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0 text-gray-900">Constancias emitidas por mes</h3>
                    <span class="tramite-sub fs-7 fw-semibold mt-1">{{ $tipoElegido?->nombre ?? 'Todas las constancias' }} · {{ $descripcionPeriodo }}</span>
                </div>
                <div class="card-toolbar">
                    <span class="tramite-chip">
                        <x-tramite.icon name="certification" />{{ $emitidas === 1 ? '1 emitida' : $cifra($emitidas).' emitidas' }}
                    </span>
                </div>
            </div>
            <div class="card-body pt-2">
                <div wire:ignore x-data="tramiteGraficoEmitidas($wire.entangle('grafico'))">
                    <div x-ref="grafico" x-show="total > 0" class="tramite-grafico" role="img" x-bind:aria-label="etiqueta()"></div>
                    <div x-show="total === 0" style="display: none;">
                        <x-tramite.vacio icono="chart-bar-columns">No se emitieron constancias en este periodo.</x-tramite.vacio>
                    </div>
                </div>
                <p class="fs-7 tramite-sub mt-2 mb-0">
                    Cuenta cada constancia en el mes en que se emitió, sin las de solicitudes anuladas. Pasa el mouse por una columna, o tócala, para ver el detalle.
                </p>

                @if ($series !== [])
                    <details wire:ignore.self class="tramite-datos-grafico mt-2">
                        <summary class="text-primary fw-semibold fs-7 py-2">Ver los datos del gráfico en una tabla</summary>
                        <div class="table-responsive mt-2">
                            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0 tramite-tabla tramite-cifras">
                                <caption class="visually-hidden">Constancias emitidas por mes: {{ $descripcionPeriodo }}</caption>
                                <thead>
                                    <tr class="text-gray-700 fw-bold fs-8 text-uppercase gs-0">
                                        <th>Mes</th>
                                        @foreach ($series as $serie)
                                            <th class="text-end" wire:key="col-{{ $serie['id'] }}">
                                                <span class="d-inline-flex align-items-center gap-2">
                                                    <span class="tramite-punto {{ $serie['tono'] }}" aria-hidden="true"></span>{{ $serie['corto'] }}
                                                </span>
                                            </th>
                                        @endforeach
                                        @if (count($series) > 1)
                                            <th class="text-end">Total</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="fw-semibold text-gray-800">
                                    @foreach ($grafico['meses'] as $i => $mes)
                                        <tr wire:key="mes-{{ $loop->index }}-{{ $mes }}">
                                            <td data-label="Mes" class="text-gray-900">{{ $mes }}</td>
                                            @foreach ($series as $serie)
                                                <td data-label="{{ $serie['corto'] }}" class="text-end">{{ $cifra($serie['datos'][$i]) }}</td>
                                            @endforeach
                                            @if (count($series) > 1)
                                                <td data-label="Total" class="text-end fw-bold text-gray-900">{{ $cifra($totalMes[$i]) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="fw-bold text-gray-900 border-top border-gray-300">
                                        <td data-label="Mes">Total</td>
                                        @foreach ($series as $serie)
                                            <td data-label="{{ $serie['corto'] }}" class="text-end">{{ $cifra(array_sum($serie['datos'])) }}</td>
                                        @endforeach
                                        @if (count($series) > 1)
                                            <td data-label="Total" class="text-end">{{ $cifra($emitidas) }}</td>
                                        @endif
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </details>
                @endif
            </div>
        </div>

        {{-- Por tipo --}}
        <div class="card card-flush mb-6">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0 text-gray-900">Solicitudes por tipo de constancia</h3>
                    <span class="tramite-sub fs-7 fw-semibold mt-1">Registradas en el periodo y cómo están hoy, de la más pedida a la menos pedida</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @if ($porTipo === [])
                    <x-tramite.vacio icono="certification">No hay solicitudes registradas en este periodo.</x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras">
                            <thead>
                                <tr class="text-gray-700 fw-bold fs-7 text-uppercase gs-0">
                                    <th class="min-w-175px">Constancia</th>
                                    <th class="text-end">Registradas</th>
                                    <th class="text-end">Entregadas</th>
                                    <th class="text-end">En trámite</th>
                                    <th class="text-end">Anuladas</th>
                                    <th class="text-end">Recaudado</th>
                                    <th class="text-end min-w-100px">Atención</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-800">
                                @foreach ($porTipo as $fila)
                                    <tr wire:key="tipo-{{ $fila['tipo'] }}">
                                        <td data-label="Constancia" class="text-gray-900">
                                            <span class="d-inline-flex align-items-center gap-2">
                                                <span class="tramite-punto {{ $tipoPorNombre->get($fila['tipo'])?->tono }}" aria-hidden="true"></span>{{ $fila['tipo'] }}
                                            </span>
                                        </td>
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
                    <p class="tramite-sub fs-7 mt-4 mb-0">Atención: días promedio del registro a la constancia firmada, de las que ya se firmaron.</p>
                @endif
            </div>
        </div>

        {{-- Por área --}}
        <div class="card card-flush">
            <div class="card-header pt-5 min-h-50px">
                <div class="card-title flex-column">
                    <h3 class="fw-bold fs-5 mb-0 text-gray-900">Evaluación por área</h3>
                    <span class="tramite-sub fs-7 fw-semibold mt-1">Revisiones de las solicitudes del periodo</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @if ($porArea === [])
                    <x-tramite.vacio icono="clipboard-detail">No hay áreas que evalúen expedientes.</x-tramite.vacio>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras">
                            <thead>
                                <tr class="text-gray-700 fw-bold fs-7 text-uppercase gs-0">
                                    <th class="min-w-175px">Área</th>
                                    <th class="text-end">Revisiones</th>
                                    <th class="text-end">Conformes</th>
                                    <th class="text-end">Observaciones</th>
                                    <th class="text-end">Pendientes</th>
                                    <th class="text-end min-w-125px">Hasta la conformidad</th>
                                </tr>
                            </thead>
                            <tbody class="fw-semibold text-gray-800">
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
                    <p class="tramite-sub fs-7 mt-4 mb-0">
                        Observaciones: veces que el área observó (un expediente puede observarse más de una vez).
                        Hasta la conformidad: días promedio desde que Secretaría deriva el expediente, incluido el tiempo que tardó el estudiante en corregir.
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>
