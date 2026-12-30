{{--
    Secretaría: la primera solicitud de una cuenta nueva, o de un programa que alguien agregó. Además de recibirla u observarla, compara lo
    que escribió con su récord (App\Services\Tramite\CuentaNueva, en $cuentaNueva). Si le falta un dato, primero se completa.
--}}
@php
    use App\Enums\Tramite\AccionMovimiento;

    $falta = $cuentaNueva->falta() !== [];
    $paso = $expediente->movimientos->where('accion', '!=', AccionMovimiento::CorregirDatos)->sortBy('id_tramite_movimiento')->last();
    $respondio = $paso?->accion === AccionMovimiento::Subsanar && $pedido;
    [$titulo, $texto] = $cuentaNueva->aviso($respondio);
@endphp
<x-tramite.alerta tono="turno" icono="user-check" :titulo="$titulo" :texto="$texto" wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        @if ($respondio)
            <div class="mb-7">@include('tramite.livewire.personal.aviso-estudiante')</div>
        @endif
        <div class="tramite-compara">
            <div><h3 class="tramite-alerta-sub">{{ $cuentaNueva->encabezado() }}</h3>
                <dl class="tramite-dl">
                    @foreach ($cuentaNueva->filas(auth()->user()) as $fila)
                        <dt>{{ $fila['que'] }}</dt>
                        <dd class="cifra">@if ($fila['dato'] === null)<x-tramite.badge tono="warning" icono="clock">Falta</x-tramite.badge>@else{{ $fila['dato'] }}@endif
                            @foreach ($fila['notas'] as $nota)<div class="tramite-aclara">{{ $nota }}</div>@endforeach</dd>
                    @endforeach
                </dl></div>
            <div>
                @include('tramite.livewire.personal.su-record', ['encabezado' => 'Compáralo con su récord'])
                <p>Nombre, código y programa tienen que ser los mismos: así saldrán en su constancia.</p>
                @unless ($falta)
                    <x-tramite.boton color="light" tamano="sm" icono="edit" wire:click="abrir('corregir-datos')">Corregir sus datos</x-tramite.boton>
                @endunless
            </div>
        </div>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light-danger" icono="message-report" wire:click="abrir('observar-recepcion')">Observar</x-tramite.boton>
        @if ($falta)
            <x-tramite.boton icono="edit" wire:click="abrir('corregir-datos')">Completar sus datos</x-tramite.boton>
        @else
            <x-tramite.boton-pregunta accion="recibir" icono="circle-check" cargando="Recibiendo…" pregunta="¿Recibir la solicitud?"
                :texto="'Confirmas que ' . ($cuentaNueva->esNueva() ? 'los datos de ' . $corto . ' son los de su récord' : 'el programa que agregó ' . $corto . ' es el de su récord') . '. Pasará a Coordinación Académica.'"
                si="Sí, recibir">Recibir y enviar a Coordinación</x-tramite.boton-pregunta>
        @endif
    </x-slot>
</x-tramite.alerta>
