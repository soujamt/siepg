<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Informe que generó el sistema en la ruta del expediente: de Contabilidad (no adeudo o deuda) o de Coordinación
 * Académica (para Dirección). Lo crea App\Services\Tramite\Informes, que también arma su PDF.
 *
 * Guarda el texto y quién lo firma tal como eran ese día; ruta_pdf es relativa al disco privado del módulo.
 */
class Informe extends Model
{
    protected $table = 'tramite_informe';

    protected $primaryKey = 'id_tramite_informe';

    protected $fillable = [
        'id_tramite_expediente',
        'id_tramite_area',
        'id_tramite_evaluacion',
        'clase',
        'anio',
        'correlativo',
        'numero',
        'fecha',
        'para',
        'asunto',
        'referencia',
        'antecedentes',
        'analisis',
        'conclusion',
        'recomendacion',
        'monto_deuda',
        'cuadro',
        'firmado_por',
        'firmante_nombre',
        'firmante_documento',
        'firmante_cargo',
        'con_firma',
        'elaborado_por',
        'ruta_pdf',
    ];

    protected $casts = [
        'clase' => ClaseInforme::class,
        'anio' => 'integer',
        'correlativo' => 'integer',
        'fecha' => 'date',
        'monto_deuda' => 'decimal:2',
        'cuadro' => 'array',
        'con_firma' => 'boolean',
    ];

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'id_tramite_area', 'id_tramite_area');
    }

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class, 'id_tramite_evaluacion', 'id_tramite_evaluacion');
    }

    public function firmadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'firmado_por', 'id_usuario');
    }

    public function elaboradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'elaborado_por', 'id_usuario');
    }

    /** "Informe de no adeudo Nº 271/JBDP" */
    public function titulo(): string
    {
        return $this->clase->etiqueta().' Nº '.$this->numero;
    }

    /** "informe-271-jbdp.pdf" o "informe-012-2026-coord-epg.pdf" */
    public function nombreArchivo(): string
    {
        return 'informe-'.$this->slug().'.pdf';
    }

    /** "271-jbdp" o "012-2026-coord-epg": el número para nombres de archivo. */
    public function slug(): string
    {
        return Str::slug(str_replace('/', '-', $this->numero));
    }
}
