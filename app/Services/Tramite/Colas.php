<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Colas de trabajo del personal: los expedientes que esperan un paso del usuario.
 * Las usan las pestañas de la bandeja, el menú lateral, la campanita y el inicio del personal.
 */
class Colas
{
    /** clave => [texto, ícono, sección de la bandeja donde está su pestaña, qué son] */
    public const COLAS = [
        'recibir' => ['Por recibir', 'inbox', 'recepcion', 'Solicitudes nuevas'],
        'emitir' => ['Por emitir', 'file-certificate', 'recepcion', 'Con los dos informes'],
        'firma' => ['En firma', 'signature', 'recepcion', 'Llevadas al director'],
        'entregar' => ['Por entregar', 'package', 'recepcion', 'Firmadas: falta que las recojan'],
        'revisar' => ['Por revisar', 'clipboard-check', 'evaluacion', 'Es tu turno en la ruta'],
        'informar' => ['Por informar', 'file-text', 'evaluacion', 'Ya pasaron por Contabilidad'],
    ];

    /**
     * Expedientes que el área del usuario devolvió al estudiante y esperan que él actúe: no son trabajo pendiente,
     * pero el menú, el inicio y la bandeja los muestran para seguirlos.
     * clave => [texto, sección de la bandeja, qué son, área, estado de su revisión]
     */
    public const SEGUIMIENTO = [
        'observados' => ['Esperan corrección', 'evaluacion', 'Los observaste tú', Area::COORDINACION, EstadoEvaluacion::Observado],
        'con_deuda' => ['Con deuda', 'evaluacion', 'Les informaste un saldo', Area::CONTABILIDAD, EstadoEvaluacion::ConDeuda],
    ];

    /** Lo que dice el botón de sus filas. En firma no se hace nada desde la bandeja: se espera al director. */
    public const HACER = [
        'recibir' => 'Revisar',
        'emitir' => 'Emitir',
        'firma' => 'Ver',
        'entregar' => 'Entregar',
        'revisar' => 'Revisar',
        'informar' => 'Informar',
    ];

    /** Sección de la bandeja => habilidad que da acceso. */
    private const SECCIONES = [
        'recepcion' => 'tramite.recepcion',
        'evaluacion' => 'tramite.evaluacion',
    ];

    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    /**
     * Colas que atiende el usuario, en orden.
     *
     * @return list<string>
     */
    public function del(Usuario $usuario): array
    {
        $secciones = array_filter(self::SECCIONES, fn (string $habilidad) => Gate::forUser($usuario)->allows($habilidad));
        $colas = array_filter(self::COLAS, fn (array $cola) => isset($secciones[$cola[2]]));

        // El informe es solo de Coordinación; Contabilidad no lo ve en su bandeja
        if (! $this->areas->perteneceA($usuario, Ruta::INFORME)) {
            unset($colas['informar']);
        }

        return array_keys($colas);
    }

    /** Filtro de una cola, para ->tap() sobre una consulta de expedientes. */
    public function filtro(string $clave, Usuario $usuario): Closure
    {
        return match ($clave) {
            'recibir' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Registrado),
            'emitir' => fn (Builder $q) => $q->enEstado(EstadoExpediente::PorEmitir),
            'firma' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Emitido),
            'entregar' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Listo),
            'revisar' => $this->porRevisar($usuario),
            'informar' => $this->areas->perteneceA($usuario, Ruta::INFORME)
                ? fn (Builder $q) => $q->enEstado(EstadoExpediente::EnInforme)
                : fn (Builder $q) => $q->whereRaw('1 = 0'),
        };
    }

    /** Filtro de todas las colas del usuario juntas. Sin colas, no deja pasar ninguno. */
    public function todas(Usuario $usuario): Closure
    {
        $filtros = array_map(fn (string $clave) => $this->filtro($clave, $usuario), $this->del($usuario));

        return function (Builder $q) use ($filtros) {
            if ($filtros === []) {
                $q->whereRaw('1 = 0');

                return;
            }

            $q->where(function (Builder $q) use ($filtros) {
                foreach ($filtros as $filtro) {
                    $q->orWhere(fn (Builder $una) => $una->tap($filtro));
                }
            });
        };
    }

    /**
     * Cada cola y cada seguimiento del usuario: cuántos hay y si alguno ya lleva Espera::ALERTA días hábiles o más.
     *
     * @return array<string, array{cantidad: int, tarde: bool}>
     */
    public function resumen(Usuario $usuario): array
    {
        $resumen = [];

        foreach ([...$this->del($usuario), ...$this->seguimientoDe($usuario)] as $clave) {
            $filtro = isset(self::COLAS[$clave]) ? $this->filtro($clave, $usuario) : $this->filtroSeguimiento($clave, $usuario);
            $fila = DB::query()
                ->fromSub(Expediente::query()->visiblesPara($usuario)->tap($filtro)->conEspera(), 'cola')
                ->selectRaw('COUNT(*) AS cantidad, MIN(COALESCE(espera_desde, created_at)) AS desde')
                ->first();

            $resumen[$clave] = [
                'cantidad' => (int) $fila->cantidad,
                'tarde' => $fila->desde !== null && Espera::desde(Carbon::parse($fila->desde))->tarde(),
            ];
        }

        return $resumen;
    }

    /**
     * Cuántos expedientes hay en cada cola del usuario.
     *
     * @return array<string, int>
     */
    public function contar(Usuario $usuario): array
    {
        return array_intersect_key(array_map(fn (array $una) => $una['cantidad'], $this->resumen($usuario)), self::COLAS);
    }

    /**
     * Las bandejas del menú lateral con sus colas, en orden. «tuya»: espera un paso del usuario; si no, espera al
     * estudiante. El reloj (tarde) es solo de las suyas.
     *
     * @return array<string, list<array{clave: string, texto: string, cantidad: int, tuya: bool, tarde: bool}>>
     */
    public function menu(Usuario $usuario): array
    {
        $menu = [];

        foreach ($this->resumen($usuario) as $clave => $una) {
            $tuya = isset(self::COLAS[$clave]);
            $menu[$tuya ? self::COLAS[$clave][2] : self::SEGUIMIENTO[$clave][1]][] = [
                'clave' => $clave,
                'texto' => $tuya ? self::COLAS[$clave][0] : self::SEGUIMIENTO[$clave][0],
                'cantidad' => $una['cantidad'],
                'tuya' => $tuya,
                'tarde' => $tuya && $una['tarde'],
            ];
        }

        return $menu;
    }

    /**
     * Pendientes de cada bandeja del menú: la suma de sus colas.
     *
     * @return array{recepcion: int, evaluacion: int}
     */
    public function porBandeja(Usuario $usuario): array
    {
        $pendientes = array_fill_keys(array_keys(self::SECCIONES), 0);

        foreach ($this->contar($usuario) as $clave => $cantidad) {
            $pendientes[self::COLAS[$clave][2]] += $cantidad;
        }

        return $pendientes;
    }

    /** La que se abre al entrar a la bandeja: la primera de sus colas en esa sección que tiene algo o, sin trabajo, la primera. */
    public function alEntrar(Usuario $usuario, string $seccion): ?string
    {
        $colas = $this->menu($usuario)[$seccion] ?? [];

        foreach ($colas as $una) {
            if ($una['tuya'] && $una['cantidad'] > 0) {
                return $una['clave'];
            }
        }

        return $colas[0]['clave'] ?? null;
    }

    /**
     * El que sigue después de atender uno: el que más espera en la misma cola o, si ya no queda ninguno, en otra de las suyas de esa
     * bandeja. En firma no hay nada que hacer hasta que vuelva del director, así que no cuenta.
     *
     * @return array{clave: string, cantidad: int, expediente: Expediente}|null
     */
    public function siguiente(Usuario $usuario, string $clave): ?array
    {
        $deLaBandeja = array_filter($this->del($usuario), fn (string $una) => $una !== 'firma' && self::COLAS[$una][2] === self::COLAS[$clave][2]);

        foreach (array_unique([...array_intersect([$clave], $deLaBandeja), ...$deLaBandeja]) as $una) {
            $cola = fn () => Expediente::query()->visiblesPara($usuario)->tap($this->filtro($una, $usuario));

            if ($cantidad = $cola()->count()) {
                return ['clave' => $una, 'cantidad' => $cantidad, 'expediente' => $cola()->conEspera()->with('persona')->orderBy('espera_desde')->orderBy('id_tramite_expediente')->first()];
            }
        }

        return null;
    }

    /**
     * Seguimientos del usuario (SEGUIMIENTO), según sus áreas, en orden.
     *
     * @return list<string>
     */
    public function seguimientoDe(Usuario $usuario): array
    {
        return array_keys(array_filter(self::SEGUIMIENTO, fn (array $s) => $this->areas->perteneceA($usuario, $s[3])));
    }

    /**
     * Filtro de un seguimiento: los expedientes abiertos cuya revisión por su área quedó en ese estado.
     * Al anular, la revisión conserva su resultado para el historial, pero ya no se espera nada del estudiante.
     */
    public function filtroSeguimiento(string $clave, Usuario $usuario): Closure
    {
        $revisados = $this->revisadosPorMiArea($usuario, self::SEGUIMIENTO[$clave][4]);

        return fn (Builder $q) => $q->abiertos()->tap($revisados);
    }

    /** Expedientes cuya revisión por alguna de las áreas del usuario está en ese estado. */
    public function revisadosPorMiArea(Usuario $usuario, EstadoEvaluacion $estado): Closure
    {
        $areas = $this->areas->evaluadoras($usuario);

        return fn (Builder $q) => $q->whereHas('evaluaciones', fn (Builder $e) => $e
            ->whereIn('id_tramite_area', $areas)
            ->where('estado', $estado->value));
    }

    /** Los que están en la revisión de alguna de las áreas del usuario: es su turno en la ruta. */
    private function porRevisar(Usuario $usuario): Closure
    {
        $estados = $this->areas->de($usuario)->keys()
            ->map(fn (string $codigo) => Ruta::estadoDe($codigo))
            ->filter()
            ->values()
            ->all();

        return $estados === []
            ? fn (Builder $q) => $q->whereRaw('1 = 0')
            : fn (Builder $q) => $q->enEstado($estados);
    }
}
