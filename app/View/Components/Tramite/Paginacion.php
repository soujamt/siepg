<?php

namespace App\View\Components\Tramite;

use App\Services\Tramite\Paginacion as Opciones;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * <x-tramite.paginacion>: pie de las listas paginadas (vista en components/tramite/paginacion.blade.php).
 *
 * Es un componente con clase, y no solo una vista, para recibir el paginador tal cual: a un componente
 * anónimo Blade le pasa los atributos escapados, y escapar un paginador es dibujar sus enlaces.
 */
class Paginacion extends Component
{
    /** @var int[] */
    public array $opciones = Opciones::OPCIONES;

    public function __construct(
        public LengthAwarePaginator $paginador,
        public string $nombre = 'registros',
        public bool $livewire = true,
    ) {
    }

    /**
     * Los enlaces del pie: anterior, la primera, las vecinas de la actual, la última y siguiente, con puntos donde se saltan.
     *
     * @return list<array{0: string|int, 1: ?int, 2: ?string}>  [texto o ícono, página (null: no lleva a ninguna), etiqueta]
     */
    public function paginas(): array
    {
        $actual = $this->paginador->currentPage();
        $ultima = $this->paginador->lastPage();
        $visibles = array_filter(array_unique([1, $actual - 1, $actual, $actual + 1, $ultima]), fn (int $n) => $n >= 1 && $n <= $ultima);
        sort($visibles);

        $paginas = [['chevron-left', $actual > 1 ? $actual - 1 : null, 'Anterior']];
        $anterior = 0;

        foreach ($visibles as $n) {
            if ($n - $anterior === 2) {
                $paginas[] = [$n - 1, $n - 1, null];
            } elseif ($n - $anterior > 2) {
                $paginas[] = ['…', null, null];
            }
            $paginas[] = [$n, $n, null];
            $anterior = $n;
        }

        $paginas[] = ['chevron-right', $actual < $ultima ? $actual + 1 : null, 'Siguiente'];

        return $paginas;
    }

    /** El selector solo aparece si hay más filas que la opción más chica. */
    public function conSelector(): bool
    {
        return $this->paginador->total() > min($this->opciones);
    }

    public function render(): View
    {
        return view('components.tramite.paginacion');
    }
}
