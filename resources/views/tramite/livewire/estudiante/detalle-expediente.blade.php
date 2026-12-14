@php
    use App\Enums\Tramite\EstadoExpediente;
    $estado = $expediente->estado;
    $queSigue = match ($estado) {
        EstadoExpediente::Registrado => 'Secretaría revisará que esté completa y la enviará a Coordinación Académica.',
        EstadoExpediente::RevisionAcademica => 'Coordinación Académica revisa tus documentos y tu situación académica. Si hay algo que corregir, te avisaremos por correo.',
        EstadoExpediente::Observado => 'Corrige lo observado para que vuelvan a revisarlo.',
        EstadoExpediente::RevisionPagos => 'Contabilidad revisa que no tengas deudas con la Escuela de Posgrado.',
        EstadoExpediente::ConDeuda => 'Paga el saldo pendiente y avísalo aquí para que Contabilidad vuelva a revisar tus pagos.',
        EstadoExpediente::EnInforme => 'Coordinación Académica prepara el informe para Dirección.',
        EstadoExpediente::PorEmitir => 'Todo en orden. Secretaría generará tu constancia.',
        EstadoExpediente::Emitido => 'Tu constancia está en firma del director.',
        EstadoExpediente::Listo => 'Recógela en Secretaría Académica de la Escuela de Posgrado.',
        EstadoExpediente::Entregado => "Trámite finalizado. Recibiste la constancia N° {$expediente->constancia?->numero} el {$expediente->entregado_at?->format('d/m/Y')}.",
        EstadoExpediente::Anulado => "Este expediente fue anulado: {$expediente->motivo_anulacion} Tu pago quedó libre para una nueva solicitud. Si tienes dudas, comunícate con Secretaría Académica.",
    };
@endphp
<div>
    <x-tramite.expediente.cabecera :expediente="$expediente" />

    <div class="row g-5">
        <div class="col-xl-7">
            @can('subsanar', $expediente)
                <x-tramite.tarjeta titulo="Corrige tu solicitud" subtitulo="Reemplaza solo lo que te pidieron corregir"
                    class="border border-danger border-dashed">
                    <x-slot name="herramientas"><span class="badge badge-light-danger fw-bold">Observado</span></x-slot>

                    @foreach ($observaciones as $evaluacion)
                        <div class="d-flex gap-2 bg-light-danger rounded p-3 mb-4 text-gray-800">
                            <x-tramite.icon name="info-circle" class="fs-4 text-danger mt-1" />
                            <span><span class="fw-bold">{{ $evaluacion->area->nombre }}:</span> {{ $evaluacion->observacion }}</span>
                        </div>
                    @endforeach

                    @foreach ($requisitos as $requisito)
                        <div class="mb-4" wire:key="corregir-{{ $requisito->codigo }}">
                            <div class="fw-bold text-gray-900 mb-2">{{ $requisito->nombre }}
                                <span class="text-muted fw-semibold fs-7">(solo si lo reemplazas)</span></div>
                            <div class="d-flex align-items-center gap-2">
                                <div class="flex-grow-1 min-w-0">
                                    <x-tramite.archivo wire:model="archivos.{{ $requisito->codigo }}" :archivo="$archivos[$requisito->codigo] ?? null"
                                        :detalle="'PDF corregido de hasta ' . round(($requisito->tamano_max_kb ?: 5120) / 1024) . ' MB'" />
                                </div>
                                @if (isset($archivos[$requisito->codigo]))
                                    <button type="button" wire:click="quitarArchivo('{{ $requisito->codigo }}')" wire:loading.attr="disabled" wire:target="quitarArchivo" title="Quitar"
                                        class="btn btn-icon btn-sm btn-light-danger flex-none">
                                        <x-tramite.icon name="trash" class="fs-4" />
                                    </button>
                                @endif
                            </div>
                            @error("archivos.{$requisito->codigo}")
                                <div class="invalid-feedback d-flex align-items-center gap-1">
                                    <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                                </div>
                            @enderror
                        </div>
                    @endforeach
                    @error('archivos')
                        <div class="text-danger fs-7 fw-semibold mb-4 d-flex align-items-center gap-1">
                            <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                        </div>
                    @enderror

                    <x-tramite.campo label="Comentario para el área" campo="comentario" class="fv-row mb-5">
                        <x-tramite.input tipo="textarea" wire:model.defer="comentario" rows="2" maxlength="500"
                            placeholder="Opcional: qué corregiste" />
                    </x-tramite.campo>

                    <x-tramite.boton wire:click="subsanar" icono="send" cargando="Enviando...">Enviar corrección</x-tramite.boton>
                </x-tramite.tarjeta>
            @endcan

            @can('avisarPago', $expediente)
                <x-tramite.tarjeta titulo="Tienes un saldo pendiente" subtitulo="Tu constancia sigue cuando lo regularices"
                    class="border border-danger border-dashed">
                    <x-slot name="herramientas"><x-tramite.estado :estado="$estado" /></x-slot>

                    <div class="d-flex gap-2 bg-light-danger rounded p-3 mb-5 text-gray-800">
                        <x-tramite.icon name="wallet" class="fs-4 text-danger mt-1" />
                        <span><span class="fw-bold">Contabilidad: S/ {{ number_format((float) $deuda?->monto_deuda, 2) }}.</span> {{ $deuda?->observacion }}</span>
                    </div>
                    <ol class="fs-6 text-gray-800 ps-5 mb-5 d-flex flex-column gap-1">
                        <li>Paga el saldo pendiente en el banco.</li>
                        <li>Registra el pago en <a href="{{ route('plataforma.pago') }}" class="fw-bold">Mis pagos</a> de la plataforma.</li>
                        <li>Cuando Contabilidad lo valide, avísale con el botón de abajo y volverá a revisar tus pagos.</li>
                    </ol>

                    <x-tramite.campo label="Comentario para Contabilidad" campo="comentario" class="fv-row mb-5">
                        <x-tramite.input tipo="textarea" wire:model.defer="comentario" rows="2" maxlength="500"
                            placeholder="Opcional: cuándo y cómo pagaste" />
                    </x-tramite.campo>

                    <x-tramite.boton wire:click="avisarPago" icono="paper-plane" color="danger" cargando="Enviando...">Ya pagué: avisar a Contabilidad</x-tramite.boton>
                </x-tramite.tarjeta>
            @endcan

            <x-tramite.expediente.evaluaciones :expediente="$expediente" />
            <x-tramite.expediente.documentos :expediente="$expediente" ruta="tramite.estudiante.documento" />
        </div>

        <div class="col-xl-5">
            <x-tramite.tarjeta titulo="Qué sigue">
                <x-slot name="herramientas"><x-tramite.estado :estado="$estado" /></x-slot>
                <p class="fs-6 text-gray-700 mb-0">{{ $queSigue }}</p>
            </x-tramite.tarjeta>
            <x-tramite.expediente.historial :expediente="$expediente" />
        </div>
    </div>
</div>
