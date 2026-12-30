{{--
    Expediente visto por el personal (App\Http\Livewire\Tramite\Personal\DetalleExpediente).
    Arriba, de quién es y cómo va; después, la ruta y, en su pie, lo que le toca a quien mira (pasos/: el paso, su formulario o el
    resultado de lo que acaba de hacer); y debajo, los documentos, los datos y el historial.
    Los botones con pregunta tienen su propio x-data (regla 4 de tramite.js).
--}}
@php
    use App\Enums\Tramite\EstadoExpediente;

    $estado = $expediente->estado;
    $tipo = mb_strtolower($expediente->tipo->nombre);
@endphp
<x-tramite.pagina :titulo="$expediente->nombreEstudiante()" :volver="['texto' => $regreso['lista'], 'url' => $regreso['url']]">
    <x-slot name="descripcion">{{ $expediente->tipo->nombre }} · <span class="cifra">{{ $expediente->codigo }}</span></x-slot>
    <x-slot name="acciones"><x-tramite.expediente.situacion :expediente="$expediente" :situacion="$situacion" /></x-slot>

    <x-tramite.expediente.ruta :expediente="$expediente" :situacion="$situacion" :avanza="$avanza">
        @include("tramite.livewire.personal.pasos.{$parte}", ['clave' => "{$parte}-{$estado->value}-{$ultimo?->id_tramite_movimiento}"])
    </x-tramite.expediente.ruta>

    <div class="row g-6 g-xl-8">
        <div class="col-xl-8">
            <x-tramite.expediente.documentos :expediente="$expediente" class="mb-6 mb-xl-8" />
            <x-tramite.expediente.datos :expediente="$expediente" />
        </div>
        <div class="col-xl-4">
            <x-tramite.expediente.historial :expediente="$expediente" />
            @include('tramite.livewire.personal.anular-aparte')
        </div>
    </div>
</x-tramite.pagina>
