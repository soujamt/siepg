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

    /** "1 trámite", "3 trámites": el nombre llega en plural. */
    public function cantidad(): string
    {
        $total = $this->paginador->total();

        return $total.' '.($total === 1 ? preg_replace('/s$/u', '', $this->nombre) : $this->nombre);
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
