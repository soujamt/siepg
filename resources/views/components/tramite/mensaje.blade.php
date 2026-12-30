{{--
    Una página que no puede ofrecer lo de siempre: por qué, y qué se puede hacer. Sin búsqueda, filtros ni pestañas en cero.
    Uso: <x-tramite.mensaje icono="folder" titulo="Todavía no hay ninguna solicitud" texto="…">(los botones)</x-tramite.mensaje>
    nota: una línea final, por ejemplo a quién escribir
--}}
@props(['icono', 'titulo', 'texto', 'nivel' => 'h2'])
<div {{ $attributes->class(['card']) }}>
    <div class="card-body">
        <div class="tramite-nada tramite-no-puede">
            <x-tramite.icon :name="$icono" />
            <{{ $nivel }} class="titulo">{{ $titulo }}</{{ $nivel }}>
            <p>{{ $texto }}</p>
            @if (filled(trim($slot)))
                <div class="tramite-acciones">{{ $slot }}</div>
            @endif
            @isset($nota)
                <p class="nota">{{ $nota }}</p>
            @endisset
        </div>
    </div>
</div>
