<?php

namespace App\Models\Tramite;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Datos que Administración registra para los documentos del trámite (tramite_ajuste), por clave:
 *   - director.nombre y director.cargo: a quién van los informes, y quién firma las constancias;
 *   - anio.{año}: el nombre oficial del año, que va en el encabezado de los informes de ese año.
 * Se leen con valor() y se guardan con guardar().
 */
class Ajuste extends Model
{
    public const DIRECTOR_NOMBRE = 'director.nombre';

    public const DIRECTOR_CARGO = 'director.cargo';

    /** Cargo cuando Administración no registró otro. */
    public const CARGO_DIRECTOR = 'Director(e) de la Escuela de Posgrado';

    protected $table = 'tramite_ajuste';

    protected $primaryKey = 'clave';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'clave',
        'valor',
        'actualizado_por',
    ];

    public static function valor(string $clave): ?string
    {
        $valor = static::query()->whereKey($clave)->value('valor');

        return is_string($valor) && trim($valor) !== '' ? $valor : null;
    }

    /** Guarda el valor; vacío lo borra. */
    public static function guardar(string $clave, ?string $valor, Usuario $usuario): void
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            static::query()->whereKey($clave)->delete();

            return;
        }

        static::query()->updateOrCreate(['clave' => $clave], ['valor' => $valor, 'actualizado_por' => $usuario->id_usuario]);
    }

    public static function claveDelAnio(int $anio): string
    {
        return "anio.{$anio}";
    }

    /** Nombre oficial del año, sin comillas: "Año de ..." */
    public static function nombreDelAnio(int $anio): ?string
    {
        return static::valor(static::claveDelAnio($anio));
    }

    public static function cargoDelDirector(): string
    {
        return static::valor(static::DIRECTOR_CARGO) ?? static::CARGO_DIRECTOR;
    }

    public function actualizadoPor()
    {
        return $this->belongsTo(Usuario::class, 'actualizado_por', 'id_usuario');
    }
}
