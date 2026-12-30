{{--
    Expediente visto por su estudiante (App\Http\Livewire\Tramite\Estudiante\DetalleExpediente).
    Arriba, qué pidió y cómo va; después, la ruta y, en su pie, qué pasa ahora o qué le toca hacer (ahora/); y debajo, lo que pidió, sus
    documentos y el historial. Los textos de cada etapa están en App\Services\Tramite\AhoraEstudiante.
--}}
<x-tramite.pagina :titulo="'Tu ' . mb_strtolower($expediente->tipo->nombre)" :volver="['texto' => 'Mis trámites', 'url' => route('tramite.estudiante.inicio')]">
    <x-slot name="descripcion"><span class="cifra text-nowrap">{{ $expediente->codigo }}</span> · {{ $expediente->nombrePrograma() }}</x-slot>
    <x-slot name="acciones"><x-tramite.expediente.situacion :expediente="$expediente" :situacion="$situacion" /></x-slot>

    <x-tramite.expediente.ruta :expediente="$expediente" :situacion="$situacion" :avanza="$avanza">
        @include("tramite.livewire.estudiante.ahora.{$parte}", ['clave' => "{$parte}-{$formulario}-{$expediente->estado->value}-{$ultimo?->id_tramite_movimiento}"])
    </x-tramite.expediente.ruta>

    <div class="row g-6 g-xl-8">
        <div class="col-xl-8">
            <x-tramite.expediente.datos :expediente="$expediente" estudiante class="mb-6 mb-xl-8" />
            <x-tramite.expediente.documentos :expediente="$expediente" estudiante />
        </div>
        <div class="col-xl-4">
            <x-tramite.expediente.historial :expediente="$expediente" estudiante />
        </div>
    </div>
</x-tramite.pagina>
