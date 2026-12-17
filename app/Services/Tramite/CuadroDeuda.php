<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;

/**
 * Cuadro de pagos por ciclo del informe de deuda, como lo arma el Área contable: una fila por ciclo con lo que
 * pagó y el saldo que le falta. El saldo pendiente del expediente es la suma de los saldos.
 *
 * SIEPG no sabe a qué ciclo corresponde cada mensualidad (todas quedan ligadas a la primera matrícula), así que el
 * formulario trae una fila en blanco por ciclo del programa y Contabilidad la llena con su información.
 */
final class CuadroDeuda
{
    public const MAXIMO_FILAS = 10;

    public const LARGO_CICLO = 30;

    public const LARGO_DETALLE = 150;

    public const MAXIMO_TOTAL = 100000;

    /** @param  list<array{ciclo: string, detalle: string, saldo: float}>  $filas */
    private function __construct(private readonly array $filas)
    {
    }

    /**
     * Filas del formulario, una por ciclo del programa: «I ciclo», «II ciclo»...
     *
     * @return list<array{ciclo: string, detalle: string, saldo: string}>
     */
    public static function enBlanco(int $ciclos): array
    {
        $ciclos = max(1, min($ciclos, self::MAXIMO_FILAS));

        return array_map(fn (int $n) => ['ciclo' => convertirNumeroARomano($n).' ciclo', 'detalle' => '', 'saldo' => ''], range(1, $ciclos));
    }

    /**
     * Lo que llega del formulario. Quita las filas que solo tienen el ciclo; las demás deben tener el ciclo y un
     * saldo válido (vacío es cero), y al menos una debe tener saldo.
     *
     * @param  array<int, array<string, mixed>>  $filas
     *
     * @throws TramiteException
     */
    public static function desde(array $filas): self
    {
        if (count($filas) > self::MAXIMO_FILAS) {
            throw new TramiteException('El cuadro admite como mucho '.self::MAXIMO_FILAS.' filas.');
        }

        $limpias = [];
        foreach (array_values($filas) as $i => $fila) {
            $n = $i + 1;
            $ciclo = self::limpiar($fila['ciclo'] ?? '');
            $detalle = self::limpiar($fila['detalle'] ?? '');
            $saldo = self::monto($fila['saldo'] ?? '');

            if ($saldo === null) {
                throw new TramiteException("El saldo de la fila {$n} debe ser un monto en soles, por ejemplo 1068.00.");
            }
            if ($detalle === '' && $saldo == 0) {
                continue; // sin datos: la fila del ciclo que no se usó
            }
            if ($ciclo === '') {
                throw new TramiteException("Escribe el ciclo de la fila {$n}.");
            }
            if (mb_strlen($ciclo) > self::LARGO_CICLO) {
                throw new TramiteException("El ciclo de la fila {$n} es muy largo: como mucho ".self::LARGO_CICLO.' caracteres.');
            }
            if (mb_strlen($detalle) > self::LARGO_DETALLE) {
                throw new TramiteException("El detalle de la fila {$n} es muy largo: como mucho ".self::LARGO_DETALLE.' caracteres.');
            }

            $limpias[] = ['ciclo' => $ciclo, 'detalle' => $detalle, 'saldo' => $saldo];
        }

        $cuadro = new self($limpias);

        if ($cuadro->total() <= 0) {
            throw new TramiteException('Escribe el saldo pendiente de al menos un ciclo.');
        }
        if ($cuadro->total() >= self::MAXIMO_TOTAL) {
            throw new TramiteException('El saldo pendiente debe ser menor de S/ '.number_format(self::MAXIMO_TOTAL, 2).'.');
        }

        return $cuadro;
    }

    /**
     * Lo que lleva escrito el formulario, para la vista previa: sin validar, con los saldos que no se entienden
     * en cero y sin las filas vacías.
     *
     * @param  array<int, array<string, mixed>>  $filas
     */
    public static function borrador(array $filas): self
    {
        $limpias = [];
        foreach (array_slice(array_values($filas), 0, self::MAXIMO_FILAS) as $fila) {
            $detalle = mb_substr(self::limpiar($fila['detalle'] ?? ''), 0, self::LARGO_DETALLE);
            $saldo = self::monto($fila['saldo'] ?? '') ?? 0.0;

            if ($detalle !== '' || $saldo > 0) {
                $limpias[] = ['ciclo' => mb_substr(self::limpiar($fila['ciclo'] ?? ''), 0, self::LARGO_CICLO), 'detalle' => $detalle, 'saldo' => $saldo];
            }
        }

        return new self($limpias);
    }

    /**
     * El cuadro guardado en el informe, sin volver a validarlo.
     *
     * @param  array<int, array<string, mixed>>|null  $filas
     */
    public static function guardado(?array $filas): self
    {
        return new self(array_values(array_map(fn (array $f) => [
            'ciclo' => (string) ($f['ciclo'] ?? ''),
            'detalle' => (string) ($f['detalle'] ?? ''),
            'saldo' => round((float) ($f['saldo'] ?? 0), 2),
        ], $filas ?? [])));
    }

    /**
     * «1,068.00», «1068,5» o «S/ 450» → 1068.0, 1068.5, 450.0. Vacío es cero; null si no es un monto.
     */
    public static function monto(mixed $valor): ?float
    {
        $texto = preg_replace('/^S\/\s*|\s+/iu', '', trim((string) $valor));

        if ($texto === '') {
            return 0.0;
        }

        // Con punto y coma, la coma separa los miles; sola, es el decimal
        $texto = str_contains($texto, '.') ? str_replace(',', '', $texto) : str_replace(',', '.', $texto);

        if (! preg_match('/^\d{1,6}(\.\d{1,2})?$/', $texto)) {
            return null;
        }

        return round((float) $texto, 2);
    }

    /** @return list<array{ciclo: string, detalle: string, saldo: float}> */
    public function filas(): array
    {
        return $this->filas;
    }

    public function total(): float
    {
        return round(array_sum(array_column($this->filas, 'saldo')), 2);
    }

    /** @return list<array{ciclo: string, detalle: string, saldo: float}> */
    public function conSaldo(): array
    {
        return array_values(array_filter($this->filas, fn (array $f) => $f['saldo'] > 0));
    }

    /**
     * Lo que ve el estudiante y queda en el historial: los ciclos con saldo.
     * «VI ciclo: S/ 1,068.00 (no registra pago de pensión).»
     */
    public function resumen(): string
    {
        return implode(' ', array_map(
            fn (array $f) => $f['ciclo'].': S/ '.number_format($f['saldo'], 2).($f['detalle'] !== '' ? ' ('.rtrim($f['detalle'], '.').')' : '').'.',
            $this->conSaldo(),
        ));
    }

    private static function limpiar(mixed $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $texto));
    }
}
