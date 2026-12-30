<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoEvaluacion;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Tramite\Requisito;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Lo último que una oficina le pidió corregir al estudiante y, si ya respondió, su respuesta. De aquí salen el formulario con que
 * corrige (solo lo observado), el correo, la comparación «Pediste / Envió» de la oficina y los avisos.
 *
 * Pide dos cosas distintas: reemplazar alguno de los PDF que adjuntó, o traer en físico documentos de su carpeta de ingreso.
 */
final class Pedido
{
    /** Las relaciones del expediente que lee: están todas en Expediente::DETALLE. */
    public const USA = ['tipo.requisitos', 'evaluaciones.area', 'movimientos.area', 'documentos.requisito', ...Estudios::USA];

    /**
     * @param  Collection<int, Requisito>  $requisitos  los PDF que tiene que reemplazar; vacía, si la oficina no marcó ninguno
     * @param  array<string, string>  $fisico  código => nombre completo de cada documento que tiene que traer
     */
    private function __construct(
        private readonly Expediente $expediente,
        private readonly Movimiento $movimiento,
        public readonly ?string $texto,
        public readonly Collection $requisitos,
        public readonly array $fisico,
    ) {
    }

    /** El último, esté respondido o no; null si nunca lo observaron. */
    public static function de(Expediente $expediente): ?self
    {
        $movimiento = $expediente->movimientos->sortBy('id_tramite_movimiento')->last(fn (Movimiento $m) => $m->accion === AccionMovimiento::Observar);

        if ($movimiento === null) {
            return null;
        }

        $datos = $movimiento->datos ?? [];
        $programa = $expediente->estudios()->programa;

        return new self(
            $expediente,
            $movimiento,
            // En los que se observaron antes de guardar los datos, el texto completo está en la revisión
            $movimiento->datos === null ? self::observacionGuardada($expediente, $movimiento) : ($datos['texto'] ?? null),
            $expediente->requisitosPedidos()->whereIn('codigo', $datos['requisitos'] ?? [])->values(),
            CarpetaDeIngreso::nombres($datos['fisico'] ?? [], $programa),
        );
    }

    /** El que todavía espera al estudiante. */
    public static function pendiente(Expediente $expediente): ?self
    {
        return $expediente->evaluaciones->contains(fn (Evaluacion $e) => $e->estado === EstadoEvaluacion::Observado) ? self::de($expediente) : null;
    }

    public function oficina(): string
    {
        return $this->movimiento->area?->nombre ?? 'Secretaría Académica';
    }

    public function cuando(): CarbonInterface
    {
        return $this->movimiento->created_at;
    }

    /** Lo hizo Secretaría antes de recibir la solicitud. */
    public function alRecibir(): bool
    {
        return $this->movimiento->area?->codigo === \App\Models\Tramite\Area::SECRETARIA;
    }

    /** No hay nada que subir: solo trae documentos en físico y avisa. */
    public function soloFisico(): bool
    {
        return $this->fisico !== [] && $this->requisitos->isEmpty();
    }

    /** Lo que el estudiante puede adjuntar: lo que la oficina marcó; si no marcó nada, cualquiera de sus documentos. */
    public function porAdjuntar(): Collection
    {
        return $this->soloFisico() ? collect() : ($this->requisitos->isEmpty() ? $this->expediente->requisitosPedidos() : $this->requisitos);
    }

    /**
     * "tu récord académico", "tu solicitud simple y tu récord académico" o, si no se marcó ninguno, "tu solicitud". Al personal,
     * con «su» o con el artículo ($posesivo null).
     */
    public function queCorregir(?string $posesivo = 'tu'): string
    {
        return $this->requisitos->isEmpty()
            ? ($posesivo ?? 'la').' solicitud'
            : Texto::enumerar($this->requisitos->map(fn (Requisito $r) => Texto::conArticulo($r->nombre, $posesivo)));
    }

    /** Cuando el estudiante ya respondió: el movimiento con que lo hizo. */
    public function respuesta(): ?Movimiento
    {
        return $this->expediente->movimientos
            ->first(fn (Movimiento $m) => $m->accion === AccionMovimiento::Subsanar && $m->id_tramite_movimiento > $this->movimiento->id_tramite_movimiento);
    }

    /** Lo que escribió al responder. */
    public function comentario(): ?string
    {
        return $this->respuesta()?->datos['comentario'] ?? null;
    }

    /** Los documentos en físico que dijo haber entregado: código => nombre completo. */
    public function entregados(): array
    {
        return array_intersect_key($this->fisico, array_flip($this->respuesta()?->datos['entregados'] ?? []));
    }

    /** Los PDF que mandó al responder, en su versión de ese momento. */
    public function enviados(): Collection
    {
        $codigos = $this->respuesta()?->datos['requisitos'] ?? [];

        return $this->expediente->documentos
            ->filter(fn ($documento) => $documento->vigente && in_array($documento->requisito->codigo, $codigos, true))
            ->values();
    }

    private static function observacionGuardada(Expediente $expediente, Movimiento $movimiento): ?string
    {
        return $expediente->evaluaciones->firstWhere('id_tramite_area', $movimiento->id_tramite_area)?->observacion;
    }
}
