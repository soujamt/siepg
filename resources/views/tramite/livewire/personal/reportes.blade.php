{{--
    Reportes del módulo (App\Http\Livewire\Tramite\Personal\Reportes): las solicitudes registradas en el periodo y cómo están
    hoy, las constancias emitidas cada mes y la revisión de cada área. Los filtros van en la banda, sobre todo lo que cambian.
    Cada constancia lleva su color (Tipo::serie) en el gráfico y en las tablas. El gráfico es una lista: cada mes se puede enfocar
    y dice su detalle, y los mismos números están debajo, en una tabla.
--}}
@php
    use App\Services\Tramite\ReporteTramite;
    use App\Services\Tramite\Texto;
    use Carbon\CarbonImmutable;

    $cifra = fn (int $n) => number_format($n);
    [$tope, $paso] = ReporteTramite::escala(max($grafico['totales']));
    $parte = fn (int $n) => round(100 * $n / $tope, 3) . '%';
    $dias = fn (?float $n) => $n === null ? '—' : (float) number_format($n, 1, '.', '') . ($n === 1.0 ? ' día' : ' días');

    $registradas = $resumen['registradas'];
    $elegido = filled($tipo) ? $tipos->get((int) $tipo) : null;
    $nada = $registradas === 0 && $emitidas === 0;

    $siguen = Texto::enumerar(array_filter([
        $resumen['observadas'] ? $cifra($resumen['observadas']) . ($resumen['observadas'] === 1 ? ' observada' : ' observadas') : null,
        $resumen['listas'] ? $cifra($resumen['listas']) . ($resumen['listas'] === 1 ? ' lista' : ' listas') . ' para recoger' : null,
    ]));
    $partes = [
        ['hecho', $resumen['entregadas'], $resumen['entregadas'] === 1 ? 'entregada' : 'entregadas', $registradas ? round(100 * $resumen['entregadas'] / $registradas) . ' % de las registradas' : ''],
        ['curso', $resumen['en_tramite'], 'en trámite', $siguen ?: 'Ninguna observada'],
        ['anulado', $resumen['anuladas'], $resumen['anuladas'] === 1 ? 'anulada' : 'anuladas', Texto::soles($resumen['monto_anuladas']) . ' en pagos liberados'],
    ];

    $series = $grafico['series'];
    $meses = count($grafico['nombres']);
@endphp
<x-tramite.pagina titulo="Reportes" descripcion="Las solicitudes del periodo y cómo están hoy, y las constancias que se emitieron cada mes.">
    @unless ($nada)
        <x-slot name="acciones">
            <x-tramite.boton color="light-primary" icono="file-spreadsheet" wire:click="exportar" cargando="Preparando…" class="text-nowrap">Exportar a Excel</x-tramite.boton>
        </x-slot>
    @endunless
    <x-slot name="banda">
        <div class="tramite-filtros en-banda">
            <x-tramite.select wire:model="periodo" class="periodo" aria-label="Periodo">
                @foreach ($periodos as $clave => $texto)
                    <option value="{{ $clave }}">{{ $texto }}</option>
                @endforeach
            </x-tramite.select>
            <div @class(['tramite-buscar fechas', 'con-error' => $errors->has('fechas')])>
                <x-tramite.icon name="calendar" />
                <label class="visually-hidden" for="rep-fechas">Fechas</label>
                <div wire:ignore x-data="tramiteRangoFechas({ desde: $wire.entangle('desde'), hasta: $wire.entangle('hasta'), accion: 'elegirRango' })">
                    <input id="rep-fechas" x-ref="input" type="text" class="form-control" readonly
                        value="{{ CarbonImmutable::parse($desde)->format('d/m/Y') }} – {{ CarbonImmutable::parse($hasta)->format('d/m/Y') }}">
                </div>
            </div>
            <x-tramite.select wire:model="tipo" vacio="Todas las constancias" class="tipo" aria-label="Constancia">
                @foreach ($tipos as $una)
                    <option value="{{ $una->id_tramite_tipo }}">{{ $una->nombre }}</option>
                @endforeach
            </x-tramite.select>
            <x-tramite.error campo="fechas" />
        </div>
    </x-slot>

    <div wire:loading.delay.class="opacity-50" wire:target="periodo, tipo, elegirRango">
        @if ($nada)
            <x-tramite.mensaje icono="chart-bar" titulo="No hay solicitudes en este periodo"
                texto="Cuando lleguen las primeras, aquí verás cuántas se piden, cuánto demoran y cuánto se recauda. Si ya hay, prueba con otras fechas o con todas las constancias." />
        @else
            {{-- Las solicitudes registradas en el periodo, y cómo están hoy --}}
            <section class="card tramite-resumen mb-6 mb-xl-8" aria-labelledby="resumen-titulo">
                <div class="card-body">
                    <div class="cuantas">
                        <h2 id="resumen-titulo"><b>{{ $cifra($registradas) }}</b> {{ $registradas === 1 ? 'solicitud' : 'solicitudes' }}{{ $elegido ? ' de ' . Texto::minuscula($elegido->nombre) : '' }} {{ $registradas === 1 ? 'registrada' : 'registradas' }} {{ $enPalabras }}</h2>
                        @if ($registradas)
                            <div class="tramite-partes" role="img" aria-label="{{ implode(', ', array_map(fn (array $p) => "{$cifra($p[1])} {$p[2]}", $partes)) }}">
                                @foreach ($partes as [$clase, $cuantas])
                                    @if ($cuantas)
                                        <span class="{{ $clase }}" style="flex-grow: {{ $cuantas }}" wire:key="parte-{{ $clase }}"></span>
                                    @endif
                                @endforeach
                            </div>
                            <ul>
                                @foreach ($partes as [$clase, $cuantas, $como, $detalle])
                                    <li><span class="tramite-punto {{ $clase }}"></span><div><b>{{ $cifra($cuantas) }}</b> {{ $como }}@if ($cuantas)<small>{{ $detalle }}</small>@endif</div></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="tramite-sub">Las constancias de abajo son de solicitudes registradas antes.</p>
                        @endif
                    </div>
                    @if ($registradas)
                        <dl>
                            <div><dt>Recaudado</dt><dd>{{ Texto::soles($resumen['recaudado']) }}<small>Sin contar las anuladas</small></dd></div>
                            <div><dt>Atención promedio</dt><dd>{{ $dias($resumen['dias_atencion']) }}<small>{{ $resumen['dias_atencion'] === null ? 'Todavía no se firma ninguna' : 'Del registro a la constancia firmada' }}</small></dd></div>
                        </dl>
                    @endif
                </div>
            </section>

            {{-- Las que se generaron cada mes, por tipo --}}
            <x-tramite.tarjeta titulo="Constancias emitidas por mes" cuerpo="pt-4" :class="$registradas ? 'mb-6 mb-xl-8' : ''"
                :sub="($emitidas ? $cifra($emitidas) . ' en el periodo, por' : 'Por') . ' la fecha en que se generaron. Sin las anuladas.'">
                @if ($emitidas === 0)
                    <x-tramite.vacio titulo="Todavía no se genera ninguna en estas fechas" :icono="false" />
                @else
                    <ul class="tramite-leyenda" aria-label="Colores">
                        @foreach ($series as $serie)
                            <li wire:key="leyenda-{{ $serie['id'] }}"><span class="tramite-punto {{ $serie['serie'] }}"></span>{{ $serie['corto'] }}</li>
                        @endforeach
                    </ul>
                    <div @class(['tramite-columnas', 'abreviada' => $meses > 6, 'larga' => $meses > 12])>
                        <div class="guias" aria-hidden="true">
                            @for ($y = 0; $y <= $tope; $y += $paso)
                                <span style="bottom: {{ $parte($y) }}"><i>{{ $cifra($y) }}</i></span>
                            @endfor
                        </div>
                        <ol aria-label="Constancias emitidas por mes">
                            @foreach ($grafico['nombres'] as $i => $nombre)
                                @php
                                    $total = $grafico['totales'][$i];
                                    [$mes, $anio] = array_pad(explode(' de ', $nombre), 2, null);
                                    $detalle = implode(', ', array_map(fn (array $serie) => "{$serie['corto']} {$cifra($serie['datos'][$i])}", $series));
                                @endphp
                                <li class="columna" tabindex="0" wire:key="mes-{{ $grafico['meses'][$i] }}"
                                    aria-label="{{ $nombre }}: {{ $total === 0 ? 'ninguna constancia' : $cifra($total) . ($total === 1 ? ' constancia. ' : ' constancias. ') . $detalle }}">
                                    <div class="pila" aria-hidden="true">
                                        @if ($total)
                                            <b style="bottom: {{ $parte($total) }}">{{ $cifra($total) }}</b>
                                        @endif
                                        @foreach ($series as $serie)
                                            @if ($serie['datos'][$i])
                                                <span class="{{ $serie['serie'] }}" style="height: {{ $parte($serie['datos'][$i]) }}" wire:key="tramo-{{ $serie['id'] }}"></span>
                                            @endif
                                        @endforeach
                                        <div class="globo" style="bottom: calc({{ $parte($total) }} + 1.9rem)">
                                            <div class="titulo">{{ $nombre }}<b>{{ $cifra($total) }}</b></div>
                                            @if ($total)
                                                <ul>
                                                    @foreach ($series as $serie)
                                                        <li wire:key="detalle-{{ $serie['id'] }}"><span class="tramite-punto {{ $serie['serie'] }}"></span>{{ $serie['corto'] }}<b>{{ $cifra($serie['datos'][$i]) }}</b></li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="mes" aria-hidden="true">{{ mb_substr($mes, 0, 1) }}<span class="abre">{{ mb_substr($mes, 1, 2) }}</span><span class="resto">{{ mb_substr($mes, 3) }}</span>@if ($anio && ($loop->first || $mes === 'Enero'))<small>{{ $anio }}</small>@endif</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <details class="tramite-mas mt-4" wire:ignore.self>
                        <summary><x-tramite.icon name="chevron-down" />Ver los números en una tabla</summary>
                        <div class="table-responsive mt-3">
                            <table class="table table-row-dashed fs-6 gy-2 mb-0 tramite-cifras" aria-label="Constancias emitidas por mes">
                                <thead>
                                    <tr>
                                        <th>Mes</th>
                                        @foreach ($series as $serie)
                                            <th wire:key="columna-{{ $serie['id'] }}"><span class="tramite-punto {{ $serie['serie'] }}"></span>{{ $serie['corto'] }}</th>
                                        @endforeach
                                        @if (count($series) > 1)
                                            <th>Total</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($grafico['nombres'] as $i => $nombre)
                                        <tr wire:key="fila-{{ $grafico['meses'][$i] }}">
                                            <th scope="row">{{ $nombre }}</th>
                                            @foreach ($series as $serie)
                                                <td>{{ $cifra($serie['datos'][$i]) }}</td>
                                            @endforeach
                                            @if (count($series) > 1)
                                                <td class="total">{{ $cifra($grafico['totales'][$i]) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                                @if ($meses > 1)
                                    <tfoot>
                                        <tr>
                                            <th scope="row">Total</th>
                                            @foreach ($series as $serie)
                                                <td>{{ $cifra(array_sum($serie['datos'])) }}</td>
                                            @endforeach
                                            @if (count($series) > 1)
                                                <td>{{ $cifra($emitidas) }}</td>
                                            @endif
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </details>
                @endif
            </x-tramite.tarjeta>

            @if ($registradas)
                <x-tramite.tarjeta titulo="Solicitudes por tipo de constancia" :sub="count($porTipo) > 1 ? 'De la más pedida a la menos pedida.' : null" cuerpo="pt-4" class="mb-6 mb-xl-8">
                    <div class="table-responsive">
                        <table class="table table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras" aria-label="Solicitudes por tipo de constancia">
                            <thead>
                                <tr><th class="min-w-125px">Constancia</th><th>Registradas</th><th>Entregadas</th><th>En trámite</th><th>Anuladas</th><th>Recaudado</th><th>Atención</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($porTipo as $fila)
                                    <tr wire:key="tipo-{{ $fila['id'] }}">
                                        <td class="principal"><span class="tramite-punto {{ $tipos->get($fila['id'])?->serie }}"></span>{{ $tipos->get($fila['id'])?->corto ?? $fila['tipo'] }}</td>
                                        <td data-label="Registradas">{{ $cifra($fila['registradas']) }}</td>
                                        <td data-label="Entregadas">{{ $cifra($fila['entregadas']) }}</td>
                                        <td data-label="En trámite">{{ $cifra($fila['en_tramite']) }}</td>
                                        <td data-label="Anuladas">{{ $cifra($fila['anuladas']) }}</td>
                                        <td data-label="Recaudado">{{ Texto::soles($fila['recaudado']) }}</td>
                                        <td data-label="Atención">{{ $dias($fila['dias_atencion']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @if (count($porTipo) > 1)
                                <tfoot>
                                    <tr>
                                        <td class="principal">Total</td>
                                        <td data-label="Registradas">{{ $cifra($registradas) }}</td>
                                        <td data-label="Entregadas">{{ $cifra($resumen['entregadas']) }}</td>
                                        <td data-label="En trámite">{{ $cifra($resumen['en_tramite']) }}</td>
                                        <td data-label="Anuladas">{{ $cifra($resumen['anuladas']) }}</td>
                                        <td data-label="Recaudado">{{ Texto::soles($resumen['recaudado']) }}</td>
                                        <td data-label="Atención">{{ $dias($resumen['dias_atencion']) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    <p class="tramite-nota-pie">Atención: días promedio del registro a la constancia firmada, de las que ya se firmaron.</p>
                </x-tramite.tarjeta>

                <x-tramite.tarjeta titulo="Revisión por área" cuerpo="pt-4">
                    <div class="table-responsive">
                        <table class="table table-row-dashed fs-6 gy-3 mb-0 tramite-tabla tramite-cifras" aria-label="Revisión por área">
                            <thead>
                                <tr><th class="min-w-100px">Área</th><th>Revisiones</th><th>Conformes</th><th>Observaciones</th><th>Pendientes</th><th>Hasta la conformidad</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($porArea as $fila)
                                    <tr wire:key="area-{{ $loop->index }}">
                                        <td class="principal">{{ $fila['area'] }}</td>
                                        <td data-label="Revisiones">{{ $cifra($fila['revisiones']) }}</td>
                                        <td data-label="Conformes">{{ $cifra($fila['conformes']) }}</td>
                                        <td data-label="Observaciones">{{ $cifra($fila['observaciones']) }}</td>
                                        <td data-label="Pendientes">{{ $cifra($fila['pendientes']) }}</td>
                                        <td data-label="Hasta la conformidad">{{ $dias($fila['dias_conformidad']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="tramite-nota-pie">Observaciones: cuántas veces observó; un expediente puede observarse más de una vez. Hasta la conformidad: días promedio desde que Secretaría deriva el expediente, con lo que tardó el estudiante en corregir.</p>
                </x-tramite.tarjeta>
            @endif
        @endif
    </div>
</x-tramite.pagina>
