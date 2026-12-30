{{--
    Pie de una lista paginada (App\View\Components\Tramite\Paginacion): qué filas se ven, cuántas por página y las páginas. Si
    todas caben en la primera, no aparece.

    Con Livewire (trait App\Http\Livewire\Tramite\ConPaginacion):
      <x-tramite.paginacion :paginador="$expedientes" nombre="expedientes" />
    En una página sin Livewire (->paginate(Paginacion::valida($request->query('por_pagina')))->withQueryString()):
      <x-tramite.paginacion :paginador="$expedientes" nombre="trámites" :livewire="false" />
--}}
@if ($conSelector() || $paginador->hasPages())
    @php($pagina = $paginador->currentPage())
    <nav {{ $attributes->class(['tramite-paginas']) }} aria-label="Páginas">
        <div class="d-flex flex-wrap align-items-center gap-3 text-muted">
            <span class="cifra">{{ $paginador->firstItem() ?? 0 }} a {{ $paginador->lastItem() ?? 0 }} de {{ $paginador->total() }}</span>
            @if ($conSelector())
                @if ($livewire)
                    <x-tramite.select wire:model="porPagina" class="form-select-sm w-auto" aria-label="Cuántos {{ $nombre }} por página">
                        @foreach ($opciones as $opcion)
                            <option value="{{ $opcion }}">{{ $opcion }} por página</option>
                        @endforeach
                    </x-tramite.select>
                @else
                    <form method="GET" class="m-0">
                        @foreach (request()->except(['por_pagina', 'page']) as $clave => $valor)
                            @if (is_scalar($valor))
                                <input type="hidden" name="{{ $clave }}" value="{{ $valor }}" />
                            @endif
                        @endforeach
                        <x-tramite.select name="por_pagina" class="form-select-sm w-auto" aria-label="Cuántos {{ $nombre }} por página" onchange="this.form.submit()">
                            @foreach ($opciones as $opcion)
                                <option value="{{ $opcion }}" @selected($opcion === $paginador->perPage())>{{ $opcion }} por página</option>
                            @endforeach
                        </x-tramite.select>
                    </form>
                @endif
            @endif
        </div>
        @if ($paginador->hasPages())
            <ul class="pagination">
                @foreach ($paginas() as $una)
                    @php([$texto, $destino, $etiqueta] = $una)
                    <li @class(['page-item', 'active' => $destino === $pagina && ! $etiqueta, 'disabled' => $destino === null, 'previous' => $etiqueta === 'Anterior', 'next' => $etiqueta === 'Siguiente'])
                        @if ($livewire) wire:key="pagina-{{ $loop->index }}-{{ $destino }}" @endif>
                        @if ($destino === null)
                            <span class="page-link" @if ($etiqueta) aria-label="{{ $etiqueta }}" @endif>@if ($etiqueta)<x-tramite.icon :name="$texto" />@else{{ $texto }}@endif</span>
                        @else
                            <a href="{{ $paginador->url($destino) }}" class="page-link" @if ($livewire) wire:click.prevent="gotoPage({{ $destino }})" @endif
                                @if ($etiqueta) aria-label="{{ $etiqueta }}" @elseif ($destino === $pagina) aria-current="page" @endif>@if ($etiqueta)<x-tramite.icon :name="$texto" />@else{{ $texto }}@endif</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </nav>
@endif
