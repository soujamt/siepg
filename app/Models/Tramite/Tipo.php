<?php

namespace App\Models\Tramite;

use App\Models\ConceptoPago;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tipo de constancia. El costo es el del concepto de pago de SIEPG vinculado.
 *
 * @property-read float|null $costo
 */
class Tipo extends Model
{
    protected $table = 'tramite_tipo';

    protected $primaryKey = 'id_tramite_tipo';

    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'id_concepto_pago',
        'activo',
        'orden',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'orden' => 'integer',
    ];

    public function conceptoPago(): BelongsTo
    {
        return $this->belongsTo(ConceptoPago::class, 'id_concepto_pago', 'id_concepto_pago');
    }

    /** Requisitos en el orden en que se piden. */
    public function requisitos(): BelongsToMany
    {
        return $this->belongsToMany(Requisito::class, 'tramite_tipo_requisito', 'id_tramite_tipo', 'id_tramite_requisito')
            ->withPivot('orden')
            ->orderByPivot('orden');
    }

    /** Áreas que evalúan el tipo, en paralelo. */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'tramite_tipo_area', 'id_tramite_tipo', 'id_tramite_area');
    }

    public function expedientes(): HasMany
    {
        return $this->hasMany(Expediente::class, 'id_tramite_tipo', 'id_tramite_tipo');
    }

    /** Tipos que el estudiante puede pedir: activos y con concepto de pago. */
    public function scopeDisponibles(Builder $query): void
    {
        $query->where('activo', true)->whereNotNull('id_concepto_pago')->orderBy('orden');
    }

    protected function costo(): Attribute
    {
        return Attribute::get(fn () => $this->conceptoPago ? (float) $this->conceptoPago->concepto_pago_monto : null);
    }

    /** Un tipo solo se activa si tiene concepto de pago activo, al menos un requisito y al menos un área que lo evalúe. */
    public function puedeActivarse(): bool
    {
        return $this->faltaParaActivar() === [];
    }

    /**
     * Lo que le falta para que los estudiantes puedan pedirlo, en palabras para el administrador.
     *
     * @return list<string>
     */
    public function faltaParaActivar(): array
    {
        return array_values(array_filter([
            match (true) {
                $this->conceptoPago === null => 'el concepto de pago',
                (int) $this->conceptoPago->concepto_pago_estado !== 1 => 'un concepto de pago activo en SIEPG',
                default => null,
            },
            $this->requisitos()->exists() ? null : 'al menos un requisito',
            $this->areas()->evaluadoras()->activas()->exists() ? null : 'un área que la evalúe',
        ]));
    }
}
