<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Colas de trabajo del personal: los expedientes que esperan un paso del usuario.
 * Las usan las pestañas de la bandeja, los contadores del menú y el inicio del personal.
 */
class Colas
{
    /** clave => [texto, ícono, sección de la bandeja donde está su pestaña] */
    public const COLAS = [
        'recibir' => ['Por recibir', 'inbox', 'recepcion'],
        'emitir' => ['Por emitir', 'file-detail', 'recepcion'],
        'firma' => ['En firma', 'pencil', 'recepcion'],
        'entregar' => ['Por entregar', 'package', 'recepcion'],
        'pendientes' => ['Por evaluar', 'clipboard-detail', 'evaluacion'],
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

        return array_keys(array_filter(self::COLAS, fn (array $cola) => isset($secciones[$cola[2]])));
    }

    /** Filtro de una cola, para ->tap() sobre una consulta de expedientes. */
    public function filtro(string $clave, Usuario $usuario): Closure
    {
        return match ($clave) {
            'recibir' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Registrado),
            'emitir' => fn (Builder $q) => $q->enEstado(EstadoExpediente::PorEmitir),
            'firma' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Emitido),
            'entregar' => fn (Builder $q) => $q->enEstado(EstadoExpediente::Listo),
            'pendientes' => $this->porEvaluar($usuario),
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
     * Cuántos expedientes hay en cada cola del usuario.
     *
     * @return array<string, int>
     */
    public function contar(Usuario $usuario): array
    {
        $cantidades = [];

        foreach ($this->del($usuario) as $clave) {
            $cantidades[$clave] = Expediente::query()->visiblesPara($usuario)->tap($this->filtro($clave, $usuario))->count();
        }

        return $cantidades;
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

    /** Los que alguna de las áreas evaluadoras del usuario aún debe revisar. */
    private function porEvaluar(Usuario $usuario): Closure
    {
        $areas = $this->areas->evaluadoras($usuario);

        return fn (Builder $q) => $q
            ->enEstado([EstadoExpediente::EnEvaluacion, EstadoExpediente::Observado])
            ->whereHas('evaluaciones', fn (Builder $e) => $e
                ->whereIn('id_tramite_area', $areas)
                ->where('estado', EstadoEvaluacion::Pendiente->value));
    }
}
