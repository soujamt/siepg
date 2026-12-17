<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Admitido;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Espera;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Solicitud de constancia de un estudiante. Los cambios de estado los hacen los servicios del módulo,
 * que además registran cada paso en el historial (movimientos).
 *
 * @property EstadoExpediente $estado
 */
class Expediente extends Model
{
    protected $table = 'tramite_expediente';

    protected $primaryKey = 'id_tramite_expediente';

    protected $fillable = [
        'codigo',
        'anio',
        'correlativo',
        'id_tramite_tipo',
        'id_persona',
        'id_admitido',
        'id_pago',
        'monto',
        'estado',
        'comentario',
        'finalidad',
        'recibido_at',
        'recibido_por',
        'conforme_at',
        'informado_at',
        'informado_por',
        'emitido_at',
        'firmado_at',
        'firmado_por',
        'entregado_at',
        'entregado_por',
        'entregado_a',
        'anulado_at',
        'anulado_por',
        'motivo_anulacion',
    ];

    protected $attributes = [
        'estado' => 'registrado',
    ];

    protected $casts = [
        'anio' => 'integer',
        'correlativo' => 'integer',
        'monto' => 'decimal:2',
        'estado' => EstadoExpediente::class,
        'recibido_at' => 'datetime',
        'conforme_at' => 'datetime',
        'informado_at' => 'datetime',
        'emitido_at' => 'datetime',
        'firmado_at' => 'datetime',
        'entregado_at' => 'datetime',
        'anulado_at' => 'datetime',
        'espera_desde' => 'datetime',
    ];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(Tipo::class, 'id_tramite_tipo', 'id_tramite_tipo');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function admitido(): BelongsTo
    {
        return $this->belongsTo(Admitido::class, 'id_admitido', 'id_admitido');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    /** Todas las versiones de los archivos, incluso las reemplazadas al subsanar. */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    /** La versión actual de cada requisito. */
    public function documentosVigentes(): HasMany
    {
        return $this->documentos()->where('vigente', true);
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    /** Historial, del más antiguo al más reciente. */
    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class, 'id_tramite_expediente', 'id_tramite_expediente')
            ->orderBy('created_at')
            ->orderBy('id_tramite_movimiento');
    }

    /** Informes de Contabilidad y Coordinación, del más antiguo al más reciente. */
    public function informes(): HasMany
    {
        return $this->hasMany(Informe::class, 'id_tramite_expediente', 'id_tramite_expediente')
            ->orderBy('created_at')
            ->orderBy('id_tramite_informe');
    }

    public function constancia(): HasOne
    {
        return $this->hasOne(Constancia::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'recibido_por', 'id_usuario');
    }

    public function firmadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'firmado_por', 'id_usuario');
    }

    public function entregadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'entregado_por', 'id_usuario');
    }

    public function informadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'informado_por', 'id_usuario');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulado_por', 'id_usuario');
    }

    public function scopeDelEstudiante(Builder $query, int $idPersona): void
    {
        $query->where('id_persona', $idPersona);
    }

    /** Los del estudiante que esperan algo de él: corregir una observación, pagar su deuda o recoger la constancia. */
    public function scopeEsperanAlEstudiante(Builder $query, int $idPersona): void
    {
        $query->delEstudiante($idPersona)->enEstado([EstadoExpediente::Observado, EstadoExpediente::ConDeuda, EstadoExpediente::Listo]);
    }

    /**
     * Expedientes que el usuario puede ver: la misma regla que ExpedientePolicy::view, para los listados.
     * El estudiante, los suyos; Secretaría y Administración, todos; las áreas que evalúan, los derivados a ellas.
     */
    public function scopeVisiblesPara(Builder $query, Usuario|UsuarioEstudiante $usuario): void
    {
        if ($usuario instanceof UsuarioEstudiante) {
            $query->delEstudiante((int) $usuario->id_persona);

            return;
        }

        $areas = app(AreasDelUsuario::class);

        if ($areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION)) {
            return;
        }

        $query->whereHas('evaluaciones', fn (Builder $q) => $q->whereIn('id_tramite_area', $areas->evaluadoras($usuario)));
    }

    /** @param  EstadoExpediente|list<EstadoExpediente>  $estados */
    public function scopeEnEstado(Builder $query, EstadoExpediente|array $estados): void
    {
        $estados = is_array($estados) ? $estados : [$estados];
        $query->whereIn('estado', array_map(fn (EstadoExpediente $estado) => $estado->value, $estados));
    }

    /** Ni entregados ni anulados. */
    public function scopeAbiertos(Builder $query): void
    {
        $query->enEstado(EstadoExpediente::abiertos());
    }

    /**
     * Los que retienen su pago: todos menos los anulados, cuyo pago queda libre para otra solicitud.
     * En la base de datos es la columna calculada id_pago_vigente, con índice único.
     */
    public function scopeConPagoVigente(Builder $query): void
    {
        $query->where('estado', '!=', EstadoExpediente::Anulado->value);
    }

    /**
     * Agrega espera_desde: cuándo entró a su estado actual, según el último movimiento que lo cambió
     * (una conformidad que no cierra la evaluación no cambia el estado y no cuenta). Ver espera().
     */
    public function scopeConEspera(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        $query->addSelect(['espera_desde' => Movimiento::query()
            ->select('tramite_movimiento.created_at')
            ->whereColumn('tramite_movimiento.id_tramite_expediente', 'tramite_expediente.id_tramite_expediente')
            ->whereColumn('tramite_movimiento.estado_nuevo', 'tramite_expediente.estado')
            ->where(fn (Builder $q) => $q
                ->whereNull('tramite_movimiento.estado_anterior')
                ->orWhereColumn('tramite_movimiento.estado_anterior', '!=', 'tramite_movimiento.estado_nuevo'))
            ->orderByDesc('tramite_movimiento.id_tramite_movimiento')
            ->limit(1),
        ]);
    }

    /** Busca por número de expediente, nombre o documento del estudiante. */
    public function scopeBuscar(Builder $query, ?string $texto): void
    {
        $texto = trim((string) $texto);

        if ($texto === '') {
            return;
        }

        $query->where(function (Builder $query) use ($texto) {
            $query->where('codigo', 'like', "%{$texto}%")
                ->orWhereHas('persona', fn (Builder $q) => $q
                    ->where('nombre_completo', 'like', "%{$texto}%")
                    ->orWhere('numero_documento', 'like', "%{$texto}%"));
        });
    }

    /**
     * Requisitos que se le pidieron al registrar (los de sus documentos), en el orden del tipo.
     * Si después Administración cambia los requisitos del tipo, el expediente sigue con los suyos al subsanar.
     *
     * @return Collection<int, Requisito>
     */
    public function requisitosPedidos(): Collection
    {
        $this->loadMissing('documentos.requisito', 'tipo.requisitos');
        $orden = $this->tipo->requisitos->pluck('id_tramite_requisito')->flip();

        return $this->documentos->where('vigente', true)
            ->pluck('requisito')
            ->unique('id_tramite_requisito')
            ->sortBy(fn (Requisito $requisito) => [$orden[$requisito->id_tramite_requisito] ?? PHP_INT_MAX, $requisito->id_tramite_requisito])
            ->values()
            ->toBase();
    }

    /** Carga lo que muestran las pantallas de detalle (componentes x-tramite.expediente.*). */
    public function cargarDetalle(): static
    {
        return $this->load([
            'tipo.requisitos',
            'persona',
            'admitido.programa_proceso.programa_plan.programa',
            'pago.concepto_pago',
            'evaluaciones.area',
            'documentos.requisito',
            'movimientos',
            'constancia',
            'informes',
        ]);
    }

    /** Programa del estudiante en este trámite. Usa admitido.programa_proceso.programa_plan.programa. */
    public function nombrePrograma(): string
    {
        return self::formatearPrograma($this->admitido?->programa_proceso?->programa_plan?->programa);
    }

    /**
     * "MAESTRIA" + "CIENCIAS AGRICOLAS" + mención → "Maestria en Ciencias Agricolas, mención Agricultura Sostenible".
     * SIEPG guarda los nombres en mayúsculas y sin tildes.
     */
    public static function formatearPrograma(?Programa $programa): string
    {
        if ($programa === null) {
            return '—';
        }

        $titulo = fn (?string $texto) => preg_replace_callback('/\b(En|De|Del|La|Las|Los|Y|E)\b/u',
            fn (array $m) => mb_strtolower($m[0]), mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE));

        $nombre = ucfirst($titulo("{$programa->programa} en {$programa->subprograma}"));

        return $programa->mencion ? "{$nombre}, mención {$titulo($programa->mencion)}" : $nombre;
    }

    /** Quién tiene el expediente ahora, para las bandejas: cada estado lo tiene una sola área o el estudiante. */
    public function enManosDe(): string
    {
        return match ($this->estado) {
            EstadoExpediente::Registrado, EstadoExpediente::PorEmitir, EstadoExpediente::Listo => 'Secretaría',
            EstadoExpediente::RevisionAcademica, EstadoExpediente::EnInforme => 'Coordinación Académica',
            EstadoExpediente::RevisionPagos => 'Contabilidad',
            EstadoExpediente::Observado, EstadoExpediente::ConDeuda => 'Estudiante',
            EstadoExpediente::Emitido => 'Firma del director',
            EstadoExpediente::Entregado, EstadoExpediente::Anulado => '—',
        };
    }

    /** Quién lo tiene, para el personal: "Secretaría Académica", "El estudiante, para corregir", "Finalizado". */
    public function loTiene(): string
    {
        return match ($this->estado) {
            EstadoExpediente::Registrado, EstadoExpediente::PorEmitir, EstadoExpediente::Listo => 'Secretaría Académica',
            EstadoExpediente::RevisionAcademica, EstadoExpediente::EnInforme => 'Coordinación Académica',
            EstadoExpediente::RevisionPagos => 'Contabilidad',
            EstadoExpediente::Observado => 'El estudiante, para corregir',
            EstadoExpediente::ConDeuda => 'El estudiante, para pagar',
            EstadoExpediente::Emitido => 'Secretaría · en firma del director',
            EstadoExpediente::Entregado, EstadoExpediente::Anulado => 'Finalizado',
        };
    }

    /**
     * Días hábiles en el paso actual; null si ya terminó (entregado o anulado).
     * Usa espera_desde (scopeConEspera) o, en el detalle, los movimientos cargados.
     */
    public function espera(): ?Espera
    {
        if ($this->estado->esFinal()) {
            return null;
        }

        $desde = array_key_exists('espera_desde', $this->attributes)
            ? $this->espera_desde
            : ($this->relationLoaded('movimientos') ? $this->movimientos
                ->sortByDesc('id_tramite_movimiento')
                ->first(fn (Movimiento $m) => $m->estado_nuevo === $this->estado && $m->estado_anterior !== $m->estado_nuevo)
                ?->created_at : null);

        return Espera::desde($desde ?? $this->created_at);
    }

    /** Días hábiles entre el registro y el cierre (entregado o anulado); null si sigue abierto. */
    public function duracion(): ?int
    {
        $fin = $this->entregado_at ?? $this->anulado_at;

        return $fin ? (int) $this->created_at->copy()->startOfDay()->diffInWeekdays($fin->copy()->startOfDay()) : null;
    }

    /** Revisión del área en este expediente, si se le derivó. Usa evaluaciones.area. */
    public function revisionDe(string $codigoArea): ?Evaluacion
    {
        return $this->evaluaciones->first(fn (Evaluacion $evaluacion) => $evaluacion->area->codigo === $codigoArea);
    }
}
