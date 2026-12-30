{{--
    Paso 3 de la solicitud: todo lo que va a enviar, sus datos como saldrán en la constancia, y qué pasa después.
    Usa $tipo, $pago, $requisitos, $archivos, $persona y $estudios.
--}}
@php
    use App\Models\Tramite\Expediente;
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\FlujoExpediente;
    use App\Services\Tramite\Identidad;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\Carbon;

    $celular = preg_replace('/^(\d{3})(\d{3})(\d{3})$/', '$1 $2 $3', (string) $persona->celular);
    $despues = [
        'Secretaría Académica recibe tu solicitud',
        'Coordinación Académica revisa tus documentos',
        'Contabilidad verifica que no tengas deudas',
        'Coordinación hace su informe para Dirección',
        'Secretaría genera tu constancia y la lleva a firma',
        'La recoges en Secretaría Académica',
    ];
@endphp
<h2 class="fs-1 fw-bold text-gray-900 mb-2" id="paso-titulo">Revisa y envía</h2>
<p class="fs-5 text-muted mb-8">Mira que todo esté bien. Después de enviarla podrás seguir su avance en Mis trámites.</p>
<div class="row g-8">
    <div class="col-lg-7">
        <div class="tramite-recuadro suave mb-6 d-flex flex-wrap align-items-center gap-3 justify-content-between">
            <div><div class="text-muted fs-7 fw-semibold">Vas a pedir</div><div class="fs-4 fw-bold text-gray-900">{{ $tipo->nombre }}</div></div>
            <div class="text-sm-end"><div class="fs-4 fw-bold text-gray-900 cifra">{{ Texto::soles($pago->pago_monto) }}</div><div class="text-muted fs-7">ya pagado</div></div>
        </div>
        <dl class="tramite-dl">
            <dt>Pago</dt><dd class="cifra">Operación {{ $pago->pago_operacion }} · {{ Carbon::parse($pago->pago_fecha)->format('d/m/Y') }}</dd>
            @if ($requisitos->isNotEmpty())
                <dt>Documentos</dt><dd><div class="d-flex flex-column gap-1">
                    @foreach ($requisitos as $requisito)
                        <span class="text-break"><x-tramite.icon name="check" class="text-success me-1" />{{ $requisito->nombre }} · {{ $archivos[$requisito->codigo]?->getClientOriginalName() }}</span>
                    @endforeach
                </div></dd>
            @endif
        </dl>
        <div class="separator my-6"></div>
        <h3 class="fs-5 fw-bold text-gray-900 mb-1">Tus datos</h3>
        <p class="fs-7 text-muted mb-4">Así saldrán en tu constancia. Si algo está mal, escribe a <a href="mailto:{{ Contacto::MESA_DE_PARTES }}" class="fw-semibold">{{ Contacto::MESA_DE_PARTES }}</a> antes de enviar.
            Tu correo y tu celular los cambias en <a href="{{ route('plataforma.perfil') }}" class="fw-semibold">Mi perfil</a>.</p>
        <dl class="tramite-dl">
            <dt>Nombre</dt><dd>{{ Expediente::nombreDe($persona) }}</dd>
            <dt>{{ Identidad::tipo($persona) }}</dt><dd class="cifra">{{ Identidad::numero($persona) }}</dd>
            <dt>Código</dt><dd class="cifra">{{ $estudios->codigo() ?? 'Secretaría lo completa con tu récord' }}</dd>
            <dt>Programa</dt><dd>{{ $estudios->nombre() }}</dd>
            <dt>Correo</dt><dd class="text-break">{{ $persona->correo ?: 'Sin correo' }}</dd>
            <dt>Celular</dt><dd class="cifra">{{ $celular ?: 'Sin celular' }}</dd>
        </dl>
        <div class="separator my-6"></div>
        <label class="form-label fs-6 fw-bold text-gray-900" for="finalidad">¿Para qué trámite la necesitas? <span class="text-muted fw-semibold">(opcional)</span></label>
        <x-tramite.input id="finalidad" wire:model.defer="finalidad" maxlength="{{ FlujoExpediente::LARGO_FINALIDAD }}" placeholder="Ej.: reingreso o retiro de maestría" aria-describedby="finalidad-ayuda" />
        <x-tramite.error campo="finalidad" />
        <div class="form-text" id="finalidad-ayuda">Si es para otro trámite de la Escuela, lo diremos en el informe para que sigas con él.</div>
        <label class="form-label fs-6 fw-bold text-gray-900 mt-6" for="comentario">Comentario para Secretaría <span class="text-muted fw-semibold">(opcional)</span></label>
        <x-tramite.input tipo="textarea" id="comentario" wire:model.defer="comentario" rows="2" maxlength="500" placeholder="Algo que Secretaría deba saber" />
        <x-tramite.error campo="comentario" />
    </div>
    <div class="col-lg-5">
        <h3 class="fs-4 fw-bold text-gray-900 mb-5">Qué pasa después</h3>
        <ol class="tramite-despues">
            @foreach ($despues as $uno)
                <li><span>{{ $uno }}</span></li>
            @endforeach
        </ol>
        <div class="d-flex gap-3 mt-4 p-4 rounded bg-light"><x-tramite.icon name="mail" class="fs-2 text-gray-700 flex-none" /> <span class="fs-6 text-gray-800">Te escribimos si hay algo que corregir y cuando tu constancia esté lista.</span></div>
    </div>
</div>
