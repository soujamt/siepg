{{-- Constancias que el estudiante puede pedir, cada una enlaza al asistente con ella elegida. Usa $disponibles, $titulo y $sub. --}}
@if ($disponibles->isNotEmpty())
    <x-tramite.tarjeta :titulo="$titulo" :subtitulo="$sub" icono="certification" tono="tono-azul">
        <div class="row g-5">
            @foreach ($disponibles as $tipo)
                <div class="col-sm-6 col-xxl-3">
                    <x-tramite.tipo-opcion :tipo="$tipo" mini :href="route('tramite.estudiante.nueva', ['tipo' => $tipo->id_tramite_tipo])" />
                </div>
            @endforeach
        </div>
    </x-tramite.tarjeta>
@endif
