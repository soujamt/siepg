<?php

namespace App\Services\Tramite;

use App\Models\Admitido;
use App\Models\Programa;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\ProgramaDeclarado;
use Illuminate\Support\Collection;

/**
 * Lo que estudió quien pide la constancia: su programa, su código y cuándo ingresó. Casi siempre sale de su admisión en SIEPG; quien estudió
 * antes de SIEPG lo declaró al crear su cuenta (ProgramaDeclarado) y Secretaría lo comprueba con su récord.
 *
 * Todo el módulo lo lee de aquí: así una solicitud se atiende, se informa y se imprime igual, venga de donde venga.
 */
final class Estudios
{
    /** Las relaciones del expediente que lee. */
    public const USA = ['admitido.programa_proceso.programa_plan.programa', 'programaDeclarado.programa'];

    private function __construct(
        /** El de SIEPG; null si no se sabe o si es uno que escribió y todavía no está en la lista. */
        public readonly ?Programa $programa,
        public readonly ?Admitido $admitido,
        public readonly ?ProgramaDeclarado $declarado,
    ) {
    }

    public static function de(Expediente $expediente): self
    {
        return $expediente->id_tramite_programa_declarado !== null && $expediente->programaDeclarado !== null
            ? self::deDeclarado($expediente->programaDeclarado)
            : self::deAdmitido($expediente->admitido);
    }

    public static function deAdmitido(?Admitido $admitido): self
    {
        return new self($admitido?->programa_proceso?->programa_plan?->programa, $admitido, null);
    }

    public static function deDeclarado(ProgramaDeclarado $declarado): self
    {
        return new self($declarado->programa, null, $declarado);
    }

    /**
     * Todos los de una persona, para que elija de cuál pide la constancia: primero el que lleva ahora y los demás de SIEPG, del último al
     * primero; después, los que agregó.
     *
     * @return Collection<int, self>
     */
    public static function dePersona(int $idPersona): Collection
    {
        return Admitido::query()
            ->where('id_persona', $idPersona)
            ->with('programa_proceso.programa_plan.programa', 'programa_proceso.admision')
            ->orderByRaw('admitido_estado = 1 desc')
            ->orderByDesc('id_admitido')
            ->get()
            ->toBase()
            ->map(fn (Admitido $admitido) => self::deAdmitido($admitido))
            ->concat(ProgramaDeclarado::query()
                ->where('id_persona', $idPersona)
                ->vigentes()
                ->with('programa')
                ->orderByDesc('id_tramite_programa_declarado')
                ->get()
                ->toBase()
                ->map(fn (ProgramaDeclarado $declarado) => self::deDeclarado($declarado)));
    }

    /** "a12" o "d3": para elegirlo en un formulario. */
    public function clave(): string
    {
        return $this->declarado ? 'd'.$this->declarado->getKey() : 'a'.$this->admitido?->getKey();
    }

    /** "Maestría en Gestión Pública, mención Gestión de Proyectos"; el que escribió, tal cual, si no está en SIEPG. */
    public function nombre(): string
    {
        return $this->programa === null && filled($this->declarado?->programa_escrito)
            ? $this->declarado->programa_escrito
            : Expediente::formatearPrograma($this->programa);
    }

    public function codigo(): ?string
    {
        return trim((string) ($this->declarado ? $this->declarado->codigo : $this->admitido?->admitido_codigo)) ?: null;
    }

    /** "2024-I" o, si lo declaró, solo el año: "2021". Null si no se sabe. */
    public function ingreso(): ?string
    {
        return $this->declarado
            ? ($this->declarado->anio ? (string) $this->declarado->anio : null)
            : ConstanciaPdf::periodo($this->admitido?->programa_proceso?->admision?->admision);
    }

    /** "2021": el año en que ingresó. */
    public function anio(): ?string
    {
        return substr((string) $this->ingreso(), 0, 4) ?: null;
    }

    /**
     * Lo que hace falta para la constancia y no se sabe todavía: 'programa', 'codigo'. Solo en los que declaró: los de SIEPG los completa
     * Administración, como siempre.
     *
     * @return list<string>
     */
    public function falta(): array
    {
        return $this->declarado === null ? [] : array_keys(array_filter([
            'programa' => $this->programa === null,
            'codigo' => $this->codigo() === null,
        ]));
    }

    /** Lo declaró y Secretaría todavía no lo compara con su récord. */
    public function porComprobar(): bool
    {
        return $this->declarado !== null && $this->declarado->comprobado_at === null;
    }
}
