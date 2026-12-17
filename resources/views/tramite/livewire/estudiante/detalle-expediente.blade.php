{{--
    Expediente visto por el estudiante: la cabecera con la ruta, "Ahora" (qué pasa y si debe hacer algo, con el
    formulario para corregir o avisar que pagó), y debajo su solicitud, sus documentos y el historial.
    Los textos de cada estado están en App\Services\Tramite\AhoraEstudiante.
--}}
@php
    use App\Enums\Tramite\EstadoExpediente;
    use Illuminate\Support\Carbon;
    $estado = $expediente->estado;
    $pago = $expediente->pago;
    $areaObservo = $observaciones->first()?->area?->nombre ?? 'el área';
    // Coordinación le pidió documentos de su carpeta de ingreso: los trae en físico y responde con un comentario
    $pidioEnFisico = $observaciones->contains(fn ($e) => str_contains((string) $e->observacion, \App\Services\Tramite\CarpetaDeIngreso::AVISO));
@endphp
<div>
    <x-tramite.expediente.cabecera :expediente="$expediente" />

    <x-tramite.ahora :etiqueta="$ahora->etiqueta" :titulo="$ahora->titulo" :tono="$ahora->tono" :icono="$ahora->icono" wire:key="ahora-{{ $estado->value }}">
        @if ($estado === EstadoExpediente::ConDeuda && $deuda?->observacion)
            <p class="tramite-ahora-texto">{{ Str::finish(rtrim($deuda->observacion), '.') }} {{ $ahora->texto }}</p>
        @else
            <p class="tramite-ahora-texto">{{ $ahora->texto }}</p>
        @endif

        @if ($estado === EstadoExpediente::Observado)
            @foreach ($observaciones as $evaluacion)
                <div class="tramite-cita">
                    <span class="tramite-saltos">«{{ $evaluacion->observacion }}»</span>
                    <div class="fs-7 tramite-sub mt-2">{{ $evaluacion->area?->nombre }} · {{ $evaluacion->evaluado_at?->format('d/m/Y H:i') }}</div>
                </div>
            @endforeach
        @elseif ($estado === EstadoExpediente::Anulado && $expediente->motivo_anulacion)
            <div class="tramite-cita">
                «{{ $expediente->motivo_anulacion }}»
                <div class="fs-7 tramite-sub mt-2">Secretaría Académica · {{ $expediente->anulado_at?->format('d/m/Y H:i') }}</div>
            </div>
        @elseif ($estado === EstadoExpediente::Listo && $expediente->constancia)
            <div class="mt-4"><span class="tramite-chip {{ $expediente->tipo->tono }} fs-6"><x-tramite.icon name="certification" />Constancia N° {{ $expediente->constancia->numero }}</span></div>
        @elseif ($estado === EstadoExpediente::ConDeuda)
            <div class="tramite-cita">
                <div class="fs-6 fw-bold text-gray-900 mb-2">Qué hacer</div>
                <ol class="mb-0 ps-5 d-flex flex-column gap-1">
                    <li>Paga el saldo pendiente en el banco.</li>
                    <li>Registra el pago en <a href="{{ route('plataforma.pago') }}" class="fw-bold">Mis pagos</a> de la plataforma.</li>
                    <li>Cuando Contabilidad lo valide, avísale con el botón de abajo y volverá a revisar tus pagos.</li>
                </ol>
                <div class="fs-7 tramite-sub mt-3">¿Ya pagaste y no figura? Envía tu comprobante a Contabilidad de la Escuela de Posgrado.</div>
            </div>
        @endif

        @can('subsanar', $expediente)
            <div class="tramite-formulario">
                <div class="fs-5 fw-bold text-gray-900 mb-1">{{ $pidioEnFisico ? 'Responde la observación' : 'Sube el documento corregido' }}</div>
                <div class="fs-7 tramite-sub mb-4">
                    @if ($pidioEnFisico)
                        Cuando entregues los documentos en físico, avísalo en el comentario. Sube un archivo solo si también te pidieron corregirlo.
                    @else
                        Solo lo que te pidieron corregir. Lo demás de tu solicitud se mantiene.
                    @endif
                </div>

                @foreach ($requisitos as $requisito)
                    <div class="mb-4" wire:key="corregir-{{ $requisito->codigo }}">
                        <div class="fw-bold text-gray-900 mb-2">{{ $requisito->nombre }}
                            <span class="tramite-sub fw-semibold fs-7">(solo si lo reemplazas)</span></div>
                        <div class="d-flex align-items-center gap-2">
                            <div class="flex-grow-1 min-w-0">
                                <x-tramite.archivo wire:model="archivos.{{ $requisito->codigo }}" :archivo="$archivos[$requisito->codigo] ?? null"
                                    :detalle="'PDF corregido de hasta ' . round(($requisito->tamano_max_kb ?: 5120) / 1024) . ' MB'" />
                            </div>
                            @if (isset($archivos[$requisito->codigo]))
                                <button type="button" wire:click="quitarArchivo('{{ $requisito->codigo }}')" wire:loading.attr="disabled" wire:target="quitarArchivo"
                                    title="Quitar" aria-label="Quitar {{ mb_strtolower($requisito->nombre) }}" class="btn btn-icon btn-sm btn-light-danger flex-none">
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

                <label class="form-label" for="subsanar-comentario">Comentario para {{ $areaObservo }}
                    @unless ($pidioEnFisico)<span class="tramite-sub fw-semibold">(opcional)</span>@endunless</label>
                <x-tramite.input tipo="textarea" id="subsanar-comentario" wire:model.defer="comentario" rows="2" maxlength="500" placeholder="{{ $pidioEnFisico ? 'Ej.: entregué los documentos el lunes en la Escuela' : 'Qué corregiste' }}" />
                @error('comentario')
                    <div class="invalid-feedback d-flex">{{ $message }}</div>
                @enderror

                <div class="tramite-formulario-botones mt-5">
                    <x-tramite.boton icono="paper-plane" target="subsanar" cargando="Enviando..." x-data="{}"
                        x-on:click="$confirmar({ titulo: {{ Js::from($pidioEnFisico ? '¿Enviar tu respuesta?' : '¿Enviar la corrección?') }}, texto: {{ Js::from($areaObservo . ($pidioEnFisico ? ' revisará tu respuesta.' : ' revisará el documento corregido.')) }}, confirmar: 'Sí, enviar', icono: 'question' }).then(ok => ok && $wire.subsanar())">
                        {{ $pidioEnFisico ? 'Enviar respuesta' : 'Enviar corrección' }}</x-tramite.boton>
                </div>
            </div>
        @endcan

        @can('avisarPago', $expediente)
            <div class="tramite-formulario">
                <label class="form-label" for="pago-comentario">Comentario para Contabilidad <span class="tramite-sub fw-semibold">(opcional)</span></label>
                <x-tramite.input tipo="textarea" id="pago-comentario" wire:model.defer="comentario" rows="2" maxlength="500" placeholder="Cuándo y cómo pagaste" />
                @error('comentario')
                    <div class="invalid-feedback d-flex">{{ $message }}</div>
                @enderror
                <div class="d-flex flex-wrap gap-3 mt-5">
                    <a href="{{ route('plataforma.pago') }}" class="btn btn-danger fw-semibold d-inline-flex align-items-center gap-2"><x-tramite.icon name="wallet" />Ir a Mis pagos</a>
                    <x-tramite.boton color="light-danger" icono="paper-plane" target="avisarPago" cargando="Enviando..." x-data="{}"
                        x-on:click="$confirmar({ titulo: '¿Avisar a Contabilidad?', texto: 'Volverá a revisar tus pagos. Hazlo cuando tu pago ya figure validado en Mis pagos.', confirmar: 'Sí, avisar', icono: 'question' }).then(ok => ok && $wire.avisarPago())">
                        Ya pagué: avisar a Contabilidad</x-tramite.boton>
                </div>
            </div>
        @endcan
    </x-tramite.ahora>

    <div class="row g-5">
        <div class="col-lg-7">
            <x-tramite.tarjeta titulo="Tu solicitud" icono="file-detail" tono="tono-azul">
                <dl class="tramite-datos">
                    <dt>Pago</dt>
                    <dd>
                        Operación {{ $pago->pago_operacion }} · S/ {{ number_format((float) $pago->pago_monto, 2) }}
                        <div class="tramite-sub fs-7 fw-semibold">Pagado el {{ Carbon::parse($pago->pago_fecha)->format('d/m/Y') }} · validado por Contabilidad</div>
                    </dd>
                    <dt>Programa</dt>
                    <dd>{{ $expediente->nombrePrograma() }}</dd>
                    @if ($expediente->finalidad)
                        <dt>Para el trámite de</dt>
                        <dd>{{ $expediente->finalidad }}</dd>
                    @endif
                    @if ($expediente->comentario)
                        <dt>Comentario</dt>
                        <dd>{{ $expediente->comentario }}</dd>
                    @endif
                </dl>
            </x-tramite.tarjeta>
            <x-tramite.expediente.documentos :expediente="$expediente" ruta="tramite.estudiante.documento" titulo="Tus documentos"
                subtitulo="Los requisitos que adjuntaste · guardados en privado" />
        </div>
        <div class="col-lg-5">
            <x-tramite.expediente.historial :expediente="$expediente" />
        </div>
    </div>
</div>
