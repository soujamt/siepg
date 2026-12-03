<?php

namespace App\Http\Livewire\Tramite;

use App\Services\Tramite\Paginacion;
use Livewire\WithPagination;

/**
 * Paginación de las listas del módulo (Bootstrap): 10 filas por página y un selector para mostrar más.
 *
 *   ->paginate($this->filasPorPagina())                          en el componente
 *   'porPagina' => ['except' => 10, 'as' => 'por_pagina']        en su queryString, para guardarlo en la URL
 *   <x-tramite.paginacion :paginador="$filas" nombre="expedientes" />   en la vista
 */
trait ConPaginacion
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** Filas por página que eligió el usuario. Sin tipo de dato: select2 lo envía como texto. */
    public $porPagina = Paginacion::POR_DEFECTO;

    public function updatingPorPagina(): void
    {
        $this->resetPage();
    }

    protected function filasPorPagina(): int
    {
        return Paginacion::valida($this->porPagina);
    }
}
