<?php

namespace App\Models\Tramite;

use App\Models\ConceptoPago;
use App\Services\Tramite\PlantillaConstancia;
use App\Services\Tramite\Texto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Tipo de constancia. El costo es el del concepto de pago de SIEPG vinculado.
 *
 * El color identifica a la constancia en todo el módulo (su tarjeta, los filtros y el gráfico de reportes) y no se
 * elige: a un tipo nuevo le toca el primero libre de COLORES.
 *
 * @property-read float|null $costo
 * @property-read string $serie   clase de tramite.css con su color en los reportes: .serie-1 a .serie-4, o .serie-otra
 * @property-read string $simbolo ícono, o el de por defecto si no tiene
 */
class Tipo extends Model
{
    /**
     * Colores de las constancias, en el orden en que se asignan. Son los del gráfico de reportes: se distinguen entre
     * sí también con daltonismo, por eso no hay más de cuatro.
     */
    public const COLORES = ['azul' => 'azul', 'morado' => 'morado', 'turquesa' => 'turquesa', 'naranja' => 'naranja'];

    /** El de la quinta constancia en adelante, cuando ya no quedan colores libres. */
    public const COLOR_DE_SOBRA = 'gris';

    /** Íconos que se pueden elegir en el editor (Tabler) => cómo se llama cada uno. El primero es el que lleva un tipo sin ícono. */
    public const ICONOS = [
        'certificate' => 'Certificado',
        'id' => 'Carné',
        'school' => 'Birrete',
        'wallet' => 'Billetera',
        'book-2' => 'Libro',
        'file-text' => 'Documento',
        'rosette-discount-check' => 'Insignia',
        'clipboard-check' => 'Portapapeles',
        'credit-card' => 'Tarjeta',
    ];

    /** Los que se guardaron con el nombre del juego de íconos anterior. */
    private const ICONOS_ANTERIORES = [
        'certification' => 'certificate',
        'user-id-card' => 'id',
        'book-open' => 'book-2',
        'file-detail' => 'file-text',
        'badge-check' => 'rosette-discount-check',
    ];

    protected $table = 'tramite_tipo';

    protected $primaryKey = 'id_tramite_tipo';

    protected $fillable = [
        'codigo',
        'sigla',
        'nombre',
        'descripcion',
        'plantilla',
        'icono',
        'color',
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

    /**
     * Áreas que evaluaban el tipo en el flujo anterior, en paralelo. Desde el flujo secuencial la ruta es la misma
     * para todos (App\Services\Tramite\Ruta) y esta relación ya no decide nada; queda por los datos guardados.
     */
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

    /** "Constancia de egresado": el concepto con el que se paga. */
    public function nombreDelConcepto(): string
    {
        return Texto::legible($this->conceptoPago?->concepto_pago);
    }

    protected function serie(): Attribute
    {
        return Attribute::get(fn () => self::serieDe($this->color));
    }

    /** La clase de un color: 'turquesa' → 'serie-3'. */
    public static function serieDe(?string $color): string
    {
        $lugar = array_search($color, array_values(self::COLORES), true);

        return $lugar === false ? 'serie-otra' : 'serie-'.($lugar + 1);
    }

    protected function simbolo(): Attribute
    {
        return Attribute::get(function () {
            $icono = self::ICONOS_ANTERIORES[$this->icono] ?? $this->icono;

            return isset(self::ICONOS[$icono]) ? $icono : array_key_first(self::ICONOS);
        });
    }

    /** El nombre sin "Constancia de", para los filtros y la leyenda del gráfico: "Constancia de no adeudo" → "No adeudo". */
    protected function corto(): Attribute
    {
        return Attribute::get(fn () => Str::ucfirst(trim(preg_replace('/^constancia\s+(de\s+)?/iu', '', (string) $this->nombre))) ?: (string) $this->nombre);
    }

    /** El primer color que no usa otro tipo; si ya están todos, el de sobra. */
    public static function colorLibre(?int $excepto = null): string
    {
        $usados = self::query()
            ->when($excepto, fn (Builder $q, int $id) => $q->whereKeyNot($id))
            ->whereNotNull('color')
            ->pluck('color')
            ->all();

        return collect(self::COLORES)->first(fn (string $color) => ! in_array($color, $usados, true)) ?? self::COLOR_DE_SOBRA;
    }

    /** Un tipo solo se activa si tiene concepto de pago activo y al menos un requisito. */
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
        ]));
    }

    /** Lo que va antes del número de su constancia: CNA816. Sin sigla, una C. */
    public function siglaDelNumero(): string
    {
        return filled($this->sigla) ? $this->sigla : 'C';
    }

    /** Texto de la constancia (después de «HACE CONSTAR QUE:»): el que editó Administración, o el predeterminado. */
    public function textoConstancia(): string
    {
        return filled($this->plantilla) ? $this->plantilla : PlantillaConstancia::predeterminada($this->codigo);
    }
}
