<?php

namespace App\Services\Tramite;

use Dompdf\Adapter\CPDF;

/**
 * El lienzo de dompdf para la constancia: engrosa lo resaltado como lo hace Word. El Word de la Oficina de
 * Posgrado usa Calibri Light, que no tiene negrita, y Word la dibuja con la misma letra y un trazo del color del
 * texto alrededor; así salen «EL QUE SUSCRIBE», «HACE CONSTAR QUE:» y lo resaltado del párrafo, aquí con Carlito.
 */
class LienzoConstancia extends CPDF
{
    /** Word engrosa con la letra al 98 % de su alto: 11,76 pt en vez de 12 pt */
    private const ALTO_ENGROSADA = 50 / 51;

    /** @var array<string, true> archivos de fuente de dompdf (sin extensión) que se engrosan */
    private array $engrosadas = [];

    public function engrosar(string $fuente): void
    {
        $this->engrosadas[$fuente] = true;
    }

    public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
    {
        if (! isset($this->engrosadas[$font])) {
            parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);

            return;
        }

        // Como Word: un trazo de 0,36 pt en 12 pt, 0,38 pt en 13 pt y 0,40 pt en 14 pt, y la letra un 2 % más
        // baja para que el trazo no la agrande (el espacio de más entre letras lo pone el letter-spacing del CSS)
        $this->_set_fill_color($color);
        $this->_set_stroke_color($color);
        $this->_set_line_style(0.02 * $size + 0.12, 'butt', 'miter', []);
        $this->save();
        $this->scale(1, self::ALTO_ENGROSADA, $x, $y + $this->get_font_baseline($font, $size));
        $this->escribir("\n2 Tr");
        parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
        $this->restore();
    }

    /** Lo que hace Cpdf::addContent, que es privado: agrega a lo que se dibuja en la página */
    private function escribir(string $contenido): void
    {
        $pdf = $this->get_cpdf();
        $pdf->objects[$pdf->currentContents]['c'] .= $contenido;
    }
}
