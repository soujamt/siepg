<div>
    <p class="text-gray-600 fs-6 mb-6">Elige la constancia, indica tu pago y adjunta los requisitos.</p>

    @if ($tipos->isEmpty())
        <div class="card card-flush">
            <div class="card-body">
                <x-tramite.vacio icono="information">Por ahora no hay constancias disponibles para pedir en línea.</x-tramite.vacio>
            </div>
        </div>
    @elseif ($admitidos->isEmpty())
        <div class="card card-flush">
            <div class="card-body">
                <x-tramite.vacio icono="information">Las constancias se piden desde que eres admitido en un programa de la Escuela de Posgrado.</x-tramite.vacio>
            </div>
        </div>
    @else
        <h3 class="fs-5 fw-bold text-gray-900 mb-4">Tipo de constancia</h3>
        <div class="row g-4 mb-8">
            @foreach ($tipos as $opcion)
                @php($elegido = $opcion->id_tramite_tipo === $idTipo)
                <div class="col-sm-6 col-xxl-3" wire:key="tipo-{{ $opcion->id_tramite_tipo }}">
                    <button type="button" wire:click="elegirTipo({{ $opcion->id_tramite_tipo }})" aria-pressed="{{ $elegido ? 'true' : 'false' }}"
                        class="btn btn-outline btn-outline-dashed btn-active-light-primary tramite-tipo d-flex flex-column align-items-start text-start w-100 p-5 {{ $elegido ? 'active' : '' }}">
                        <span class="d-flex align-items-center gap-2 fs-6 fw-bold text-gray-900">
                            <x-tramite.icon :name="$elegido ? 'check-circle' : 'document'" class="fs-3 {{ $elegido ? 'text-primary' : 'text-gray-500' }}" />
                            {{ $opcion->nombre }}
                        </span>
                        <span class="fs-2 fw-bold text-gray-900 my-2">S/ {{ number_format($opcion->costo, 2) }}</span>
                        <span class="text-muted fs-7 fw-semibold">Revisa: {{ $opcion->areas->pluck('nombre')->join(', ', ' y ') }}</span>
                        <span class="text-muted fs-7 fw-semibold">
                            {{ $opcion->requisitos->count() === 1 ? '1 documento' : $opcion->requisitos->count() . ' documentos' }} y el pago
                        </span>
                    </button>
                </div>
            @endforeach
        </div>

        <x-tramite.tarjeta titulo="Requisitos" subtitulo="Todo se guarda en privado: solo lo ven tú, Secretaría y las áreas que evalúan">
            @if ($admitidos->count() > 1)
                <div class="row g-3 align-items-center py-5 border-bottom border-gray-200 border-bottom-dashed">
                    <div class="col-md-5">
                        <div class="fw-bold text-gray-900 required">Programa</div>
                        <div class="text-muted fs-7">La constancia se emite para este programa.</div>
                    </div>
                    <div class="col-md-7">
                        <x-tramite.select wire:model.defer="idAdmitido" placeholder="Elige el programa">
                            @foreach ($admitidos as $admitido)
                                <option value="{{ $admitido->id_admitido }}">
                                    {{ \App\Models\Tramite\Expediente::formatearPrograma($admitido->programa_proceso?->programa_plan?->programa) }}
                                    · código {{ $admitido->admitido_codigo }}
                                </option>
                            @endforeach
                        </x-tramite.select>
                    </div>
                </div>
            @endif

            <div class="row g-3 align-items-center py-5 border-bottom border-gray-200 border-bottom-dashed">
                <div class="col-md-5">
                    <div class="fw-bold text-gray-900 required">Pago registrado</div>
                    <div class="text-muted fs-7">Elige un pago que Contabilidad ya validó en SIEPG. No hace falta volver a subir el voucher.</div>
                </div>
                <div class="col-md-7">
                    @if ($pagos->isEmpty())
                        <div class="d-flex align-items-start gap-2 bg-light-warning rounded p-4 text-gray-800">
                            <x-tramite.icon name="information" class="fs-3 text-warning mt-1" />
                            <span>
                                No tienes un pago sin usar para esta constancia. Registra en
                                <a href="{{ route('plataforma.pago') }}" class="fw-bold">Mis pagos</a> tu voucher de
                                S/ {{ number_format($tipo->costo, 2) }} por «{{ $tipo->conceptoPago->concepto_pago }}»
                                y, cuando Contabilidad lo valide, vuelve aquí.
                            </span>
                        </div>
                    @else
                        <x-tramite.select wire:model.defer="idPago" wire:key="pagos-{{ $idTipo }}" placeholder="Elige el pago">
                            @foreach ($pagos as $pago)
                                <option value="{{ $pago->id_pago }}">
                                    Operación {{ $pago->pago_operacion }} · S/ {{ number_format((float) $pago->pago_monto, 2) }} ·
                                    {{ \Illuminate\Support\Carbon::parse($pago->pago_fecha)->format('d/m/Y') }}
                                </option>
                            @endforeach
                        </x-tramite.select>
                    @endif
                    @error('idPago')
                        <div class="invalid-feedback d-flex align-items-center gap-1">
                            <x-tramite.icon name="information" class="fs-6" />{{ $message }}
                        </div>
                    @enderror
                </div>
            </div>

            @foreach ($requisitos as $requisito)
                <div class="row g-3 align-items-center py-5 border-bottom border-gray-200 border-bottom-dashed"
                    wire:key="requisito-{{ $idTipo }}-{{ $requisito->codigo }}">
                    <div class="col-md-5">
                        <div class="fw-bold text-gray-900 required">{{ $requisito->nombre }}</div>
                        @if ($requisito->descripcion)
                            <div class="text-muted fs-7">{{ $requisito->descripcion }}</div>
                        @endif
                    </div>
                    <div class="col-md-7">
                        <x-tramite.archivo wire:model="archivos.{{ $requisito->codigo }}" :archivo="$archivos[$requisito->codigo] ?? null"
                            :detalle="'PDF de hasta ' . round(($requisito->tamano_max_kb ?: 5120) / 1024) . ' MB'" />
                        @error("archivos.{$requisito->codigo}")
                            <div class="invalid-feedback d-flex align-items-center gap-1">
                                <x-tramite.icon name="information" class="fs-6" />{{ $message }}
                            </div>
                        @enderror
                    </div>
                </div>
            @endforeach

            <div class="row g-3 pt-5">
                <div class="col-md-5">
                    <div class="fw-bold text-gray-900">Comentario</div>
                    <div class="text-muted fs-7">Opcional: para qué la necesitas o algo que Secretaría deba saber.</div>
                </div>
                <div class="col-md-7">
                    <x-tramite.input tipo="textarea" wire:model.defer="comentario" rows="2" maxlength="500" />
                    @error('comentario')
                        <div class="invalid-feedback d-flex">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </x-tramite.tarjeta>

        <div class="card card-flush">
            <div class="card-body d-flex flex-wrap align-items-center gap-5 py-6">
                <div>
                    <div class="text-gray-500 fs-7 fw-semibold">Costo del trámite</div>
                    <div class="fs-2hx fw-bold text-gray-900 lh-1 text-nowrap">S/ {{ number_format($tipo->costo, 2) }}</div>
                </div>
                <div class="flex-grow-1">
                    @if ($faltan->isNotEmpty())
                        <span class="text-gray-600">Falta adjuntar: {{ $faltan->join(', ', ' y ') }}.</span>
                    @elseif ($pagos->isEmpty())
                        <span class="text-danger fw-semibold">Falta el pago de esta constancia.</span>
                    @else
                        <span class="text-gray-700">Todo listo. Al enviar se genera tu número de expediente.</span>
                    @endif
                </div>
                <x-tramite.boton wire:click="enviar" icono="paper-plane" cargando="Enviando...">Enviar solicitud</x-tramite.boton>
            </div>
        </div>
    @endif
</div>
