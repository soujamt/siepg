<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;

/**
 * Cómo va un expediente, dicho a quien lo mira: la píldora de la ruta, desde cuándo está ahí y la línea que va debajo de su
 * estado. A cada oficina se le dice si le toca o quién lo tiene; al estudiante, en qué paso va.
 * Usa movimientos, evaluaciones.area y persona (Expediente::cargarDetalle).
 */
final class Situacion
{
    private function __construct(
        public readonly bool $toca,
        public readonly string $estado,
        public readonly string $pildora,
        public readonly string $desde,
        /** La línea del estado, en tres partes: lo del medio (los días) va en negrita. */
        public readonly string $antes,
        public readonly string $dias = '',
        public readonly string $despues = '',
    ) {
    }

    public static function paraPersonal(Expediente $expediente, Usuario $usuario): self
    {
        $estado = $expediente->estado;
        $toca = self::leToca($expediente, $usuario);

        return new self(
            $toca,
            $estado->etiqueta(),
            match (true) {
                $estado === EstadoExpediente::Observado => 'Observado',
                $estado === EstadoExpediente::ConDeuda => 'Con deuda',
                $estado === EstadoExpediente::Emitido => 'En firma',
                $estado === EstadoExpediente::Listo => 'Por entregar',
                $estado->esFinal() => $estado->etiqueta(),
                $toca => 'Te toca',
                default => 'En '.self::oficina($expediente, corta: true),
            },
            self::desdeCuando($expediente),
            ...self::lineaDelPersonal($expediente, $toca),
        );
    }

    public static function paraEstudiante(Expediente $expediente): self
    {
        $estado = $expediente->estado;
        $etapas = count(Ruta::ETAPAS);
        $paso = min(Ruta::etapa($expediente) + 1, $etapas);

        return new self(
            in_array($estado, [EstadoExpediente::Observado, EstadoExpediente::ConDeuda, EstadoExpediente::Listo], true),
            // Lo que para Secretaría está por recibir, para el estudiante ya se envió
            $estado === EstadoExpediente::Registrado ? 'Enviada' : $estado->etiqueta(),
            match (true) {
                $estado === EstadoExpediente::Observado => Pedido::de($expediente)?->soloFisico() ? 'Tienes que entregar' : 'Tienes que corregir',
                $estado === EstadoExpediente::ConDeuda => 'Con deuda',
                $estado === EstadoExpediente::Emitido => 'En firma',
                $estado === EstadoExpediente::Listo => 'Recógela',
                $estado->esFinal() => $estado->etiqueta(),
                default => 'En '.self::oficina($expediente, corta: true),
            },
            self::desdeCuando($expediente),
            match ($estado) {
                EstadoExpediente::Entregado => 'Terminado',
                EstadoExpediente::Anulado => "En el paso {$paso} de {$etapas}",
                default => "Paso {$paso} de {$etapas}",
            },
        );
    }

    /** Espera un paso de su oficina. Una deuda informada espera al estudiante, aunque Contabilidad pueda darla por pagada. */
    public static function leToca(Expediente $expediente, Usuario $usuario): bool
    {
        return $expediente->estado !== EstadoExpediente::ConDeuda
            && Gate::forUser($usuario)->any(['recibir', 'revisar', 'revisarPagos', 'informar', 'emitir', 'firmar', 'entregar'], $expediente);
    }

    /**
     * Cuando no le toca a quien lo mira: qué se espera y qué viene después. Si lo que viene es de su oficina, le dice en qué
     * pestaña lo encontrará; si no, que no tiene que hacer nada.
     *
     * @return array{0: string, 1: string} título y texto
     */
    public static function enOtrasManos(Expediente $expediente, Usuario $usuario): array
    {
        $corto = $expediente->nombreCorto();
        $pedido = Pedido::de($expediente);
        $nada = app(AreasDelUsuario::class)->perteneceA($usuario, Area::SECRETARIA, Area::COORDINACION, Area::CONTABILIDAD)
            ? 'No te toca hacer nada.'
            : 'Tú no atiendes expedientes: aquí ves cómo va y, si no debe continuar, puedes anularlo.';
        // "pasa a Contabilidad. No te toca hacer nada." o, si es su oficina, "pasa a tu pestaña «Por revisar»."
        $a = function (string $codigo, string $pestana, string $verbo = 'pasa') use ($usuario, $nada): string {
            $nombres = [Area::SECRETARIA => 'Secretaría Académica', Area::COORDINACION => 'Coordinación Académica', Area::CONTABILIDAD => 'Contabilidad'];

            return app(AreasDelUsuario::class)->perteneceA($usuario, $codigo)
                ? "{$verbo} a tu pestaña «{$pestana}»."
                : "{$verbo} a {$nombres[$codigo]}. {$nada}";
        };

        return match ($expediente->estado) {
            EstadoExpediente::Registrado => ['Espera que Secretaría Académica reciba la solicitud', 'Cuando la reciba, '.$a(Area::COORDINACION, 'Por revisar')],
            EstadoExpediente::RevisionAcademica => ['Coordinación Académica está revisando los documentos', 'Si los aprueba, '.$a(Area::CONTABILIDAD, 'Por revisar')],
            EstadoExpediente::Observado => $pedido?->soloFisico()
                ? ["Espera que {$corto} entregue ".Texto::cuantos(count($pedido->fisico), 'documento'), 'Cuando avise que '.(count($pedido->fisico) === 1 ? 'lo' : 'los').' entregó, '.$a(Area::COORDINACION, 'Por revisar', 'vuelve')]
                : ["Espera que {$corto} corrija ".($pedido?->queCorregir('su') ?? 'su solicitud'), 'Cuando '.self::loCorrija($pedido).', '
                    .($pedido?->alRecibir() ? $a(Area::SECRETARIA, 'Por recibir', 'vuelve') : $a(Area::COORDINACION, 'Por revisar', 'vuelve'))],
            EstadoExpediente::RevisionPagos => ['Contabilidad está revisando sus pagos', 'Si no tiene deuda, '.$a(Area::COORDINACION, 'Por informar')],
            EstadoExpediente::ConDeuda => ["Espera que {$corto} pague su saldo", 'Cuando avise que pagó, '.$a(Area::CONTABILIDAD, 'Por revisar', 'vuelve')],
            EstadoExpediente::EnInforme => ['Coordinación Académica prepara el informe para Dirección', 'Cuando lo genere, '.$a(Area::SECRETARIA, 'Por emitir')],
            EstadoExpediente::PorEmitir => ['Secretaría Académica genera la constancia', 'Después la lleva a firma del director. '.$nada],
            EstadoExpediente::Emitido => ['La constancia está en firma del director', "Cuando vuelva firmada, Secretaría Académica le avisa a {$corto} para que la recoja. {$nada}"],
            EstadoExpediente::Listo => ['La constancia está firmada y lista para recoger', "Secretaría Académica registra la entrega cuando {$corto} la recoja. {$nada}"],
            EstadoExpediente::Entregado, EstadoExpediente::Anulado => ['', ''],
        };
    }

    /** "la corrija", "los corrija"…, según lo que se le pidió. */
    private static function loCorrija(?Pedido $pedido): string
    {
        $nombres = $pedido?->requisitos->pluck('nombre')->all() ?? [];
        $terminacion = $nombres === [] ? 'a' : Texto::terminacion($nombres);

        return ['o' => 'lo', 'a' => 'la', 'os' => 'los', 'as' => 'las'][$terminacion].' corrija';
    }

    /** "Secretaría Académica" o, corta, "Secretaría": la oficina que lo tiene. */
    private static function oficina(Expediente $expediente, bool $corta = false): string
    {
        $oficina = Ruta::ETAPAS[min(Ruta::etapa($expediente), count(Ruta::ETAPAS) - 1)][1];

        return $corta ? str_replace(' Académica', '', $oficina) : $oficina;
    }

    /** "desde hoy" o "desde 14/12"; en uno anulado, cuándo se anuló. Vacío si ya terminó. */
    private static function desdeCuando(Expediente $expediente): string
    {
        $desde = $expediente->espera()?->desde;

        return match (true) {
            $desde === null => '',
            $desde->isToday() => 'desde hoy',
            default => 'desde '.$desde->format('d/m'),
        };
    }

    /** @return array{0: string, 1?: string, 2?: string} */
    private static function lineaDelPersonal(Expediente $expediente, bool $toca): array
    {
        $estado = $expediente->estado;

        if ($estado === EstadoExpediente::Anulado) {
            return ['En el paso '.min(Ruta::etapa($expediente) + 1, count(Ruta::ETAPAS)).' de '.count(Ruta::ETAPAS)];
        }

        if ($estado === EstadoExpediente::Entregado) {
            $dias = $expediente->duracion();

            return [match ($dias) {
                0 => 'Terminado el mismo día',
                1 => '1 día hábil de principio a fin',
                default => "{$dias} días hábiles de principio a fin",
            }];
        }

        $espera = $expediente->espera();
        $dias = $espera->dias > 0 ? $espera->texto() : '';

        return match (true) {
            $estado === EstadoExpediente::Emitido => $toca && $dias === '' ? ['Te toca · llevarla al director'] : ['Con el director', $dias],
            in_array($estado, [EstadoExpediente::Observado, EstadoExpediente::ConDeuda, EstadoExpediente::Listo], true) => ["Espera a {$expediente->nombreCorto()}", $dias],
            ! $toca => ['En '.self::oficina($expediente), $dias],
            $espera->dias > 1 || ($dias !== '' && ! self::acabaDeResponder($expediente)) => ['Te toca', $dias, ' en espera'],
            default => ['Te toca · '.self::queHizo($expediente).' '.self::queDia($espera)],
        };
    }

    /** Volvió a la oficina porque el estudiante respondió. */
    private static function acabaDeResponder(Expediente $expediente): bool
    {
        return in_array(self::ultimo($expediente)?->accion, [AccionMovimiento::Subsanar, AccionMovimiento::AvisarPago], true);
    }

    /** Lo último que hizo el estudiante: "llegó", "corregido" (o "corregida"…, según el documento) o "avisó". */
    private static function queHizo(Expediente $expediente): string
    {
        $ultimo = self::ultimo($expediente);
        $enviados = $expediente->documentos->pluck('requisito')->whereIn('codigo', $ultimo?->datos['requisitos'] ?? [])->unique('codigo')->pluck('nombre')->all();

        return match (true) {
            ! self::acabaDeResponder($expediente) => 'llegó',
            $enviados !== [] => 'corregid'.Texto::terminacion($enviados),
            default => 'avisó',
        };
    }

    private static function ultimo(Expediente $expediente): ?Movimiento
    {
        return $expediente->movimientos->sortBy('id_tramite_movimiento')->last();
    }

    private static function queDia(Espera $espera): string
    {
        return match (true) {
            $espera->desde->isToday() => 'hoy',
            $espera->desde->isYesterday() => 'ayer',
            default => 'el '.$espera->desde->format('d/m'),
        };
    }
}
