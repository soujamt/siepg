<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Support\Facades\Gate;

/**
 * Lo que espera a quien mira, para el menú lateral y la campanita: es el mismo número en los dos.
 *
 * Los layouts lo piden al abrir la página (App\View\Composers\Tramite). Cuando un paso se da sin recargarla, el componente
 * de Livewire envía evento() y tramite.js cambia esas dos piezas, que ya vienen dibujadas.
 */
class Pendientes
{
    /** Sección de Colas => [cómo se llama en el menú, ícono, su versión rellena existe] */
    public const BANDEJAS = [
        'recepcion' => ['Bandeja de Secretaría', 'inbox', false],
        'evaluacion' => ['Por atender', 'clipboard-list', true],
    ];

    public function __construct(private readonly Colas $colas)
    {
    }

    /**
     * La campanita del personal: una fila por cada cola suya con algo, que abre esa pestaña.
     *
     * @param  array<string, list<array{clave: string, texto: string, cantidad: int, tuya: bool, tarde: bool}>>  $menu  Colas::menu()
     * @return array{total: int, cosa: string, filas: list<array<string, mixed>>, pie: array{texto: string, url: string}|null}
     */
    public function avisosDelPersonal(Usuario $usuario, array $menu): array
    {
        $filas = [];
        $pie = null;

        foreach ($menu as $seccion => $colas) {
            $pie ??= ['texto' => 'Ir a '.self::BANDEJAS[$seccion][0], 'url' => route("tramite.personal.{$seccion}")];

            foreach ($colas as $una) {
                if (! $una['tuya'] || $una['cantidad'] === 0) {
                    continue;
                }
                [$texto, $icono, , $detalle] = Colas::COLAS[$una['clave']];
                $filas[] = [
                    'icono' => $icono,
                    'titulo' => $texto,
                    'detalle' => $detalle,
                    'cantidad' => $una['cantidad'],
                    'url' => route("tramite.personal.{$seccion}", ['pestana' => $una['clave']]),
                ];
            }
        }

        if ($pie === null && Gate::forUser($usuario)->allows('viewAny', Expediente::class)) {
            $pie = ['texto' => 'Ir a Expedientes', 'url' => route('tramite.personal.expedientes')];
        }

        return ['total' => array_sum(array_column($filas, 'cantidad')), 'cosa' => 'expediente', 'filas' => $filas, 'pie' => $pie];
    }

    /** La campanita del estudiante: una fila por cada trámite que espera algo de él, del que más espera al más reciente. */
    public function avisosDelEstudiante(UsuarioEstudiante $estudiante): array
    {
        $filas = Expediente::query()
            ->esperanAlEstudiante((int) $estudiante->id_persona)
            ->conEspera()
            ->with(Pedido::USA)
            ->orderBy('espera_desde')
            ->get()
            ->map(fn (Expediente $expediente) => $this->avisoDe($expediente) + ['url' => route('tramite.estudiante.expediente', $expediente)])
            ->all();

        return [
            'total' => count($filas),
            'cosa' => 'trámite',
            'filas' => $filas,
            'pie' => ['texto' => 'Ir a Mis trámites', 'url' => route('tramite.estudiante.inicio')],
        ];
    }

    /**
     * Para el evento «tramite-pendientes» de tramite.js: el número de cada bandeja, la cuenta de cada cola ya dibujada y la
     * campanita ya dibujada.
     *
     * @return array{bandejas: array<string, int>, colas: array<string, string>, total: int, avisos: string}
     */
    public function evento(Usuario|UsuarioEstudiante $quien): array
    {
        if ($quien instanceof UsuarioEstudiante) {
            $avisos = $this->avisosDelEstudiante($quien);

            return [
                'bandejas' => ['tramites' => $avisos['total']],
                'colas' => ['tramites' => $this->cuenta($avisos['total'], true, false)],
                'total' => $avisos['total'],
                'avisos' => $this->dibujar('avisos', $avisos),
            ];
        }

        $menu = $this->colas->menu($quien);
        $avisos = $this->avisosDelPersonal($quien, $menu);

        return [
            'bandejas' => array_map(fn (array $colas) => (int) collect($colas)->where('tuya', true)->sum('cantidad'), $menu),
            'colas' => collect($menu)->flatten(1)->mapWithKeys(fn (array $una) => [$una['clave'] => $this->cuenta($una['cantidad'], $una['tuya'], $una['tarde'])])->all(),
            'total' => $avisos['total'],
            'avisos' => $this->dibujar('avisos', $avisos),
        ];
    }

    /** @return array{icono: string, tono: string|null, titulo: string, detalle: string} */
    private function avisoDe(Expediente $expediente): array
    {
        $tipo = mb_strtolower($expediente->tipo->nombre);
        $desde = $expediente->espera();
        $revision = fn (EstadoEvaluacion $estado) => $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->estado === $estado);

        return match ($expediente->estado) {
            EstadoExpediente::ConDeuda => [
                'icono' => 'cash',
                'tono' => 'observado',
                'titulo' => 'Paga tu saldo pendiente',
                'detalle' => $expediente->tipo->nombre.(($monto = $revision(EstadoEvaluacion::ConDeuda)?->monto_deuda) !== null ? ' · S/ '.number_format((float) $monto, 2) : ''),
            ],
            EstadoExpediente::Listo => [
                'icono' => 'package',
                'tono' => null,
                'titulo' => "Recoge tu {$tipo}",
                'detalle' => 'Está lista '.$desde?->desdeCuando().' en Secretaría Académica',
            ],
            default => ['icono' => 'alert-circle', 'tono' => 'observado'] + (($pedido = Pedido::de($expediente))?->soloFisico()
                ? [
                    'titulo' => 'Entrega '.Texto::cuantos(count($pedido->fisico), 'documento').' en la Escuela',
                    'detalle' => $expediente->tipo->nombre.' · '.(count($pedido->fisico) === 1 ? 'lo' : 'los').' pide '.strtok($pedido->oficina(), ' '),
                ]
                : [
                    'titulo' => "Corrige tu {$tipo}",
                    'detalle' => ($pedido?->oficina() ?? 'Secretaría Académica').' la observó el '.$desde?->desde->format('d/m/Y'),
                ]),
        };
    }

    private function cuenta(int $cantidad, bool $tuya, bool $tarde): string
    {
        return $this->dibujar('menu-cuenta', compact('cantidad', 'tuya', 'tarde'));
    }

    private function dibujar(string $pieza, array $datos): string
    {
        return trim(view("components.tramite.{$pieza}", $datos + ['attributes' => new \Illuminate\View\ComponentAttributeBag])->render());
    }
}
