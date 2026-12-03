<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exports\Tramite\ConstanciasExport;
use App\Http\Livewire\Tramite\ConPaginacion;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\Paginacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Libro de constancias emitidas: una fila por número, del más reciente al primero, con su situación
 * (en firma, por entregar, entregada o anulada). Secretaría y Administración (gate tramite.reportes).
 * El Excel lleva lo mismo que se ve con los filtros aplicados.
 */
class Constancias extends Component
{
    use AuthorizesRequests;
    use ConPaginacion;

    /** Pestaña => texto. Las claves, salvo "todas", son Constancia::SITUACIONES. */
    public const PESTANAS = [
        'todas' => 'Todas',
        'firma' => 'En firma',
        'entregar' => 'Por entregar',
        'entregadas' => 'Entregadas',
        'anuladas' => 'Anuladas',
    ];

    public string $pestana = 'todas';

    public string $buscar = '';

    /** Año de emisión, por defecto el actual. Sin tipo de dato: llega como texto desde la URL o select2. */
    public $anio = '';

    /** id_tramite_tipo, o vacío para todos. */
    public $tipo = '';

    public function mount(): void
    {
        $this->authorize('tramite.reportes');

        if (! array_key_exists($this->pestana, self::PESTANAS)) {
            $this->pestana = 'todas';
        }

        $this->anio = $this->anioElegido();
    }

    /** La URL guarda la pestaña, el año y los filtros; el año actual no se escribe. */
    protected function queryString(): array
    {
        return [
            'pestana' => ['except' => 'todas'],
            'buscar' => ['except' => ''],
            'anio' => ['except' => (int) now()->year],
            'tipo' => ['except' => ''],
            'porPagina' => ['except' => Paginacion::POR_DEFECTO, 'as' => 'por_pagina'],
        ];
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.reportes');
    }

    public function pestana(string $clave): void
    {
        if (array_key_exists($clave, self::PESTANAS)) {
            $this->pestana = $clave;
            $this->resetPage();
        }
    }

    public function updating(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'anio', 'tipo'], true)) {
            $this->resetPage();
        }
    }

    public function limpiar(): void
    {
        $this->reset('buscar', 'tipo');
        $this->resetPage();
    }

    public function exportar()
    {
        $this->authorize('tramite.reportes');

        $nombre = 'constancias-'.$this->anioElegido().($this->pestana !== 'todas' ? '-'.$this->pestana : '').'.xlsx';

        return Excel::download(new ConstanciasExport($this->consulta()->enSituacion($this->pestana)), $nombre);
    }

    public function render()
    {
        $constancias = $this->consulta()
            ->enSituacion($this->pestana)
            ->conDetalle()
            ->orderByDesc('correlativo')
            ->paginate($this->filasPorPagina());

        return view('tramite.livewire.personal.constancias', [
            'constancias' => $constancias,
            'pestanas' => collect(self::PESTANAS)->map(fn (string $texto, string $clave) => [$texto, $this->consulta()->enSituacion($clave)->count()])->all(),
            'anios' => $this->anios(),
            'anioElegido' => $this->anioElegido(),
            'tipos' => Tipo::query()->orderBy('orden')->orderBy('nombre')->get(['id_tramite_tipo', 'nombre']),
            'filtrando' => trim($this->buscar) !== '' || filled($this->tipo),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function anioElegido(): int
    {
        $anio = (int) $this->anio;

        return $anio >= 2000 && $anio <= 2100 ? $anio : (int) now()->year;
    }

    /** Años con constancias, más el actual, del más reciente al primero. */
    private function anios(): array
    {
        return Constancia::query()->distinct()->pluck('anio')
            ->push((int) now()->year)
            ->unique()->sortDesc()->values()->all();
    }

    /** Constancias del año con el buscador y el tipo aplicados; la pestaña se agrega aparte. */
    private function consulta(): Builder
    {
        return Constancia::query()
            ->delAnio($this->anioElegido())
            ->delTipo(filled($this->tipo) ? (int) $this->tipo : null)
            ->buscar($this->buscar);
    }
}
