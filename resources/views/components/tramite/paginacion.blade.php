{{--
    Pie de una lista paginada (App\View\Components\Tramite\Paginacion): cuántas filas mostrar por página,
    cuáles se ven y los enlaces de página.

    Con Livewire (trait App\Http\Livewire\Tramite\ConPaginacion):
      <x-tramite.paginacion :paginador="$expedientes" nombre="expedientes" />
    En una página sin Livewire (->paginate(Paginacion::valida($request->query('por_pagina')))->withQueryString()):
      <x-tramite.paginacion :paginador="$expedientes" nombre="trámites" :livewire="false" />
      El selector vuelve a pedir la página por GET con ?por_pagina=, sin perder los demás parámetros.
--}}
@if ($paginador->total() > 0)
    <div {{ $attributes->merge(['class' => 'd-flex flex-stack flex-wrap gap-4 pt-6']) }}>
        <div class="d-flex align-items-center flex-wrap gap-3 text-gray-600 fs-7 fw-semibold">
            @if ($conSelector())
                <div class="d-flex align-items-center gap-2">
                    <span>Mostrar</span>
                    @if ($livewire)
                        <x-tramite.select wire:model="porPagina" tamano="sm" class="w-75px" aria-label="Filas por página">
                            @foreach ($opciones as $opcion)
                                <option value="{{ $opcion }}">{{ $opcion }}</option>
                            @endforeach
                        </x-tramite.select>
                    @else
                        <form method="GET" class="m-0">
                            @foreach (request()->except(['por_pagina', 'page']) as $clave => $valor)
                                @if (is_scalar($valor))
                                    <input type="hidden" name="{{ $clave }}" value="{{ $valor }}" />
                                @endif
                            @endforeach
                            <x-tramite.select name="por_pagina" tamano="sm" class="w-75px" aria-label="Filas por página"
                                x-on:seleccion="$el.closest('form').submit()">
                                @foreach ($opciones as $opcion)
                                    <option value="{{ $opcion }}" @selected($opcion === $paginador->perPage())>{{ $opcion }}</option>
                                @endforeach
                            </x-tramite.select>
                        </form>
                    @endif
                    <span>por página</span>
                </div>
                <span class="bullet bullet-dot bg-gray-400 d-none d-sm-inline-block"></span>
            @endif
            @if ($paginador->hasPages())
                <span>{{ $paginador->firstItem() }}–{{ $paginador->lastItem() }} de {{ $paginador->total() }} {{ $nombre }}</span>
            @else
                <span>{{ $cantidad() }}</span>
            @endif
        </div>
        @if ($paginador->hasPages())
            {{ $livewire ? $paginador->links() : $paginador->links('pagination::bootstrap-4') }}
        @endif
    </div>
@endif
