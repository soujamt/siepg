{{-- Historial del expediente, del más reciente al primero. Uso: <x-tramite.expediente.historial :expediente="$expediente" /> --}}
@props(['expediente'])
@php($movimientos = $expediente->movimientos->sortByDesc('id_tramite_movimiento'))
<x-tramite.tarjeta titulo="Historial" :subtitulo="$movimientos->count() === 1 ? '1 movimiento' : $movimientos->count() . ' movimientos'">
    @foreach ($movimientos as $movimiento)
        <div class="tramite-historial-item">
            <span class="bullet bullet-dot bg-primary h-10px w-10px"></span>
            <div>
                <span class="fw-bold text-gray-800">{{ mb_convert_case(mb_strtolower($movimiento->actor), MB_CASE_TITLE) }}</span><span
                    class="text-gray-700">: {{ $movimiento->descripcion }}</span>
                <div class="text-muted fs-7">{{ $movimiento->created_at->format('d/m/Y H:i') }}</div>
            </div>
        </div>
    @endforeach
</x-tramite.tarjeta>
