{{-- Su constancia ya está firmada: dónde recogerla y qué llevar. --}}
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Identidad;
@endphp
<x-tramite.alerta :tono="$ahora->tono" :titulo="$ahora->titulo" :texto="$ahora->texto" class="grande" reciente wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        <ul class="tramite-lista en-dos">
            <li><x-tramite.icon name="map-pin" /><span><b>Secretaría Académica de la Escuela de Posgrado</b><br>{{ Contacto::DIRECCION }}</span></li>
            <li><x-tramite.icon name="id" /><span>Lleva {{ Identidad::tu($expediente->persona) }}.</span></li>
            <li><x-tramite.icon name="users" /><span>¿No puedes ir? Puede recogerla otra persona con su DNI: Secretaría anota a quién se la entrega.</span></li>
            <li><x-tramite.icon name="mail" /><span>¿Dudas? Escribe a <a href="mailto:{{ Contacto::MESA_DE_PARTES }}">{{ Contacto::MESA_DE_PARTES }}</a>.</span></li>
        </ul>
    </x-slot>
</x-tramite.alerta>
