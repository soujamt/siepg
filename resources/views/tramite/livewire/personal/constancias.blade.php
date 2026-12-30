{{--
    El libro de constancias emitidas (App\Http\Livewire\Tramite\Personal\Constancias): una fila por número, de la última a la primera.
    La pestaña, el año, el tipo y la búsqueda van en la dirección. «Exportar a Excel» descarga lo que se ve con esos filtros.
--}}
@php
    use App\Enums\Tramite\EstadoExpediente;
@endphp
<x-tramite.pagina titulo="Constancias emitidas" descripcion="Cada constancia con su número, de quién es y en qué está.">
    @unless ($primeraVez)
        <x-slot name="acciones">
            <x-tramite.boton color="light-primary" icono="file-spreadsheet" wire:click="exportar" cargando="Preparando…" class="text-nowrap">Exportar a Excel</x-tramite.boton>
        </x-slot>
        <x-slot name="banda">
            <x-tramite.pestanas :pestanas="$pestanas" :actual="$pestana" etiqueta="Constancias emitidas" />
        </x-slot>
    @endunless

    @if ($primeraVez)
        <x-tramite.mensaje icono="file-certificate" titulo="Todavía no hay constancias en {{ $anioElegido }}" :texto="$primera" />
    @else
        <div class="card">
            <div class="card-body pt-6 position-relative">
                <div class="tramite-capa-carga" wire:loading.delay.flex wire:target="pestana, anio, tipo, limpiar, gotoPage, nextPage, previousPage, porPagina" style="display: none;">
                    <span class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando…</span></span>
                </div>
                <div class="tramite-filtros mb-4">
                    <x-tramite.buscador wire:model.debounce.400ms="buscar" etiqueta="Buscar una constancia por su número, el DNI o el nombre" placeholder="Número, DNI o nombre" />
                    <x-tramite.select wire:model="tipo" vacio="Todas las constancias" class="tipo" aria-label="Tipo de constancia">
                        @foreach ($tipos as $una)
                            <option value="{{ $una->id_tramite_tipo }}">{{ $una->nombre }}</option>
                        @endforeach
                    </x-tramite.select>
                    <x-tramite.select wire:model="anio" class="anio" aria-label="Año">
                        @foreach ($anios as $opcion)
                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                        @endforeach
                    </x-tramite.select>
                </div>
                <div class="tramite-cola" id="tramite-cola" role="tabpanel" aria-labelledby="pestana-{{ $pestana }}" wire:key="cola-{{ $pestana }}">
                    @if ($constancias->isEmpty() && $filtrando)
                        <x-tramite.vacio titulo="Ninguna constancia coincide" texto="Prueba con el número, el DNI o un solo apellido." :icono="false">
                            <button type="button" class="btn btn-sm btn-light mt-4" wire:click="limpiar"><x-tramite.icon name="x" />Quitar los filtros</button>
                        </x-tramite.vacio>
                    @elseif ($constancias->isEmpty() && $nada)
                        <x-tramite.vacio :titulo="$nada" />
                    @elseif ($constancias->isEmpty())
                        <x-tramite.vacio titulo="Todavía no hay constancias en {{ $anioElegido }}" :texto="$primera" icono="file-certificate" />
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla ancha" aria-label="Constancias emitidas">
                                <thead>
                                    <tr class="text-start gs-0">
                                        <th class="min-w-100px">Constancia</th>
                                        <th class="min-w-150px">Estudiante</th>
                                        <th class="cede">Generada</th>
                                        <th>Situación</th>
                                        <th class="text-end"><span class="visually-hidden">Acción</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($constancias as $constancia)
                                        @php($expediente = $constancia->expediente)
                                        @php($anulada = $expediente->estado === EstadoExpediente::Anulado)
                                        @php($generada = $expediente->emitido_at ?? $constancia->created_at)
                                        @php([$dice, $cuando] = match ($expediente->estado) {
                                            EstadoExpediente::Listo => ['Firmada el', $expediente->firmado_at],
                                            EstadoExpediente::Entregado => ['El', $expediente->entregado_at],
                                            EstadoExpediente::Anulado => ['El', $expediente->anulado_at],
                                            default => ['Llevada el', $generada],
                                        })
                                        <tr wire:key="constancia-{{ $constancia->id_tramite_constancia }}">
                                            <td class="principal"><div @class(['codigo', 'tachado' => $anulada])>N° {{ $constancia->numero }}</div>
                                                <div class="text-gray-700 fs-7">{{ $expediente->tipo->corto }}</div></td>
                                            <td data-label="Estudiante"><div><div class="fw-semibold text-gray-900">{{ $expediente->nombreEstudiante() }}</div>
                                                <div class="text-muted fs-7 cifra"><span class="text-nowrap">{{ \App\Services\Tramite\Identidad::de($expediente->persona) }}</span><span class="opcional"> · {{ $expediente->nombrePrograma() }}</span></div></div></td>
                                            <td data-label="Generada" class="cifra text-gray-800 cede"><x-tramite.fecha :de="$generada" :hora="false" /></td>
                                            <td data-label="Situación"><div><x-tramite.estado :estado="$expediente->estado" :texto="$anulada ? 'Anulada' : null" />
                                                <div class="debajo siempre cifra">{{ $dice }} <x-tramite.fecha :de="$cuando" :hora="false" /></div></div></td>
                                            <td class="accion text-end"><div class="tramite-acciones">
                                                @can('imprimir', $constancia)
                                                    <x-tramite.enlace :href="route('tramite.personal.constancia.pdf', $constancia)" target="_blank" rel="noopener" tamano="sm" icono="printer"
                                                        aria-label="Imprimir la constancia N° {{ $constancia->numero }}">Imprimir</x-tramite.enlace>
                                                @endcan
                                                <a href="{{ route('tramite.personal.expediente', [$expediente, 'desde' => 'constancias']) }}" class="btn btn-sm btn-icon btn-light"
                                                    title="Ver el expediente" aria-label="Ver el expediente {{ $expediente->codigo }}"><x-tramite.icon name="folder" /></a>
                                            </div></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <x-tramite.paginacion :paginador="$constancias" nombre="constancias" />
                    @endif
                </div>
                <p class="tramite-nota-pie">La numeración es una sola por año para todas las constancias; la sigla dice de qué tipo es: {{ $siglas }}.</p>
            </div>
        </div>
    @endif
</x-tramite.pagina>
