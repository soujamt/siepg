{{--
    Un documento del expediente: su nombre, un detalle (el contenido) y el botón que lo abre en otra pestaña.
    Uso: <x-tramite.documento nombre="Récord académico" :href="route('…')">PDF · 1.1 MB</x-tramite.documento>
    El botón dice en voz alta qué abre, porque en la página hay varios «Ver». Sin href, no lleva botón.
--}}
@props(['nombre', 'href' => null, 'icono' => 'file-type-pdf', 'boton' => 'Ver', 'reemplazado' => false])
<div {{ $attributes->class(['tramite-archivo', 'reemplazado' => $reemplazado]) }}>
    <x-tramite.icon :name="$icono" />
    <div class="flex-grow-1 min-w-0">
        <div class="fw-semibold text-gray-900">{{ $nombre }}</div>
        <div class="tamano">{{ $slot }}</div>
    </div>
    @if ($href)
        <a href="{{ $href }}" target="_blank" rel="noopener" class="btn btn-sm btn-light" aria-label="{{ $boton }}: {{ trim(preg_replace('/\s+/u', ' ', strip_tags((string) $nombre))) }}"><x-tramite.icon name="eye" />{{ $boton }}</a>
    @endif
</div>
