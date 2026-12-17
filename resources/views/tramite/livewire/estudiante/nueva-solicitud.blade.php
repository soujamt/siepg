{{--
    Asistente de la nueva solicitud: 1) la constancia; 2) el pago y los documentos; 3) revisar y enviar.
    Los pasos de arriba dicen dónde está; Atrás y Continuar van abajo.
--}}
@php
    use App\Models\Tramite\Expediente;
    use App\Services\Tramite\FlujoExpediente;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\Carbon;
    $pasos = [
        ['Constancia', $tipo && $paso > 1 ? $tipo->corto : 'Elige cuál necesitas'],
        ['Requisitos', 'Pago y documentos'],
        ['Revisar y enviar', 'Confirma tu solicitud'],
    ];
    $soles = fn ($monto) => 'S/ ' . number_format((float) $monto, 2);
    $fecha = fn ($pago) => Carbon::parse($pago->pago_fecha)->format('d/m/Y');
    $porcentaje = $total > 0 ? (int) round($listos / $total * 100) : 0;
    $numero = 0;
@endphp
<div>
    <div x-data="{}" x-on:tramite-arriba.window="window.scrollTo({ top: 0, behavior: 'smooth' })"></div>

    @if ($tipos->isEmpty())
        <div class="card card-flush">
            <div class="card-body">
                <x-tramite.vacio icono="info-circle">Por ahora no hay constancias disponibles para pedir en línea.</x-tramite.vacio>
            </div>
        </div>
    @elseif ($admitidos->isEmpty())
        <div class="card card-flush">
            <div class="card-body">
                <x-tramite.vacio icono="info-circle">Las constancias se piden desde que eres admitido en un programa de la Escuela de Posgrado.</x-tramite.vacio>
            </div>
        </div>
    @else
        <div class="card card-flush">
            <div class="card-body p-6 p-lg-12">
                <ol class="tramite-asistente mb-8" aria-label="Pasos de la solicitud">
                    @foreach ($pasos as $i => [$titulo, $sub])
                        @php($n = $i + 1)
                        <li class="{{ $n < $paso ? 'hecho' : ($n === $paso ? 'actual' : '') }}" @if ($n === $paso) aria-current="step" @endif>
                            <span class="tramite-asistente-num">
                                @if ($n < $paso)
                                    <x-tramite.icon name="check" /><span class="visually-hidden">Hecho:</span>
                                @else
                                    {{ $n }}
                                @endif
                            </span>
                            <span class="tramite-asistente-texto"><strong>Paso {{ $n }} · {{ $titulo }}</strong><small>{{ $sub }}</small></span>
                        </li>
                    @endforeach
                </ol>

                @if ($paso === 1)
                    <div wire:key="paso-1">
                        <h2 class="fs-1 fw-bold text-gray-900 mb-2">¿Qué constancia necesitas?</h2>
                        <p class="fs-5 tramite-sub mb-8">Elige una. Cada una dice cuánto cuesta y qué te vamos a pedir.</p>

                        <div class="row g-5" role="group" aria-label="Constancias">
                            @foreach ($tipos as $opcion)
                                <div class="col-md-6 col-xxl-3" wire:key="tipo-{{ $opcion->id_tramite_tipo }}">
                                    <x-tramite.tipo-opcion :tipo="$opcion" elegible :elegida="$opcion->id_tramite_tipo === $idTipo"
                                        wire:click="elegirTipo({{ $opcion->id_tramite_tipo }})" />
                                </div>
                            @endforeach
                        </div>
                        @error('idTipo')
                            <div class="text-danger fs-7 fw-semibold mt-4 d-flex align-items-center gap-1">
                                <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                            </div>
                        @enderror

                        @if ($tipo)
                            <x-tramite.ahora etiqueta="Lo que necesitarás" :titulo="'Para la ' . mb_strtolower($tipo->nombre)" :tono="$tipo->tono"
                                icono="clipboard-detail" class="mt-8 mb-0" wire:key="necesitas-{{ $tipo->id_tramite_tipo }}">
                                <ul class="list-unstyled d-flex flex-column gap-3 mt-4 mb-0">
                                    <li class="d-flex align-items-start gap-3">
                                        <span class="tramite-simbolo tramite-simbolo-sm tono-verde"><x-tramite.icon name="wallet-cards" /></span>
                                        <span class="fs-6 text-gray-900 pt-1 min-w-0">Un pago de <strong>{{ $soles($tipo->costo) }}</strong>
                                            por «{{ $tipo->conceptoPago?->concepto_pago }}», validado por Contabilidad.
                                            @if ($pagos->isNotEmpty())
                                                <span class="badge badge-light-success fw-bold fs-8 d-inline-flex align-items-center gap-1 ms-1">
                                                    <x-tramite.icon name="check" />{{ $pagos->count() === 1 ? 'Tienes 1 disponible' : "Tienes {$pagos->count()} disponibles" }}
                                                </span>
                                            @else
                                                <span class="badge badge-light-warning fw-bold fs-8 d-inline-flex align-items-center gap-1 ms-1">
                                                    <x-tramite.icon name="info-circle" />Aún no tienes uno validado
                                                </span>
                                            @endif
                                        </span>
                                    </li>
                                    @foreach ($requisitos as $requisito)
                                        <li class="d-flex align-items-start gap-3">
                                            <span class="tramite-simbolo tramite-simbolo-sm tono-rojo"><x-tramite.icon name="file-detail" /></span>
                                            <span class="fs-6 text-gray-900 pt-1 min-w-0"><strong>{{ $requisito->nombre }}</strong> en PDF. {{ $requisito->descripcion }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </x-tramite.ahora>
                        @endif

                        <div class="separator my-8"></div>
                        <div class="tramite-navegacion">
                            <a href="{{ route('tramite.estudiante.inicio') }}" class="btn btn-lg btn-light fw-semibold">Cancelar</a>
                            <x-tramite.boton icono="chevron-right" tamano="lg" wire:click="continuar" :disabled="! $tipo">Continuar</x-tramite.boton>
                        </div>
                    </div>
                @elseif ($paso === 2)
                    <div wire:key="paso-2">
                        <h2 class="fs-1 fw-bold text-gray-900 mb-2">Tu pago y tus documentos</h2>
                        <p class="fs-5 tramite-sub mb-6">Lo que pide la {{ mb_strtolower($tipo->nombre) }}. Marcamos en verde lo que ya está listo.</p>

                        <div class="d-flex flex-wrap align-items-center gap-4 mb-8 p-5 rounded-3 bg-light">
                            <div class="flex-grow-1 min-w-200px">
                                <div class="d-flex justify-content-between fs-6 fw-bold text-gray-900 mb-2">
                                    <span>{{ $listos }} de {{ $total }} listos</span><span class="tramite-sub">{{ $porcentaje }}%</span>
                                </div>
                                <div class="progress h-8px bg-gray-200">
                                    <div class="progress-bar {{ $listos === $total ? 'bg-success' : 'bg-primary' }}" role="progressbar" style="width: {{ $porcentaje }}%"
                                        aria-valuenow="{{ $listos }}" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-label="Requisitos listos"></div>
                                </div>
                            </div>
                            <span class="tramite-chip {{ $tipo->tono }}"><x-tramite.icon :name="$tipo->simbolo" />{{ $tipo->nombre }} · {{ $soles($tipo->costo) }}</span>
                        </div>

                        @if ($admitidos->count() > 1)
                            <h3 class="fs-3 fw-bold text-gray-900 mb-1">{{ ++$numero }}. Tu programa</h3>
                            <p class="fs-6 tramite-sub mb-4">La constancia se emite para este programa.</p>
                            <div class="mb-10">
                                <x-tramite.select wire:model.defer="idAdmitido" placeholder="Elige el programa">
                                    @foreach ($admitidos as $opcion)
                                        <option value="{{ $opcion->id_admitido }}">
                                            {{ Expediente::formatearPrograma($opcion->programa_proceso?->programa_plan?->programa) }} · código {{ $opcion->admitido_codigo }}
                                        </option>
                                    @endforeach
                                </x-tramite.select>
                                @error('idAdmitido')
                                    <div class="invalid-feedback d-flex">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif

                        <h3 class="fs-3 fw-bold text-gray-900 mb-1">{{ ++$numero }}. Tu pago</h3>
                        <p class="fs-6 tramite-sub mb-4">Solo aparecen los pagos de «{{ $tipo->conceptoPago?->concepto_pago }}» que Contabilidad ya validó y que no usaste en otra solicitud.</p>
                        @if ($pagos->isEmpty())
                            <div class="d-flex align-items-start gap-3 bg-light-warning rounded-3 p-5 text-gray-900">
                                <x-tramite.icon name="info-circle" class="fs-2 text-warning flex-none" />
                                <span class="fs-6">
                                    No tienes un pago sin usar para esta constancia. Registra en <a href="{{ route('plataforma.pago') }}" class="fw-bold">Mis pagos</a>
                                    tu voucher de {{ $soles($tipo->costo) }} por «{{ $tipo->conceptoPago?->concepto_pago }}» y, cuando Contabilidad lo valide, vuelve aquí.
                                </span>
                            </div>
                        @else
                            <div class="d-flex flex-column gap-3" role="group" aria-label="Pagos validados">
                                @foreach ($pagos as $opcion)
                                    @php($elegido = $opcion->id_pago === $idPago)
                                    <button type="button" class="tramite-opcion tono-azul" aria-pressed="{{ $elegido ? 'true' : 'false' }}"
                                        wire:click="elegirPago({{ $opcion->id_pago }})" wire:key="pago-{{ $opcion->id_pago }}">
                                        <span class="tramite-simbolo tono-verde"><x-tramite.icon name="wallet-cards" /></span>
                                        <span class="d-flex flex-column min-w-0 flex-grow-1">
                                            <span class="fs-5 fw-bold text-gray-900">Operación {{ $opcion->pago_operacion }} · {{ $soles($opcion->pago_monto) }}</span>
                                            <span class="fs-7 tramite-sub fw-semibold">Pagado el {{ $fecha($opcion) }} · validado por Contabilidad</span>
                                        </span>
                                        <span class="tramite-opcion-marca" aria-hidden="true"><x-tramite.icon name="check" /></span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="fs-7 tramite-sub mt-3">¿No ves tu pago? Regístralo en <a href="{{ route('plataforma.pago') }}" class="fw-bold">Mis pagos</a> y espera a que Contabilidad lo valide.</div>
                        @endif
                        @error('idPago')
                            <div class="text-danger fs-7 fw-semibold mt-2 d-flex align-items-center gap-1">
                                <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                            </div>
                        @enderror

                        <h3 class="fs-3 fw-bold text-gray-900 mb-1 mt-10">{{ ++$numero }}. Tus documentos</h3>
                        <p class="fs-6 tramite-sub mb-4">En PDF. Puedes tomarles foto y convertirlas a PDF desde el celular. Se guardan en privado.</p>
                        <div class="d-flex flex-column gap-4">
                            @foreach ($requisitos as $requisito)
                                @php($listo = isset($archivos[$requisito->codigo]))
                                @php($conError = $errors->has("archivos.{$requisito->codigo}"))
                                <div class="tramite-requisito {{ $listo && ! $conError ? 'listo' : '' }} {{ $conError ? 'con-error' : '' }}"
                                    wire:key="requisito-{{ $idTipo }}-{{ $requisito->codigo }}">
                                    <span class="tramite-simbolo tramite-simbolo-sm {{ $listo && ! $conError ? 'tono-verde' : 'tono-gris' }}">
                                        <x-tramite.icon :name="$listo && ! $conError ? 'check' : 'file-detail'" />
                                    </span>
                                    <div class="tramite-requisito-cuerpo">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fs-5 fw-bold text-gray-900">{{ $requisito->nombre }}</span>
                                            @if ($listo && ! $conError)
                                                <span class="badge badge-light-success fw-bold d-inline-flex align-items-center gap-1"><x-tramite.icon name="check" />Listo</span>
                                            @else
                                                <span class="badge badge-light-warning fw-bold d-inline-flex align-items-center gap-1"><x-tramite.icon name="clock" />Falta</span>
                                            @endif
                                        </div>
                                        @if ($requisito->descripcion)
                                            <div class="fs-6 tramite-sub">{{ $requisito->descripcion }}</div>
                                        @endif
                                        <x-tramite.archivo wire:model="archivos.{{ $requisito->codigo }}" :archivo="$archivos[$requisito->codigo] ?? null" grande
                                            :detalle="'PDF de hasta ' . round(($requisito->tamano_max_kb ?: 5120) / 1024) . ' MB'" />
                                        @error("archivos.{$requisito->codigo}")
                                            <div class="text-danger fs-7 fw-semibold mt-2 d-flex align-items-center gap-1">
                                                <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
                                            </div>
                                        @enderror
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @if ($listos === $total)
                            <x-tramite.ahora etiqueta="Todo listo" :titulo="'Tienes tu pago y ' . ($requisitos->count() === 1 ? 'tu documento' : 'tus ' . $requisitos->count() . ' documentos')"
                                tono="tono-verde" icono="check-circle" class="mt-8 mb-0">
                                <p class="tramite-ahora-texto">Continúa para revisar tu solicitud y enviarla.</p>
                            </x-tramite.ahora>
                        @endif

                        <div class="separator my-8"></div>
                        <div class="tramite-navegacion">
                            <x-tramite.boton color="light" icono="chevron-left" tamano="lg" wire:click="atras">Atrás</x-tramite.boton>
                            <x-tramite.boton icono="chevron-right" tamano="lg" wire:click="continuar" :disabled="$listos < $total">Continuar</x-tramite.boton>
                        </div>
                    </div>
                @else
                    <div wire:key="paso-3">
                        <h2 class="fs-1 fw-bold text-gray-900 mb-2">Revisa y envía</h2>
                        <p class="fs-5 tramite-sub mb-8">Mira que todo esté bien. Después de enviarla podrás seguir su avance en Mis trámites.</p>

                        <div class="row g-8">
                            <div class="col-lg-7">
                                <x-tramite.ahora etiqueta="Vas a pedir" :titulo="$tipo->nombre" :tono="$tipo->tono" :icono="$tipo->simbolo" class="mb-6">
                                    <p class="tramite-ahora-texto">Costo: {{ $soles($tipo->costo) }}, ya pagado.</p>
                                </x-tramite.ahora>
                                <dl class="tramite-datos">
                                    <dt>Pago</dt>
                                    <dd>
                                        Operación {{ $pago?->pago_operacion }} · {{ $soles($pago?->pago_monto) }}
                                        <div class="tramite-sub fs-7 fw-semibold">{{ $pago ? $fecha($pago) : '' }} · validado por Contabilidad</div>
                                    </dd>
                                    <dt>Documentos</dt>
                                    <dd>
                                        <div class="d-flex flex-column gap-1">
                                            @foreach ($requisitos as $requisito)
                                                <span class="d-inline-flex align-items-center gap-2 min-w-0">
                                                    <x-tramite.icon name="check" class="text-success flex-none" />
                                                    <span class="text-truncate">{{ $requisito->nombre }} · {{ $archivos[$requisito->codigo]?->getClientOriginalName() }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                    </dd>
                                </dl>

                                <div class="separator separator-dashed my-6"></div>
                                <h3 class="fs-5 fw-bold text-gray-900 mb-1">Tus datos <span class="tramite-sub fw-semibold fs-7">(vienen de SIEPG)</span></h3>
                                <p class="fs-7 tramite-sub mb-4">Así saldrán en tu constancia. Si algo está mal, corrígelo en
                                    <a href="{{ route('plataforma.perfil') }}" class="fw-bold">Mi perfil</a> antes de enviar.</p>
                                <dl class="tramite-datos">
                                    <dt>Nombre</dt>
                                    <dd>{{ Texto::titulo($persona->nombre_completo) }}</dd>
                                    <dt>Documento</dt>
                                    <dd>{{ $persona->numero_documento }}</dd>
                                    <dt>Código</dt>
                                    <dd>{{ $admitido?->admitido_codigo ?? '—' }}</dd>
                                    <dt>Programa</dt>
                                    <dd>{{ Expediente::formatearPrograma($admitido?->programa_proceso?->programa_plan?->programa) }}</dd>
                                    <dt>Correo</dt>
                                    <dd>{{ $persona->correo ?: '—' }}</dd>
                                    <dt>Celular</dt>
                                    <dd>{{ $persona->celular ?: '—' }}</dd>
                                </dl>

                                <div class="separator separator-dashed my-6"></div>
                                <label class="form-label fs-6 fw-bold text-gray-900" for="finalidad">¿Para qué trámite la necesitas?
                                    <span class="tramite-sub fw-semibold">(opcional)</span></label>
                                <x-tramite.input id="finalidad" wire:model.defer="finalidad" maxlength="{{ FlujoExpediente::LARGO_FINALIDAD }}"
                                    placeholder="Ej.: reingreso o retiro de maestría" aria-describedby="finalidad-ayuda" />
                                <div id="finalidad-ayuda" class="form-text">Si es para otro trámite de la Escuela, lo diremos en el informe para que sigas con él.</div>
                                @error('finalidad')
                                    <div class="invalid-feedback d-flex">{{ $message }}</div>
                                @enderror

                                <label class="form-label fs-6 fw-bold text-gray-900 mt-6" for="comentario">Comentario para Secretaría
                                    <span class="tramite-sub fw-semibold">(opcional)</span></label>
                                <x-tramite.input tipo="textarea" id="comentario" wire:model.defer="comentario" rows="2" maxlength="500"
                                    placeholder="Algo que Secretaría deba saber" />
                                @error('comentario')
                                    <div class="invalid-feedback d-flex">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-lg-5">
                                <h3 class="fs-4 fw-bold text-gray-900 mb-5">Qué pasa después</h3>
                                <ol class="tramite-despues">
                                    @foreach ([
                                        ['Secretaría Académica revisa y recibe tu solicitud', 'tono-azul'],
                                        ['Coordinación Académica revisa tus documentos', 'tono-morado'],
                                        ['Contabilidad verifica que no tengas deudas', 'tono-ambar'],
                                        ['Coordinación emite su informe', 'tono-morado'],
                                        ['Secretaría genera tu constancia y la lleva a firma', 'tono-azul'],
                                        ['La recoges en Secretaría Académica', 'tono-verde'],
                                    ] as [$texto, $tono])
                                        <li class="{{ $tono }}"><span class="tramite-despues-num">{{ $loop->iteration }}</span><span class="fs-6 text-gray-900">{{ $texto }}</span></li>
                                    @endforeach
                                </ol>
                                <div class="d-flex gap-3 mt-6 p-4 rounded-3 bg-light">
                                    <x-tramite.icon name="envelope" class="fs-2 text-primary flex-none" />
                                    <span class="fs-6 text-gray-800">Te escribiremos si hay algo que corregir y cuando tu constancia esté lista.</span>
                                </div>
                            </div>
                        </div>

                        <div class="separator my-8"></div>
                        <div class="tramite-navegacion">
                            <x-tramite.boton color="light" icono="chevron-left" tamano="lg" wire:click="atras">Atrás</x-tramite.boton>
                            <x-tramite.boton icono="paper-plane" tamano="lg" target="enviar" cargando="Enviando..." x-data="{}"
                                x-on:click="$confirmar({ titulo: '¿Enviar tu solicitud?', texto: 'Se enviará a Secretaría Académica con tu pago y tus documentos.', confirmar: 'Sí, enviar', icono: 'question' }).then(ok => ok && $wire.enviar())">
                                Enviar solicitud</x-tramite.boton>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
