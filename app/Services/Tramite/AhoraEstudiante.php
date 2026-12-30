<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Lo que el estudiante lee de su trámite, siempre en una alerta (x-tramite.alerta): qué pasa ahora, quién lo tiene y si le toca hacer
 * algo. En su expediente (de), justo después de responder (respondio) y en Mis trámites (enLaLista); y, en la tabla de Mis trámites, el
 * avance en una línea.
 *
 * Usa lo de Expediente::cargarDetalle; el avance, solo tipo, persona y evaluaciones.area y, si está observado, lo que usa Pedido.
 */
final class AhoraEstudiante
{
    private function __construct(
        /** exito, peligro, neutro o cerrado. */
        public readonly string $tono,
        public readonly string $titulo,
        public readonly string|HtmlString $texto,
        /** El de «neutro»; los otros tonos llevan su signo. */
        public readonly string $icono = 'hourglass-high',
        /** Trae qué hacer: lo que le pidieron, dónde recogerla… */
        public readonly bool $grande = false,
    ) {
    }

    /** En su expediente. */
    public static function de(Expediente $expediente): self
    {
        $constancia = self::constancia($expediente);
        $saldo = Saldo::de($expediente);

        return match ($expediente->estado) {
            EstadoExpediente::Registrado => self::revisaraSuCorreccion($expediente)
                ?? new self('neutro', 'Secretaría Académica está revisando tu solicitud', self::compararaSusDatos($expediente)
                    ?? 'No tienes que hacer nada. Te escribimos si hay algo que corregir y cuando esté lista.'),
            EstadoExpediente::RevisionAcademica => self::revisaraSuCorreccion($expediente)
                ?? new self('neutro', 'Coordinación Académica revisa tus documentos', 'Comprueba que estén completos y correctos. Si hay algo que corregir, te escribimos.'),
            EstadoExpediente::Observado => self::observado($expediente, 'tu constancia'),
            EstadoExpediente::RevisionPagos => ($ultimo = self::ultimo($expediente))?->accion === AccionMovimiento::AvisarPago
                ? new self('neutro', 'Contabilidad volverá a revisar tus pagos', 'Le avisaste que ya pagaste '.Texto::elDia($ultimo->created_at).'. No tienes que hacer nada por ahora.')
                : new self('neutro', 'Contabilidad verifica tus pagos', 'Revisa que no tengas deudas con la Escuela de Posgrado. No tienes que hacer nada por ahora.'),
            EstadoExpediente::ConDeuda => new self('peligro', 'Te falta pagar '.$saldo->monto('tu saldo pendiente').' para seguir con tu constancia',
                'Contabilidad revisó tus pagos de enseñanza y encontró '.$saldo->enCiclos().'.', grande: true),
            EstadoExpediente::EnInforme => new self('neutro', 'Coordinación Académica prepara su informe',
                'Tus documentos y tus pagos están conformes. Con ese informe, Secretaría genera tu constancia.'),
            EstadoExpediente::PorEmitir => new self('neutro', 'Secretaría Académica genera tu constancia', 'Todo está en orden. Después la lleva a firma del director.'),
            EstadoExpediente::Emitido => new self('neutro', 'Tu constancia está en firma del director',
                new HtmlString('Es la '.self::numero($expediente).'. Te escribimos cuando esté firmada y puedas recogerla.'), 'signature'),
            EstadoExpediente::Listo => new self('exito', 'Tu constancia está firmada y lista para recoger',
                new HtmlString(e($expediente->tipo->nombre).' '.self::numero($expediente)), grande: true),
            EstadoExpediente::Entregado => self::entregada($expediente, $constancia),
            EstadoExpediente::Anulado => new self('cerrado', 'Anulamos tu solicitud de '.mb_strtolower($expediente->tipo->nombre),
                'Se cerró en '.self::etapa($expediente).' y ya no sigue.', grande: true),
        };
    }

    /** Lo que acaba de enviar: su corrección, que ya entregó los documentos o que ya pagó. */
    public static function respondio(Expediente $expediente): self
    {
        if (self::ultimo($expediente)?->accion === AccionMovimiento::AvisarPago) {
            return new self('exito', 'Le avisaste a Contabilidad que ya pagaste',
                'Volverá a revisar tus pagos. No tienes que hacer nada más: te escribimos si falta algo y cuando tu constancia esté lista.');
        }

        $pedido = Pedido::de($expediente);
        $oficina = $pedido->oficina();
        $nuevos = self::losNuevos($pedido->enviados()->pluck('requisito.nombre'));
        $entregados = count($pedido->entregados());
        $faltan = array_diff_key($pedido->fisico, $pedido->entregados());
        $llevar = $faltan === [] ? 'No tienes que hacer nada más.' : 'Todavía te falta llevar '.self::enFisico($expediente, array_keys($faltan)).'.';

        if ($entregados > 0 && $nuevos === '') {
            return new self('exito', 'Avisaste que entregaste '.Texto::parte($entregados, count($pedido->fisico), 'documento'),
                "{$oficina} comprobará que ".($entregados === 1 ? 'lo' : 'los')." tenga y seguirá con tu solicitud. {$llevar}");
        }

        if ($nuevos === '') {
            return new self('exito', 'Enviaste tu respuesta', "Vuelve a {$oficina}, que la revisará. {$llevar}");
        }

        return new self('exito', 'Enviaste tu corrección', "Vuelve a {$oficina}, que revisará {$nuevos}"
            .($entregados > 0 ? ' y comprobará que tenga '.($entregados === 1 ? 'el documento que entregaste' : 'los documentos que entregaste') : '').". {$llevar}");
    }

    /** En Mis trámites, donde hay que decir de cuál se habla. Solo de los que le esperan (Expediente::esperanAlEstudiante). */
    public static function enLaLista(Expediente $expediente): self
    {
        $constancia = self::constancia($expediente);
        $saldo = Saldo::de($expediente);

        return match ($expediente->estado) {
            EstadoExpediente::ConDeuda => new self('peligro', ucfirst($constancia).' espera que pagues '.$saldo->monto('tu saldo pendiente'),
                'Contabilidad encontró '.$saldo->enCiclos().'. Cuando pagues, tu trámite sigue donde se quedó.', grande: true),
            EstadoExpediente::Listo => new self('exito', ucfirst($constancia).' está lista para recoger',
                new HtmlString('Es la '.self::numero($expediente).'. Pasa por Secretaría Académica con '.e(Identidad::tu($expediente->persona)).'.')),
            default => self::observado($expediente, $constancia),
        };
    }

    /** "Paso 3 de 7 · revisión académica en Coordinación": una línea en la tabla de Mis trámites. */
    public static function avance(Expediente $expediente): string
    {
        $etapas = count(Ruta::ETAPAS);
        $paso = min(Ruta::etapa($expediente) + 1, $etapas);

        if ($expediente->estado === EstadoExpediente::Entregado) {
            return 'Terminado · la '.($expediente->entregadaAlTitular() ? 'recogiste' : 'recogió otra persona').' el '.$expediente->entregado_at?->format('d/m/Y');
        }

        if ($expediente->estado === EstadoExpediente::Anulado) {
            return "Se anuló en el paso {$paso} de {$etapas} · tu pago quedó libre";
        }

        return "Paso {$paso} de {$etapas} · ".match ($expediente->estado) {
            EstadoExpediente::Registrado => 'recepción en Secretaría',
            EstadoExpediente::RevisionAcademica => 'revisión académica en Coordinación',
            EstadoExpediente::Observado => ($pedido = Pedido::de($expediente))?->soloFisico()
                ? 'te pidieron '.Texto::cuantos(count($pedido->fisico), 'documento')
                : 'te pidieron corregir algo',
            EstadoExpediente::RevisionPagos => 'revisión de pagos en Contabilidad',
            EstadoExpediente::ConDeuda => 'falta pagar tu saldo',
            EstadoExpediente::EnInforme => 'informe de Coordinación para Dirección',
            EstadoExpediente::PorEmitir => 'Secretaría genera tu constancia',
            EstadoExpediente::Emitido => 'en firma del director',
            EstadoExpediente::Listo => 'te espera en Secretaría',
        };
    }

    /* ------------------------------------------------------------------ Lo que comparten */

    /** @param  string  $constancia  "tu constancia de no adeudo" */
    private static function observado(Expediente $expediente, string $constancia): self
    {
        $pedido = Pedido::de($expediente);

        if ($pedido?->soloFisico()) {
            $uno = count($pedido->fisico) === 1;

            return new self('peligro', 'Trae '.Texto::cuantos(count($pedido->fisico), 'documento')." para seguir con {$constancia}",
                $uno ? 'Se entrega en físico, en la Escuela de Posgrado. No hace falta que lo subas aquí.' : 'Se entregan en físico, en la Escuela de Posgrado. No hace falta que los subas aquí.',
                grande: true);
        }

        return new self('peligro', ($pedido?->oficina() ?? 'Una oficina').' observó '.self::constancia($expediente),
            $pedido && $pedido->fisico !== []
                ? 'Corrige aquí lo que te piden y trae en físico '.Texto::cuantos(count($pedido->fisico), 'documento').'. Tu trámite seguirá donde se quedó.'
                : 'Corrige lo que te piden y tu trámite seguirá donde se quedó.',
            grande: true);
    }

    /** Ya respondió y todavía no lo revisan. Null si lo último no fue su respuesta. */
    private static function revisaraSuCorreccion(Expediente $expediente): ?self
    {
        $ultimo = self::ultimo($expediente);

        if ($ultimo?->accion !== AccionMovimiento::Subsanar || ! ($pedido = Pedido::de($expediente))) {
            return null;
        }

        $dia = Texto::elDia($ultimo->created_at);
        $nuevos = self::losNuevos($pedido->enviados()->pluck('requisito.nombre'));
        $entregados = count($pedido->entregados());

        return match (true) {
            $nuevos !== '' => new self('neutro', "{$pedido->oficina()} revisará tu corrección", "Enviaste {$nuevos} {$dia}. No tienes que hacer nada por ahora."),
            $entregados > 0 => new self('neutro', "{$pedido->oficina()} comprobará los documentos que entregaste", "Avisaste {$dia}. No tienes que hacer nada por ahora."),
            default => new self('neutro', "{$pedido->oficina()} revisará tu respuesta", "La enviaste {$dia}. No tienes que hacer nada por ahora."),
        };
    }

    /** Es la primera de una cuenta nueva o de un programa que agregó: Secretaría lo compara con su récord antes de recibirla. */
    private static function compararaSusDatos(Expediente $expediente): ?string
    {
        $cuenta = CuentaNueva::de($expediente);

        return $cuenta === null ? null : ($cuenta->esNueva() ? 'Como tu cuenta es nueva, comparará tus datos' : 'Como agregaste tu programa, lo comparará')
            .' con tu récord académico. No tienes que hacer nada: te escribimos si hay algo que corregir y cuando esté lista.';
    }

    private static function entregada(Expediente $expediente, string $constancia): self
    {
        $cuando = $expediente->entregado_at?->format('d/m/Y \a \l\a\s H:i');

        return $expediente->entregadaAlTitular()
            ? new self('exito', "Recibiste {$constancia}", new HtmlString('Se te entregó la '.self::numero($expediente)." el {$cuando}. Con esto termina tu trámite."))
            : new self('exito', 'Entregamos '.$constancia, new HtmlString('La '.self::numero($expediente).' la recogió '.e($expediente->entregado_a ?: 'otra persona')." el {$cuando}. Con esto termina tu trámite."));
    }

    /** "tu constancia de no adeudo" */
    private static function constancia(Expediente $expediente): string
    {
        return 'tu '.mb_strtolower($expediente->tipo->nombre);
    }

    /** El número de su constancia, sin que se parta al final de una línea. Ya va escapado. */
    private static function numero(Expediente $expediente): string
    {
        return '<span class="text-nowrap">N° '.e($expediente->constancia?->numero).'</span>';
    }

    /**
     * "el récord nuevo", "la solicitud nueva" o "los documentos nuevos"; vacío si no mandó ninguno.
     *
     * @param  Collection<int, string>  $nombres  de los requisitos
     */
    private static function losNuevos(Collection $nombres): string
    {
        return match ($nombres->count()) {
            0 => '',
            1 => Texto::conArticulo((string) strtok($nombres->first(), ' ')).' nuev'.Texto::terminacion([$nombres->first()]),
            default => 'los documentos nuevos',
        };
    }

    /** "tu grado de bachiller y tu DNI ampliado" */
    private static function enFisico(Expediente $expediente, array $codigos): string
    {
        return CarpetaDeIngreso::resumen($codigos, $expediente->estudios()->programa, 'tu');
    }

    /** Dónde se quedó un trámite anulado: "la revisión académica". */
    private static function etapa(Expediente $expediente): string
    {
        return ['la solicitud', 'la recepción', 'la revisión académica', 'la revisión de pagos', 'el informe para Dirección', 'el paso de la firma'][Ruta::etapa($expediente)] ?? 'la entrega';
    }

    private static function ultimo(Expediente $expediente): ?Movimiento
    {
        return $expediente->movimientos->sortBy('id_tramite_movimiento')->last();
    }
}
