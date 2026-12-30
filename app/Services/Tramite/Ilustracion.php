<?php

namespace App\Services\Tramite;

/**
 * Las dos figuras del módulo (<x-tramite.ilustracion>), con su tamaño para que la página no salte al cargarlas.
 *
 * Son de la licencia de Metronic: no van en el repositorio, que es público. En cada servidor se copian a mano los cuatro
 * archivos ({clave}-claro.webp y {clave}-oscuro.webp) a CARPETA. Si faltan, la pantalla se muestra sin figura.
 */
final class Ilustracion
{
    private const CARPETA = 'assets-tramite/media/ilustra';

    /** clave => [ancho, alto] */
    private const FIGURAS = [
        'estudiante' => [780, 585],
        'aldia' => [904, 642],
    ];

    private function __construct(
        private readonly string $clave,
        public readonly int $ancho,
        public readonly int $alto,
    ) {
    }

    /** La figura, o null si no está en este servidor. */
    public static function de(string $clave): ?self
    {
        if (! isset(self::FIGURAS[$clave]) || ! is_file(public_path(self::CARPETA."/{$clave}-claro.webp"))) {
            return null;
        }

        return new self($clave, ...self::FIGURAS[$clave]);
    }

    /** @param  string  $tema  claro u oscuro */
    public function url(string $tema): string
    {
        return asset(self::CARPETA."/{$this->clave}-{$tema}.webp");
    }
}
