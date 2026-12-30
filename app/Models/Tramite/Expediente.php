<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Admitido;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\CuentaNueva;
use App\Services\Tramite\DiasHabiles;
use App\Services\Tramite\Espera;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Texto;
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
    /** Lo que muestran las pantallas de un expediente (componentes x-tramite.expediente.*) y lo que se lee de él. */
    public const DETALLE = [
        'tipo.requisitos',
        'persona',
        ...Estudios::USA,
        'pago.concepto_pago',
        'evaluaciones.area',
        'documentos.requisito',
        'movimientos.area',
        'constancia',
        'informes.area',
    ];

    protected $table = 'tramite_expediente';

    protected $primaryKey = 'id_tramite_expediente';

    protected $fillable = [
        'codigo',
        'anio',
        'correlativo',
        'id_tramite_tipo',
        'id_persona',
        'id_admitido',
        'id_tramite_programa_declarado',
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

    /** El que declaró, en una cuenta nueva: entonces no hay admitido. */
    public function programaDeclarado(): BelongsTo
    {
        return $this->belongsTo(ProgramaDeclarado::class, 'id_tramite_programa_declarado', 'id_tramite_programa_declarado');
    }

    /** Su programa, su código y cuándo ingresó. Usa Estudios::USA. */
    public function estudios(): Estudios
    {
        return Estudios::de($this);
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

    /** Lo último que pasó: para las bandejas, que dicen si el estudiante acaba de responder. */
    public function ultimoMovimiento(): HasOne
    {
        return $this->hasOne(Movimiento::class, 'id_tramite_expediente', 'id_tramite_expediente')->latestOfMany('id_tramite_movimiento');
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

    /**
     * Busca por el nombre, el documento o el código del estudiante, por el número de expediente o por el de la constancia. Cada
     * palabra puede estar en cualquier lugar: SIEPG guarda los apellidos primero y aquí se leen los nombres primero. En el nombre
     * da igual escribir «Muñoz» o «munoz».
     */
    public function scopeBuscar(Builder $query, ?string $texto): void
    {
        foreach (preg_split('/\s+/u', trim((string) $texto), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $parecido = '%'.addcslashes($palabra, '%_\\').'%';

            $query->where(fn (Builder $q) => $q
                ->where($query->qualifyColumn('codigo'), 'like', $parecido)
                ->orWhereHas('persona', fn (Builder $p) => $p
                    ->whereRaw('nombre_completo COLLATE utf8mb4_unicode_ci LIKE ?', [$parecido])
                    ->orWhere('numero_documento', 'like', $parecido))
                ->orWhereHas('admitido', fn (Builder $a) => $a->where('admitido_codigo', 'like', $parecido))
                ->orWhereHas('programaDeclarado', fn (Builder $p) => $p->where('codigo', 'like', $parecido))
                ->orWhereHas('constancia', fn (Builder $c) => $c->where('numero', 'like', $parecido)));
        }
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

    public function cargarDetalle(): static
    {
        return $this->load(self::DETALLE);
    }

    /** "Ana María Prueba Estudiante": los nombres primero (SIEPG guarda los apellidos primero). Usa persona. */
    public function nombreEstudiante(): string
    {
        return self::nombreDe($this->persona);
    }

    public static function nombreDe(?Persona $persona): string
    {
        $partes = array_filter([$persona?->nombre, $persona?->apellido_paterno, $persona?->apellido_materno], 'filled');

        return Texto::titulo($partes !== [] ? implode(' ', $partes) : $persona?->nombre_completo);
    }

    /** "Ana María": para decirle por su nombre en una frase. */
    public function nombreCorto(): string
    {
        return Texto::titulo($this->persona?->nombre ?: strtok((string) $this->persona?->nombre_completo, ' '));
    }

    /** La recogió el mismo estudiante, y no otra persona en su nombre. */
    public function entregadaAlTitular(): bool
    {
        $a = mb_strtolower(trim((string) $this->entregado_a));

        return $a !== '' && in_array($a, [mb_strtolower($this->nombreEstudiante()), mb_strtolower(trim((string) $this->persona?->nombre_completo))], true);
    }

    /** Programa del estudiante en este trámite. Usa Estudios::USA. */
    public function nombrePrograma(): string
    {
        return $this->estudios()->nombre();
    }

    /**
     * "MAESTRIA" + "CIENCIAS AGRICOLAS" + mención → "Maestría en Ciencias Agrícolas, mención Agricultura Sostenible".
     * SIEPG guarda los nombres en mayúsculas y sin tildes.
     */
    public static function formatearPrograma(?Programa $programa): string
    {
        if ($programa === null) {
            return '—';
        }

        $titulo = fn (?string $texto) => preg_replace_callback('/\b(En|De|Del|La|Las|Los|Y|E|Para)\b/u',
            fn (array $m) => mb_strtolower($m[0]), mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE));

        $nombre = ucfirst($titulo("{$programa->programa} en {$programa->subprograma}"));

        return Texto::conTildes($programa->mencion ? "{$nombre}, mención {$titulo($programa->mencion)}" : $nombre);
    }

    /** Área que lo anuló (Secretaría o Administración), según su historial; null si no está anulado. Usa movimientos. */
    public function areaQueAnulo(): ?Area
    {
        return $this->movimientos->firstWhere('accion', AccionMovimiento::Anular)?->area;
    }

    /** Se anuló porque se cerró la cuenta con que se pidió (CuentaNueva). Usa movimientos. */
    public function seCerroSuCuenta(): bool
    {
        return $this->estado === EstadoExpediente::Anulado
            && ($this->movimientos->last(fn (Movimiento $m) => $m->accion === AccionMovimiento::Anular)?->datos['cuenta'] ?? null) === 'cerrada';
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

    /** Quién lo tiene: la oficina o "Estudiante"; null si ya terminó. */
    public function quienLoTiene(): ?string
    {
        return match ($this->estado) {
            EstadoExpediente::Registrado, EstadoExpediente::PorEmitir, EstadoExpediente::Emitido, EstadoExpediente::Listo => 'Secretaría Académica',
            EstadoExpediente::RevisionAcademica, EstadoExpediente::EnInforme => 'Coordinación Académica',
            EstadoExpediente::RevisionPagos => 'Contabilidad',
            EstadoExpediente::Observado, EstadoExpediente::ConDeuda => 'Estudiante',
            EstadoExpediente::Entregado, EstadoExpediente::Anulado => null,
        };
    }

    /** Lo mismo, para la columna de una bandeja: "Contabilidad", "Estudiante, con deuda", "Ya se entregó". */
    public function loTiene(): string
    {
        return match ($this->estado) {
            EstadoExpediente::Observado => 'Estudiante, observado',
            EstadoExpediente::ConDeuda => 'Estudiante, con deuda',
            EstadoExpediente::Entregado => 'Ya se entregó',
            EstadoExpediente::Anulado => 'Se anuló',
            default => $this->quienLoTiene(),
        };
    }

    /**
     * En una bandeja, qué tiene de distinto: que hay que comprobar sus datos (CuentaNueva) o lo que acaba de responder el estudiante.
     * Usa ultimoMovimiento y Estudios::USA.
     */
    public function nota(): ?string
    {
        $ultimo = $this->ultimoMovimiento;
        $respondio = match ($ultimo?->accion) {
            AccionMovimiento::Subsanar => ($ultimo->datos['entregados'] ?? []) !== [] && ($ultimo->datos['requisitos'] ?? []) === []
                ? 'Avisó que los entregó'
                : 'Corrigió lo que observaste',
            AccionMovimiento::AvisarPago => 'Avisó que ya pagó',
            default => null,
        };
        $cuenta = $this->estado === EstadoExpediente::Registrado ? CuentaNueva::de($this) : null;
        $comprobar = $cuenta ? ($cuenta->esNueva() ? 'Cuenta nueva' : 'Programa por comprobar') : null;

        return $comprobar && $respondio ? $comprobar.' · '.Texto::minuscula($respondio) : $comprobar ?? $respondio;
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

        return $fin ? DiasHabiles::entre($this->created_at, $fin) : null;
    }

    /** Revisión del área en este expediente, si se le derivó. Usa evaluaciones.area. */
    public function revisionDe(string $codigoArea): ?Evaluacion
    {
        return $this->evaluaciones->first(fn (Evaluacion $evaluacion) => $evaluacion->area->codigo === $codigoArea);
    }
}
