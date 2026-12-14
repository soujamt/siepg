{{--
    Recuadro "Te toca" (personal) o "Ahora" (estudiante): qué pasa con el expediente y qué hacer, en el color de la
    situación. Lo que va dentro (texto, cita, formulario, botones) llega por el slot.
    Uso: <x-tramite.ahora etiqueta="Te toca · Recepción" titulo="Revisa la solicitud y recíbela" tono="tono-azul" icono="clipboard-check">
             <p class="tramite-ahora-texto">...</p>
         </x-tramite.ahora>
--}}
@props(['etiqueta', 'titulo', 'tono' => 'tono-azul', 'icono' => 'info-circle'])
<section {{ $attributes->merge(['class' => "tramite-ahora {$tono} mb-5"]) }} aria-label="{{ $etiqueta }}">
    <span class="tramite-simbolo tramite-simbolo-lg"><x-tramite.icon :name="$icono" /></span>
    <div class="flex-grow-1 min-w-0">
        <div class="tramite-ahora-etiqueta">{{ $etiqueta }}</div>
        <h2 class="tramite-ahora-titulo">{{ $titulo }}</h2>
        {{ $slot }}
    </div>
</section>
