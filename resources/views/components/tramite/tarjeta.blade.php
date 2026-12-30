{{--
    Tarjeta con su título. Uso: <x-tramite.tarjeta titulo="Documentos">…</x-tramite.tarjeta>
    sub: una línea debajo del título · nota: un texto tenue a su derecha · herramientas: lo que va a su derecha (un botón, un filtro) ·
    cuerpo: clases del cuerpo
--}}
@props(['titulo', 'sub' => null, 'nota' => null, 'cuerpo' => 'pt-3'])
<section {{ $attributes->class(['card tramite-seccion']) }}>
    <div @class(['card-header border-0 tramite-cab', 'con-accion' => filled($sub) && isset($herramientas)])>
        @if (filled($sub))
            <div class="min-w-0"><h2 class="card-title">{{ $titulo }}</h2>
                <p class="tramite-sub">{{ $sub }}</p></div>
        @else
            <h2 class="card-title">{{ $titulo }}</h2>
        @endif
        @if (isset($herramientas))
            <div class="card-toolbar m-0">{{ $herramientas }}</div>
        @elseif ($nota)
            <div class="card-toolbar m-0 text-muted fs-7">{{ $nota }}</div>
        @endif
    </div>
    <div class="card-body {{ $cuerpo }}">{{ $slot }}</div>
</section>
