{{--
    Tabla de expedientes del inicio y las bandejas (una <x-tramite.expediente.fila> por expediente).
    espera: título de la cuarta columna ("En espera" o, si hay terminados, "Espera / cierre").
    Uso: <x-tramite.expediente.tabla :expedientes="$expedientes" desde="recepcion" />
--}}
@props(['expedientes', 'desde', 'espera' => 'En espera'])
<div class="table-responsive">
    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla">
        <thead>
            <tr class="text-start text-gray-700 fw-bold fs-7 text-uppercase gs-0">
                <th class="min-w-125px">Expediente</th>
                <th>Constancia</th>
                <th class="min-w-125px">Estado</th>
                <th class="text-nowrap" title="Días hábiles en el paso actual">{{ $espera }}</th>
                <th class="text-end"><span class="visually-hidden">Acción</span></th>
            </tr>
        </thead>
        <tbody class="fw-semibold text-gray-800">
            @foreach ($expedientes as $expediente)
                <x-tramite.expediente.fila :expediente="$expediente" :desde="$desde" wire:key="expediente-{{ $expediente->id_tramite_expediente }}" />
            @endforeach
        </tbody>
    </table>
</div>
