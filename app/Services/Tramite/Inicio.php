<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * La primera pantalla del personal: la ruta del trámite con cuántos expedientes hay en cada paso, los que más esperan y lo último
 * que pasó. Una oficina la ve desde su lugar (lo suyo lleva a su bandeja, y una franja dice por dónde empezar); Administración, que
 * no atiende expedientes, los ve todos. Antes de abrir el módulo, a Administración le dice qué falta (Preparacion).
 *
 * Los números salen de lo que cada uno puede ver (Expediente::scopeVisiblesPara).
 */
final class Inicio
{
    /** Cuántos muestra en la lista de los que esperan y en «Actividad reciente». */
    private const MAXIMO = ['esperan' => 5, 'actividad' => 4];

    /** Son de su oficina, pero los tiene el director o esperan que los recojan: por ahí no se empieza. */
    private const DE_OTRO = ['firma', 'entregar'];

    /** Por dónde empezar, según la cola: [título con una, con varias; qué se hace; el botón con una, con varias; ícono]. */
    private const EMPIEZA = [
        'recibir' => ['Recibe la solicitud nueva', 'Recibe las :n solicitudes nuevas', 'Si el pago y los documentos corresponden, pasa a Coordinación Académica.',
            'Ver la que está por recibir', 'Ver las :n por recibir', 'inbox'],
        'emitir' => ['Genera la constancia que falta', 'Genera las :n constancias que faltan', 'Ya tiene los dos informes: genérala, imprímela y llévala a firma.',
            'Ver la que está por emitir', 'Ver las :n por emitir', 'file-certificate'],
        'firma' => ['Una constancia está en firma', 'Hay :n constancias en firma', 'Cuando vuelva firmada, registra la firma: al estudiante le llega el correo para recogerla.',
            'Ver la que está en firma', 'Ver las :n en firma', 'signature'],
        'entregar' => ['Una constancia espera que la recojan', ':n constancias esperan que las recojan', 'Al entregarla, regístralo: el expediente queda terminado.',
            'Ver la que está por entregar', 'Ver las :n por entregar', 'package'],
        'revisar' => ['Revisa el expediente que te espera', 'Revisa los :n expedientes que te esperan', 'Si la solicitud y el récord académico están bien, pasa a Contabilidad.',
            'Ver el que está por revisar', 'Ver los :n por revisar', 'school'],
        'informar' => ['Haz el informe para Dirección que falta', 'Haz los :n informes para Dirección que faltan', 'Contabilidad ya informó que no hay deuda. Con tu informe pasa a Secretaría.',
            'Ver el que está por informar', 'Ver los :n por informar', 'file-report'],
        // La misma cola «revisar», en Contabilidad
        'pagos' => ['Verifica los pagos de un estudiante', 'Verifica los pagos de :n estudiantes', 'Si no debe nada, sigue al informe para Dirección.',
            'Ver el que está por revisar', 'Ver los :n por revisar', 'receipt'],
    ];

    /** @var array<string, int> estado => cuántos ve el usuario; los observados al recibir van aparte */
    private array $cuantos;

    /** @var array<string, int> cola suya => cuántos */
    private array $enCola;

    public function __construct(private readonly AreasDelUsuario $areas, private readonly Colas $colas)
    {
    }

    /**
     * Lo que muestra el inicio de una oficina.
     *
     * @return array<string, mixed>
     */
    public function deUnaOficina(Usuario $usuario): array
    {
        $this->contar($usuario);
        $this->enCola = $this->colas->contar($usuario);
        $areas = $this->areas->de($usuario);
        $primeros = $this->primeros($usuario);
        $empieza = $this->empieza($primeros);
        $pasos = $this->pasos($usuario);
        $esperan = $this->esperan($usuario);

        return [
            'oficina' => Texto::enumerar($areas->reject(fn (Area $area) => $area->codigo === Area::ADMINISTRACION)->pluck('nombre')->all()),
            'enTramite' => array_sum($this->cuantos),
            'pasos' => $pasos,
            // En qué paso cae la cola por la que se empieza: hacia ahí apunta la franja
            'centro' => $empieza ? array_search($empieza['paso'], array_column($pasos, 'titulo'), true) : null,
            'empieza' => $empieza,
            'total' => array_sum($this->enCola),
            'esperan' => $esperan,
            'mezcla' => $esperan->map(fn (Expediente $e) => self::cola($e->estado))->unique()->count() > 1,
            'actividad' => $this->actividad($usuario, self::MAXIMO['actividad']),
        ];
    }

    /**
     * Lo que muestra el inicio de Administración: todos, estén donde estén.
     *
     * @return array<string, mixed>
     */
    public function deAdministracion(Usuario $usuario): array
    {
        $this->contar($usuario);
        $enTramite = array_sum($this->cuantos);
        $delEstudiante = array_sum(array_intersect_key($this->cuantos, array_flip([
            'observado_al_recibir', EstadoExpediente::Observado->value, EstadoExpediente::ConDeuda->value, EstadoExpediente::Listo->value,
        ])));

        return [
            'enTramite' => $enTramite,
            'pasos' => array_map(function (array $paso) {
                [$titulo, $oficina, , $suyos, $devueltos, $notas] = $paso;
                $estados = [...array_keys($suyos), ...array_keys($devueltos)];
                $dice = array_filter(array_map(fn (string $estado, string $nota) => $this->hay($estado) ? $this->hay($estado).' '.$nota : null, array_keys($notas), $notas));

                return ['titulo' => $titulo, 'oficina' => $oficina, 'cuantos' => array_sum(array_map(fn (string $e) => $this->hay($e), $estados)), 'nota' => implode(' · ', $dice)];
            }, self::reparto()),
            'resumen' => trim(self::quienLosTiene($enTramite - $delEstudiante, $delEstudiante).' '.self::terminados()),
            'esperan' => Expediente::query()->abiertos()->conEspera()->with(['tipo', 'persona'])
                ->orderBy('espera_desde')->orderBy('id_tramite_expediente')->limit(self::MAXIMO['esperan'])->get(),
            'actividad' => $this->actividad($usuario, self::MAXIMO['actividad'] + 1),
        ];
    }

    /** La cola en que cae un expediente según su estado; null si no espera a una oficina. */
    public static function cola(EstadoExpediente $estado): ?string
    {
        return match ($estado) {
            EstadoExpediente::Registrado => 'recibir',
            EstadoExpediente::RevisionAcademica, EstadoExpediente::RevisionPagos => 'revisar',
            EstadoExpediente::EnInforme => 'informar',
            EstadoExpediente::PorEmitir => 'emitir',
            EstadoExpediente::Emitido => 'firma',
            EstadoExpediente::Listo => 'entregar',
            default => null,
        };
    }

    /**
     * Los pasos desde que llega la solicitud: [título, oficina, área, lo que le toca (estado => cola), lo que devolvió al estudiante
     * (estado => [pestaña donde se sigue, cómo se dice]), lo que aclara Administración (estado => cómo se dice)].
     */
    private static function reparto(): array
    {
        return [
            ['Recepción', 'Secretaría', Area::SECRETARIA, [EstadoExpediente::Registrado->value => 'recibir'],
                ['observado_al_recibir' => ['revision', 'por corregir']], ['observado_al_recibir' => 'por corregir']],
            ['Revisión académica', 'Coordinación', Area::COORDINACION, [EstadoExpediente::RevisionAcademica->value => 'revisar'],
                [EstadoExpediente::Observado->value => ['observados', 'por corregir']], [EstadoExpediente::Observado->value => 'por corregir']],
            ['Revisión de pagos', 'Contabilidad', Area::CONTABILIDAD, [EstadoExpediente::RevisionPagos->value => 'revisar'],
                [EstadoExpediente::ConDeuda->value => ['con_deuda', 'con deuda']], [EstadoExpediente::ConDeuda->value => 'con deuda']],
            ['Informe para Dirección', 'Coordinación', Area::COORDINACION, [EstadoExpediente::EnInforme->value => 'informar'], [], []],
            ['Constancia y firma', 'Secretaría', Area::SECRETARIA, [EstadoExpediente::PorEmitir->value => 'emitir', EstadoExpediente::Emitido->value => 'firma'], [],
                [EstadoExpediente::Emitido->value => 'en firma']],
            ['Entrega', 'Secretaría', Area::SECRETARIA, [EstadoExpediente::Listo->value => 'entregar'], [], [EstadoExpediente::Listo->value => 'por recoger']],
        ];
    }

    private function contar(Usuario $usuario): void
    {
        $this->cuantos = Expediente::query()->visiblesPara($usuario)->abiertos()
            ->selectRaw("CASE WHEN estado = ? AND recibido_at IS NULL THEN 'observado_al_recibir' ELSE estado END AS donde, COUNT(*) AS cantidad", [EstadoExpediente::Observado->value])
            ->groupBy('donde')
            ->toBase()
            ->pluck('cantidad', 'donde')
            ->map(fn ($cantidad) => (int) $cantidad)
            ->all();
    }

    private function hay(string $estado): int
    {
        return $this->cuantos[$estado] ?? 0;
    }

    /**
     * La ruta vista desde su oficina. En un paso suyo el número es lo que le toca, y lo que devolvió va aparte; en los demás, los que
     * hay. Lo que Secretaría aún no recibe, las otras oficinas no lo ven: ahí no va un número, que sería falso.
     *
     * @return list<array{titulo: string, oficina: string, icono: string, clase: string, cuantos: ?int, colas: list<array{texto: string, nombre: string, cantidad: int, ajena: bool, url: string}>}>
     */
    private function pasos(Usuario $usuario): array
    {
        $venTodo = $this->areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION);

        return array_map(function (int $n, array $paso) use ($usuario, $venTodo) {
            [$titulo, $oficina, $area, $suyos, $devueltos] = $paso;
            $mio = $this->areas->perteneceA($usuario, $area);
            $tocan = $mio ? array_filter($suyos, fn (string $estado) => $this->hay($estado) > 0, ARRAY_FILTER_USE_KEY) : [];
            $siguen = $mio ? array_filter($devueltos, fn (string $estado) => $this->hay($estado) > 0, ARRAY_FILTER_USE_KEY) : [];
            $cuantos = array_sum(array_map(fn (string $estado) => $this->hay($estado), array_keys($mio ? $tocan : $suyos + $devueltos)));
            $seccion = $area === Area::SECRETARIA ? 'recepcion' : 'evaluacion';
            $colas = [];

            foreach ($tocan as $estado => $cola) {
                $nombre = Colas::COLAS[$cola][0];
                $colas[] = ['nombre' => $nombre, 'texto' => count($tocan) === 1 ? $nombre : $this->hay($estado).' '.mb_strtolower($nombre), 'cantidad' => $this->hay($estado),
                    'ajena' => false, 'url' => route("tramite.personal.{$seccion}", ['pestana' => $cola])];
            }

            foreach ($siguen as $estado => [$pestana, $dicho]) {
                $colas[] = ['nombre' => $pestana === 'con_deuda' ? 'Con deuda' : 'Esperan corrección', 'texto' => $this->hay($estado).' '.$dicho, 'cantidad' => $this->hay($estado),
                    'ajena' => true, 'url' => route("tramite.personal.{$seccion}", ['pestana' => $pestana])];
            }

            return [
                'titulo' => $titulo,
                'oficina' => $oficina,
                'icono' => Ruta::ETAPAS[$n + 1][2],
                'clase' => $tocan ? 'tuyo' : ($cuantos ? 'otro' : 'vacio'),
                'cuantos' => $n === 0 && ! $venTodo ? null : $cuantos,
                'colas' => $colas,
            ];
        }, array_keys(self::reparto()), self::reparto());
    }

    /**
     * De cada cola suya que tiene alguno, el que más espera.
     *
     * @return array<string, Expediente>
     */
    private function primeros(Usuario $usuario): array
    {
        $primeros = [];

        foreach ($this->colas->del($usuario) as $cola) {
            $primeros[$cola] = Expediente::query()->visiblesPara($usuario)->tap($this->colas->filtro($cola, $usuario))
                ->conEspera()->with('persona')->orderBy('espera_desde')->orderBy('id_tramite_expediente')->first();
        }

        return array_filter($primeros);
    }

    /**
     * Por dónde empezar: la cola con el que más espera, entre las que su oficina puede avanzar sola; si no hay, las otras.
     *
     * @param  array<string, Expediente>  $primeros
     * @return array{paso: string, icono: string, titulo: string, texto: HtmlString, boton: string, url: string}|null
     */
    private function empieza(array $primeros): ?array
    {
        $avanzan = array_diff_key($primeros, array_flip(self::DE_OTRO)) ?: $primeros;

        if ($avanzan === []) {
            return null;
        }

        uasort($avanzan, fn (Expediente $a, Expediente $b) => $a->espera()->desde <=> $b->espera()->desde);
        $cola = array_key_first($avanzan);
        $expediente = $avanzan[$cola];
        $n = $this->enCola[$cola];
        [$una, $varias, $hacer, $verUna, $verVarias, $icono] = self::EMPIEZA[$expediente->estado === EstadoExpediente::RevisionPagos ? 'pagos' : $cola];
        $espera = $expediente->espera();
        $articulo = Colas::COLAS[$cola][2] === 'recepcion' ? 'La' : 'El';
        $desde = Texto::elDia($espera->desde);
        $dias = '<b class="text-nowrap">'.e($espera->texto()).'</b>';

        // «El de Jorge espera hace 2 días hábiles.»
        $dice = match (true) {
            $espera->dias === 0 && $cola === 'firma' => "está con el director desde {$desde}.",
            $espera->dias === 0 && $cola === 'entregar' => "está lista desde {$desde}.",
            $espera->dias === 0 => 'llegó '.($n > 1 ? 'primero, ' : '')."{$desde}.",
            $cola === 'firma' => "lleva {$dias} con el director.",
            $cola === 'entregar' => "está lista desde hace {$dias}.",
            default => "espera hace {$dias}.",
        };

        return [
            'paso' => Ruta::ETAPAS[Ruta::etapa($expediente)][0],
            'icono' => $icono,
            'titulo' => str_replace(':n', (string) $n, $n === 1 ? $una : $varias),
            'texto' => new HtmlString(e("{$articulo} de {$expediente->nombreCorto()}")." {$dice} ".e($hacer)),
            'boton' => str_replace(':n', (string) $n, $n === 1 ? $verUna : $verVarias),
            'url' => route('tramite.personal.'.Colas::COLAS[$cola][2], ['pestana' => $cola]),
        ];
    }

    /** @return Collection<int, Expediente> los suyos, primero el que más espera */
    private function esperan(Usuario $usuario): Collection
    {
        return Expediente::query()->visiblesPara($usuario)->tap($this->colas->todas($usuario))
            ->conEspera()
            ->with(['tipo', 'persona'])
            ->orderBy('espera_desde')
            ->orderBy('id_tramite_expediente')
            ->limit(self::MAXIMO['esperan'])
            ->get();
    }

    /** @return list<array{clave: int, cuando: \Carbon\CarbonInterface, quien: string, que: string, codigo: string, url: string}> */
    private function actividad(Usuario $usuario, int $cuantos): array
    {
        return Movimiento::query()
            ->whereHas('expediente', fn (Builder $q) => $q->visiblesPara($usuario))
            ->with(['area', 'expediente.persona', 'expediente.tipo'])
            ->orderByDesc('created_at')
            ->orderByDesc('id_tramite_movimiento')
            ->limit($cuantos)
            ->get()
            ->map(fn (Movimiento $movimiento) => Historial::entrada($movimiento) + [
                'clave' => $movimiento->id_tramite_movimiento,
                'cuando' => $movimiento->created_at,
                'codigo' => $movimiento->expediente->codigo,
                'url' => route('tramite.personal.expediente', [$movimiento->expediente, 'desde' => 'inicio']),
            ])
            ->all();
    }

    /** "3 los tiene una oficina y 2 esperan al estudiante." */
    private static function quienLosTiene(int $deOficina, int $delEstudiante): string
    {
        $oficina = $deOficina === 1 ? '1 lo tiene una oficina' : "{$deOficina} los tiene una oficina";
        $estudiante = $delEstudiante === 1 ? '1 espera al estudiante' : "{$delEstudiante} esperan al estudiante";

        return match (true) {
            $deOficina + $delEstudiante === 0 => '',
            $delEstudiante === 0 => $deOficina === 1 ? 'Lo tiene una oficina.' : 'Todos los tiene una oficina.',
            $deOficina === 0 => $delEstudiante === 1 ? 'Espera al estudiante.' : 'Todos esperan al estudiante.',
            default => "{$oficina} y {$estudiante}.",
        };
    }

    /** "Este año se entregaron 12 y se anuló 1." */
    private static function terminados(): string
    {
        $esteAnio = fn (EstadoExpediente $estado, string $columna) => Expediente::query()->enEstado($estado)->whereYear($columna, now()->year)->count();
        $entregados = $esteAnio(EstadoExpediente::Entregado, 'entregado_at');
        $anulados = $esteAnio(EstadoExpediente::Anulado, 'anulado_at');
        $dice = fn (int $n, string $uno, string $varios) => $n === 0 ? "no se {$uno} ninguno" : ($n === 1 ? "se {$uno} 1" : "se {$varios} {$n}");

        return $entregados + $anulados === 0
            ? 'Este año no se entregó ni se anuló ninguno.'
            : "Este año {$dice($entregados, 'entregó', 'entregaron')} y {$dice($anulados, 'anuló', 'anularon')}.";
    }
}
