<?php

namespace Tests\Feature\Tramite;

use DOMDocument;
use DOMElement;
use DOMNode;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Response;

/**
 * Revisa lo que dibujan las pantallas del trámite: en un componente, dos piezas no pueden llamarse igual.
 *
 * Livewire las reconoce por su wire:key o, si no tienen, por su id. Si dos se llaman igual, al cambiar la página quita la que no es: al
 * corregir el correo del registro, el formulario de antes se quedaba encima del nuevo. El servidor responde bien, así que solo se nota en
 * el navegador.
 */
trait SinNombresRepetidos
{
    /** Laravel lo llama al preparar cada prueba, por el nombre del trait. */
    protected function setUpSinNombresRepetidos(): void
    {
        Livewire::listen('component.dehydrate', function (Component $componente, Response $respuesta) {
            // Algunas pruebas abren también pantallas de SIEPG, que no son del trámite
            if (! str_starts_with($componente::class, 'App\\Http\\Livewire\\Tramite\\')) {
                return;
            }

            $this->assertSame([], $this->nombresRepetidos((string) ($respuesta->effects['html'] ?? '')),
                'Hay piezas que se llaman igual, por su wire:key o por su id, en '.$componente::class);
        });
    }

    /** @return list<string> */
    private function nombresRepetidos(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $pagina = new DOMDocument();
        $pagina->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $nombres = $this->nombres($pagina);

        return array_keys(array_filter(array_count_values($nombres), fn (int $veces) => $veces > 1));
    }

    /** @return list<string> los de sus piezas; lo que hay dentro de otro componente es cosa suya */
    private function nombres(DOMNode $dentro): array
    {
        $nombres = [];

        foreach ($dentro->childNodes as $pieza) {
            if (! $pieza instanceof DOMElement) {
                continue;
            }

            $otro = $pieza->getAttribute('wire:id');
            $nombre = $pieza->getAttribute('wire:key') ?: $otro ?: $pieza->getAttribute('id');
            array_push($nombres, ...($nombre === '' ? [] : [$nombre]), ...($otro === '' ? $this->nombres($pieza) : []));
        }

        return $nombres;
    }
}
