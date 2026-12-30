{{--
    Anular: por qué, dicho para quien lo va a leer, y al lado qué pasa al hacerlo. El motivo que se elige escribe el texto, que se puede
    cambiar (tramite-expediente.js); lo que la persona ya escribió no se pisa.
--}}
@php
    use App\Services\Tramite\FlujoExpediente;
    use App\Services\Tramite\Texto;

    $numero = $expediente->constancia?->numero;
@endphp
<x-tramite.alerta etiqueta="form" tono="cerrado" icono="ban" :titulo="'¿Por qué se anula la solicitud de ' . $corto . '?'"
    texto="Al anularla se cierra aquí y no se puede deshacer." wire:key="{{ $clave }}" data-anular>
    <x-slot name="cuerpo">
        <div class="tramite-alerta-columnas con-lado">
            <div>
                <fieldset class="mb-5"><legend class="form-label fs-6 fw-semibold text-gray-900 mb-1">Motivo</legend>
                    <div class="tramite-checks juntas">
                        @foreach ($motivos as $cual => [$opcion, $escribe])
                            <x-tramite.casilla type="radio" name="motivo" wire:model.defer="motivo" value="{{ $cual }}" data-motivo="{{ $escribe }}">{{ $opcion }}</x-tramite.casilla>
                        @endforeach
                    </div></fieldset>
                <label for="motivo-texto" class="form-label fs-6 fw-semibold text-gray-900 required">Lo que leerá {{ $corto }}</label>
                <x-tramite.input tipo="textarea" id="motivo-texto" wire:model.defer="texto" rows="3" maxlength="{{ FlujoExpediente::LARGO_MOTIVO }}" required
                    aria-describedby="motivo-ayuda" placeholder="Escríbelo como se lo dirías en ventanilla." data-motivo-texto />
                <x-tramite.error campo="texto" />
                <div class="tramite-bajo-campo"><span id="motivo-ayuda">Le llega tal cual. Puedes cambiarlo.</span>
                    <span class="cifra" data-motivo-cuenta>{{ mb_strlen($texto) }} de {{ FlujoExpediente::LARGO_MOTIVO }}</span></div>
            </div>
            <div><h3 class="tramite-alerta-sub">Qué pasa al anularla</h3>
                <ul class="tramite-lista">
                    <li><x-tramite.icon name="mail" /><span>{{ \App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente) ? "A {$corto} le llega un correo con este motivo." : "{$corto} verá este motivo en su trámite: no tiene un correo registrado." }}</span></li>
                    <li><x-tramite.icon name="credit-card" /><span>Su pago de <b class="cifra">{{ Texto::soles($expediente->pago->pago_monto) }}</b> queda libre. Sirve para otra {{ $tipo }}.</span></li>
                    @if ($numero)
                        <li><x-tramite.icon name="certificate-off" /><span>La constancia <b class="cifra">N° {{ $numero }}</b> deja de valer: no la entregues. Su número no se vuelve a usar.</span></li>
                    @endif
                    <li><x-tramite.icon name="lock" /><span>El expediente se cierra. Si después la necesita, tendrá que pedirla de nuevo.</span></li>
                </ul></div>
        </div>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton-pregunta accion="enviar" revisa="comprobar" color="danger" icono="ban" cargando="Anulando…" pregunta="¿Anular el expediente?"
            si="Sí, anular" :peligro="true" data-principal>Anular expediente</x-tramite.boton-pregunta>
    </x-slot>
</x-tramite.alerta>
