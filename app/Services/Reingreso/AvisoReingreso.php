<?php

namespace App\Services\Reingreso;

/** Lo que ve el alumno que reingresó, arriba de Pagos y de Gestión de Matrícula. */
class AvisoReingreso
{
    /** @return array{color: string, titulo: string, texto: string}|null */
    public static function enPagos(MatriculaReingreso $reingreso): ?array
    {
        if ($aviso = self::plazoVencido($reingreso)) {
            return $aviso;
        }

        if ($reingreso->habilitada()) {
            return match ($reingreso->estadoPago()) {
                MatriculaReingreso::PAGO_VALIDADO => self::aviso('success', 'Tu pago ya está validado.', 'Entra a Gestión de Matrícula y matricúlate hasta el ' . $reingreso->fechaLimite() . '.'),
                MatriculaReingreso::PAGO_EN_REVISION => self::enRevision(),
                MatriculaReingreso::PAGO_OBSERVADO => self::observado('Búscalo en la lista y corrígelo con el botón Editar', $reingreso),
                default => self::aviso('primary', 'Puedes matricularte en el ciclo I hasta el ' . $reingreso->fechaLimite() . '.', self::teFalta($reingreso) . ' Primero registra tu pago de matrícula: ' . self::soles($reingreso->montoMatricula()) . '.'),
            };
        }

        $matricula = $reingreso->matriculaVigente();
        if ($reingreso->estado() === MatriculaReingreso::MATRICULADO && $matricula->ciclo == 1) {
            $costo = dataPagoMatricula($reingreso->admitido->id_admitido, $matricula->id_matricula);
            if ($costo['deuda'] > 0) {
                return self::aviso('success', 'Ya estás matriculado en lo que te faltaba del ciclo I.', 'Tu costo por enseñanza es ' . self::soles($costo['monto_total']) . '.');
            }
        }

        return null;
    }

    /** @return array{color: string, titulo: string, texto: string}|null */
    public static function enMatricula(MatriculaReingreso $reingreso): ?array
    {
        if ($aviso = self::plazoVencido($reingreso)) {
            return $aviso;
        }
        if (!$reingreso->habilitada()) {
            return null;
        }

        return match ($reingreso->estadoPago()) {
            MatriculaReingreso::PAGO_VALIDADO => self::aviso('primary', self::teFalta($reingreso), 'Genera tu matrícula hasta el ' . $reingreso->fechaLimite() . '. Solo llevarás lo que te falta del ciclo I.'),
            MatriculaReingreso::PAGO_EN_REVISION => self::enRevision(),
            MatriculaReingreso::PAGO_OBSERVADO => self::observado('Entra a Pagos y corrígelo con el botón Editar', $reingreso),
            default => self::aviso('primary', self::teFalta($reingreso), 'Primero registra tu pago de matrícula en Pagos: ' . self::soles($reingreso->montoMatricula()) . '. Tienes hasta el ' . $reingreso->fechaLimite() . '.'),
        };
    }

    /**
     * Debajo de los montos del Estado de Cuenta: lo que debe de antes.
     *
     * @return array{color: string, titulo: string, texto: string}|null
     */
    public static function deudaAnterior(?DeudaAnterior $deuda): ?array
    {
        return $deuda
            ? self::aviso('warning', 'Debes ' . self::soles($deuda->monto()) . ' de antes de tu reingreso.', 'Es de la enseñanza del ' . $deuda->ciclos() . '. Comunícate con la Escuela de Posgrado para pagarlo.')
            : null;
    }

    /** Debajo de los montos del Estado de Cuenta: de qué es lo que paga, o por qué no debe nada. */
    public static function enEstadoDeCuenta(MatriculaReingreso $reingreso, ?DeudaAnterior $deuda): ?string
    {
        $matricula = $reingreso->matriculaVigente();

        return match (true) {
            $matricula?->ciclo == 1 => ($deuda ? 'Lo demás es' : 'Es') . ' la enseñanza de los ' . $matricula->cursos->sum('cursoProgramaPlan.curso.curso_credito') . ' créditos que llevas en el ciclo I.',
            $matricula !== null || $deuda !== null => null,
            $reingreso->aprobados()->isNotEmpty() => 'No debes nada: los cursos que ya aprobaste no se cobran de nuevo.',
            default => 'Todavía no debes nada.',
        };
    }

    /** Debajo de los conceptos de pago, cuando no puede elegir el de matrícula. */
    public static function notaConcepto(MatriculaReingreso $reingreso): ?string
    {
        return match (true) {
            $reingreso->habilitada() => $reingreso->conceptosHabilitados() ? null : 'Ya registraste tu pago de matrícula.',
            $reingreso->estado() === MatriculaReingreso::VENCIDA => 'Tu plazo para matricularte ya venció.',
            $reingreso->estado() === MatriculaReingreso::COMPLETO => 'La matrícula se habilita cuando Posgrado abra el ciclo ' . convertirNumeroARomano($reingreso->siguienteCiclo()) . '.',
            default => null,
        };
    }

    private static function plazoVencido(MatriculaReingreso $reingreso): ?array
    {
        if ($reingreso->estado() !== MatriculaReingreso::VENCIDA) {
            return null;
        }

        return self::aviso('danger', $reingreso->impedimento(), 'Comunícate con la Escuela de Posgrado para ampliarlo.');
    }

    private static function enRevision(): array
    {
        return self::aviso('warning', 'Tu pago de matrícula está en revisión.', 'Cuando Contabilidad lo valide podrás matricularte.');
    }

    private static function observado(string $como, MatriculaReingreso $reingreso): array
    {
        return self::aviso('danger', 'Tu pago de matrícula fue observado.', $como . '. Tienes hasta el ' . $reingreso->fechaLimite() . ' para matricularte.');
    }

    private static function teFalta(MatriculaReingreso $reingreso): string
    {
        $cursos = $reingreso->faltantes()->pluck('curso.curso_nombre');

        return ($cursos->count() == 1 ? 'Te falta 1 curso: ' : 'Te faltan ' . $cursos->count() . ' cursos: ') . $cursos->join(', ', ' y ') . '.';
    }

    public static function soles(float $monto): string
    {
        return 'S/. ' . number_format($monto, 2, ',', '.');
    }

    private static function aviso(string $color, string $titulo, string $texto): array
    {
        return compact('color', 'titulo', 'texto');
    }
}
