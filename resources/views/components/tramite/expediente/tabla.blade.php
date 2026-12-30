{{--
    Los expedientes de una bandeja: quién lo pidió, qué constancia, desde cuándo y cuánto lleva o quién lo tiene, y el botón que
    lo abre con lo que toca hacer.

    expedientes  con tipo, persona, Estudios::USA, ultimoMovimiento y espera_desde (scopeConEspera)
    nombre       el de la pestaña, para el lector de pantalla
    columnas     títulos de las dos últimas: «Llegó» y «En espera», o «Lo tiene» en los que siguen en otra oficina
    fecha        función que da la fecha de la penúltima
    hacer        lo que dice el botón: «Revisar», «Emitir»… o «Ver», si no toca nada (va en gris)
--}}
@props(['expedientes', 'desde', 'nombre', 'columnas' => ['Llegó', 'En espera'], 'fecha', 'hacer' => 'Ver'])
<div class="table-responsive">
    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla" aria-label="{{ $nombre }}">
        <thead>
            <tr class="text-start gs-0">
                <th class="min-w-200px">Expediente</th>
                <th>Constancia</th>
                <th class="opcional">{{ $columnas[0] }}</th>
                <th class="text-nowrap">{{ $columnas[1] }}</th>
                <th class="text-end"><span class="visually-hidden">Acción</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($expedientes as $expediente)
                @php($url = route('tramite.personal.expediente', [$expediente, 'desde' => $desde]))
                @php($nota = $hacer === 'Ver' ? null : $expediente->nota())
                <tr wire:key="expediente-{{ $expediente->id_tramite_expediente }}">
                    <x-tramite.expediente.quien :expediente="$expediente" :href="$url" />
                    <td data-label="Constancia" class="text-gray-800"><div>{{ $expediente->tipo->corto }}@if ($nota)<div class="text-muted fs-7">{{ $nota }}</div>@endif</div></td>
                    <td data-label="{{ $columnas[0] }}" class="text-gray-800 cifra text-nowrap opcional"><x-tramite.fecha :de="$fecha($expediente)" /></td>
                    <td data-label="{{ $columnas[1] }}" class="text-nowrap">
                        @if ($columnas[1] === 'Lo tiene')
                            <span class="text-gray-800">{{ $expediente->loTiene() }}</span>
                        @else
                            <x-tramite.espera :espera="$expediente->espera()" />
                        @endif
                    </td>
                    <td class="accion text-end"><x-tramite.enlace :href="$url" tamano="sm" :icono="$hacer === 'Ver' ? 'eye' : 'arrow-right'" :color="$hacer === 'Ver' ? 'light' : 'light-primary'"
                        aria-label="{{ $hacer }} {{ $expediente->codigo }}, de {{ $expediente->nombreEstudiante() }}">{{ $hacer }}</x-tramite.enlace></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
