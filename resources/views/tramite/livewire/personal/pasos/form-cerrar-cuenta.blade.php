{{--
    Cerrar una cuenta nueva: el récord es de otra persona, o no figura en la Escuela. Como al anular (form-anular), el motivo que se elige
    escribe el texto que va a leer, y al lado se dice qué pasa.
--}}
@php
    use App\Services\Tramite\FlujoExpediente;
    use App\Services\Tramite\Identidad;
    use App\Services\Tramite\Texto;

    $solicitudes = $cuentaNueva->solicitudes();
    $una = $solicitudes->count() === 1;
@endphp
<x-tramite.alerta etiqueta="form" tono="cerrado" icono="ban" :titulo="'¿Por qué se cierra la cuenta de ' . $corto . '?'"
    :texto="($una ? 'Se cierra también su solicitud' : 'Se cierran también sus ' . Texto::cuantos($solicitudes->count(), 'solicitud', 'solicitudes')) . ', y no se puede deshacer.'"
    wire:key="{{ $clave }}" data-anular>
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
            <div><h3 class="tramite-alerta-sub">Qué pasa al cerrarla</h3>
                <ul class="tramite-lista">
                    <li><x-tramite.icon name="mail" /><span>{{ \App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente) ? "A {$corto} le llega un correo con este motivo." : "{$corto} no se enterará por correo: no tiene uno registrado." }}</span></li>
                    <li><x-tramite.icon name="lock" /><span>Ya no podrá ingresar con <b>{{ $cuentaNueva->usuario() }}</b>.</span></li>
                    <li><x-tramite.icon name="ban" /><span>{{ $una ? 'Su solicitud' : 'Sus solicitudes' }}
                        @foreach ($solicitudes as $solicitud)<b class="cifra text-nowrap">{{ $solicitud->codigo }}</b>{{ $loop->remaining > 1 ? ', ' : ($loop->remaining === 1 ? ' y ' : '') }}@endforeach
                        {{ $una ? 'se anula' : 'se anulan' }}.</span></li>
                    <li><x-tramite.icon name="id" /><span>El {{ Identidad::nombre($expediente->persona) }} <b class="cifra">{{ Identidad::numero($expediente->persona) }}</b> queda libre: su titular podrá crear su cuenta.</span></li>
                    <li><x-tramite.icon name="credit-card" /><span>@if ($una)Su pago de <b class="cifra">{{ Texto::soles($expediente->pago->pago_monto) }}</b> sigue registrado en SIEPG, sin usar.@else Sus pagos siguen registrados en SIEPG, sin usar.@endif</span></li>
                </ul></div>
        </div>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton-pregunta accion="enviar" revisa="comprobar" color="danger" icono="user-x" cargando="Cerrando…" pregunta="¿Cerrar la cuenta?"
            si="Sí, cerrar" :peligro="true" data-principal>Cerrar la cuenta</x-tramite.boton-pregunta>
    </x-slot>
</x-tramite.alerta>
