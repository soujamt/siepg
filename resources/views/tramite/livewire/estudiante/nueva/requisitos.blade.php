{{--
    Paso 2 de la solicitud: el programa, si lleva más de uno o la necesita de otro que llevó antes; el pago con el que la paga; y un PDF
    por requisito.
    Usa $tipo, $programas, $estudios, $programa, $eligePrograma, $deLaEscuela, $repetido, $pagos, $pago, $requisitos, $cuenta, $archivos y
    $problemas.
--}}
@php
    use App\Http\Livewire\Tramite\Estudiante\NuevaSolicitud;
    use App\Services\Tramite\AlmacenDocumentos;
    use App\Services\Tramite\ProgramasDeLaEscuela;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $listos = count(array_filter($cuenta['partes']));
    $hasta = AlmacenDocumentos::tamanoLegible((int) $requisitos->max(fn ($requisito) => $requisito->maximoEnBytes()));
    $desde = fn ($uno) => implode(' · ', array_filter([
        $uno->codigo() ? "Código {$uno->codigo()}" : 'Secretaría completará tu código',
        $uno->ingreso() ? "desde {$uno->ingreso()}" : ($uno->declarado ? 'desde antes de ' . ProgramasDeLaEscuela::DESDE : null),
        (int) $uno->admitido?->admitido_estado === 2 ? 'con retiro' : null,
    ]));
    // «tu Maestría en Educación», sin la mención, que alarga la frase
    $suPrograma = $estudios?->programa ? 'tu ' . Str::before($estudios->nombre(), ', mención') : null;
    $agrega = $programa === NuevaSolicitud::OTRO;
    $operacion = fn ($uno) => "Operación {$uno->pago_operacion} · " . Texto::soles($uno->pago_monto);
    $pagada = fn ($uno) => 'Pagada el ' . Carbon::parse($uno->pago_fecha)->format('d/m/Y') . ' · validada por Contabilidad';
@endphp
<h2 class="fs-1 fw-bold text-gray-900 mb-2" id="paso-titulo">{{ $eligePrograma ? 'Tu programa, tu pago y tus documentos' : 'Tu pago y tus documentos' }}</h2>
<p class="fs-5 text-muted mb-6">Lo que pide la {{ mb_strtolower($tipo->nombre) }}{{ $eligePrograma || ! $suPrograma ? '' : ' de ' . $suPrograma }}.
    @unless ($eligePrograma)
        <a href="#programa-titulo" class="tramite-enlace text-nowrap" wire:click.prevent="deOtroPrograma">¿Es de otro programa?</a>
    @endunless
</p>
<div class="tramite-cuenta mb-8" role="status">
    <div class="tramite-segmentos" aria-hidden="true">@foreach ($cuenta['partes'] as $parte)<span class="{{ $parte ? 'hecho' : '' }}"></span>@endforeach</div>
    <span><b>{{ $listos }} de {{ count($cuenta['partes']) }} listos</b>
        @if ($cuenta['falta'] !== '')
            <span x-data x-show="! $store.subidas.hay" wire:key="cuenta-falta">· {{ $cuenta['falta'] }}</span>
        @endif
        <span x-data x-show="$store.subidas.hay" x-text="'· ' + $store.subidas.cuenta" style="display: none" wire:key="cuenta-sube"></span></span>
</div>

@if ($eligePrograma)
    <h3 class="fs-3 fw-bold text-gray-900 mb-1" id="programa-titulo" tabindex="-1">¿De qué programa?</h3>
    <p class="fs-6 text-muted mb-4">{{ $programas->isEmpty() ? 'El que llevaste en la Escuela de Posgrado. Lo agregas una vez y queda en tu cuenta.' : 'La constancia sale con el que elijas.' }}</p>
    @if ($programas->isNotEmpty())
        <div class="tramite-elegir" role="radiogroup" aria-labelledby="programa-titulo">
            @foreach ($programas as $uno)
                <x-tramite.casilla type="radio" borde name="programa" value="{{ $uno->clave() }}" wire:model="programa" :dato="$desde($uno)" wire:key="programa-{{ $uno->clave() }}">{{ $uno->nombre() }}</x-tramite.casilla>
            @endforeach
            <x-tramite.casilla type="radio" borde name="programa" value="{{ NuevaSolicitud::OTRO }}" wire:model="programa" dato="Lo agregas una vez y queda en tu cuenta" wire:key="programa-otro">Otro que llevé antes</x-tramite.casilla>
        </div>
    @endif
    @if ($agrega)
        <div class="tramite-recuadro suave {{ $programas->isEmpty() ? '' : 'mt-4' }}" data-otro-programa wire:key="cual-otro-programa"><div class="row g-5">
            <div class="col-sm-6">
                <label class="form-label fs-6 fw-semibold text-gray-900" for="otro-programa">Programa</label>
                <x-tramite.select id="otro-programa" wire:model="otro.programa" vacio="Elige el tuyo" :class="$repetido ? 'is-invalid' : ''"
                    :aria-invalid="$repetido ? 'true' : null" :aria-describedby="$repetido ? 'otro-programa-error' : null">
                    @foreach ($deLaEscuela as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </x-tramite.select>
                @if ($repetido)
                    <div class="invalid-feedback d-block" id="otro-programa-error">Ese ya está en tu cuenta: elígelo arriba.</div>
                @endif
            </div>
            <div class="col-sm-6">
                <label class="form-label fs-6 fw-semibold text-gray-900" for="otro-ingreso">Año en que ingresaste</label>
                <x-tramite.select id="otro-ingreso" wire:model="otro.ingreso" vacio="Elige el año">
                    @foreach (ProgramasDeLaEscuela::ingresos() as $valor => $texto)
                        <option value="{{ $valor }}">{{ $texto }}</option>
                    @endforeach
                </x-tramite.select>
            </div>
            <div class="col-12">
                <label class="form-label fs-6 fw-semibold text-gray-900" for="otro-codigo">Tu código <span class="text-muted fw-normal">(opcional)</span></label>
                <x-tramite.input id="otro-codigo" campo="otro.codigo" wire:model.defer="otro.codigo" maxlength="15" autocomplete="off" aria-describedby="otro-codigo-ayuda" />
                <x-tramite.error campo="otro.codigo" />
                <div class="form-text" id="otro-codigo-ayuda">Está en el récord de ese programa. Si no lo tienes a la mano, Secretaría lo completa.</div>
            </div>
        </div></div>
    @endif
@endif

@if ($pagos->count() > 1)
    <h3 @class(['fs-3 fw-bold text-gray-900 mb-1', 'mt-9' => $eligePrograma]) id="pago-titulo">¿Con qué pago?</h3>
    <p class="fs-6 text-muted mb-4">Tienes {{ Texto::numero($pagos->count()) }} de «{{ $tipo->nombreDelConcepto() }}» sin usar. {{ $pagos->count() === 2 ? 'El otro te queda' : 'Los otros te quedan' }} para la próxima.</p>
    <div class="tramite-elegir" role="radiogroup" aria-labelledby="pago-titulo">
        @foreach ($pagos as $uno)
            <x-tramite.casilla type="radio" borde name="pago" value="{{ $uno->id_pago }}" wire:model="idPago" :dato="$pagada($uno)" wire:key="pago-{{ $uno->id_pago }}">{{ $operacion($uno) }}</x-tramite.casilla>
        @endforeach
    </div>
    <p class="fs-7 text-muted mt-3 mb-0">¿No ves tu pago? Regístralo en <a href="{{ route('plataforma.pago') }}" class="fw-semibold">Mis pagos</a> y espera a que Contabilidad lo valide.</p>
@else
    <h3 @class(['fs-3 fw-bold text-gray-900 mb-1', 'mt-9' => $eligePrograma])>Tu pago</h3>
    <p class="fs-6 text-muted mb-4">Usas un pago que ya registraste en <a href="{{ route('plataforma.pago') }}" class="fw-semibold">Mis pagos</a> y que Contabilidad validó.</p>
    <div class="tramite-doc listo">
        <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="credit-card" /></span>
        <div class="tramite-doc-cuerpo">
            <div class="tramite-doc-titulo">{{ $operacion($pago) }}<x-tramite.badge tono="success" icono="check" class="fw-semibold">Listo</x-tramite.badge></div>
            <div class="tramite-doc-texto">{{ $pagada($pago) }}</div>
        </div>
    </div>
@endif

@if ($requisitos->isNotEmpty())
    <h3 class="fs-3 fw-bold text-gray-900 mb-1 mt-9">Tus documentos</h3>
    <p class="fs-6 text-muted mb-4">En PDF, de hasta {{ $hasta }}{{ $requisitos->count() > 1 ? ' cada uno. Solo los ven' : '. Solo lo ven' }} las oficinas que revisan tu solicitud.</p>
    <div class="d-flex flex-column gap-3">
        @foreach ($requisitos as $requisito)
            {{-- Con varios programas se confunde de récord; y el de uno que agregó no está en SIEPG --}}
            <x-tramite.archivo :requisito="$requisito" :archivo="$archivos[$requisito->codigo] ?? null" :problema="$problemas[$requisito->codigo] ?? null"
                :ayuda="$requisito->codigo === 'record' && $suPrograma && ($eligePrograma || $estudios->declarado) ? 'El de ' . $suPrograma . ', con firma y sello.' : null" />
        @endforeach
    </div>
@endif
