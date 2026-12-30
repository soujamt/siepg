<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * La ventanilla responde: alguien llega o llama y pregunta «¿cómo va lo mío?». Con su nombre, su DNI, su código o el número de su
 * constancia, dice en una frase quién la tiene y desde cuándo, y deja escrito el mensaje para mandárselo a esa persona.
 *
 * Solo lee, y solo lo que quien pregunta puede ver (Expediente::scopeVisiblesPara). La usa el buscador de la barra (Ctrl K,
 * tramite-ventanilla.js), que la pide a VentanillaController.
 */
final class Ventanilla
{
    /** Las preguntas que se hacen sin un nombre: clave => [botón, título de la lista]. */
    private const GRUPOS = [
        'demorados' => ['Demorados', 'Esperan a una oficina hace '.Espera::ALERTA.' días hábiles o más'],
        'firma' => ['En firma', 'En firma del director'],
        'recoger' => ['Por recoger', 'Firmadas: falta que las recojan'],
        'observados' => ['Observados', 'Esperan que el estudiante corrija'],
        'deuda' => ['Con deuda', 'Esperan un pago del estudiante'],
    ];

    /** Cuántos se muestran al buscar y al abrir un grupo. */
    private const MAXIMO = ['busqueda' => 8, 'grupo' => 50];

    /** El correo de la Escuela, para quien ya no puede seguir desde su cuenta. */
    public const CORREO = Contacto::MESA_DE_PARTES;

    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    /**
     * Los grupos que tienen alguno.
     *
     * @return list<array{clave: string, texto: string, cantidad: int}>
     */
    public function grupos(Usuario $usuario): array
    {
        $grupos = [];

        foreach (self::GRUPOS as $clave => [$texto]) {
            if ($cantidad = DB::query()->fromSub($this->delGrupo($clave, $usuario), 'grupo')->count()) {
                $grupos[] = ['clave' => $clave, 'texto' => $texto, 'cantidad' => $cantidad];
            }
        }

        return $grupos;
    }

    /** @return array{titulo: string, filas: list<array<string, mixed>>}|null  null si no hay un grupo con esa clave */
    public function grupo(string $clave, Usuario $usuario): ?array
    {
        if (! isset(self::GRUPOS[$clave])) {
            return null;
        }

        return [
            'titulo' => self::GRUPOS[$clave][1],
            'filas' => $this->responder($this->delGrupo($clave, $usuario), self::MAXIMO['grupo'], $usuario),
        ];
    }

    /**
     * Primero los que siguen en trámite y, entre ellos, los que más esperan.
     *
     * @return list<array<string, mixed>>
     */
    public function buscar(string $texto, Usuario $usuario): array
    {
        // «N° CE815» o «Nº CE815»: el signo no es parte del número
        $texto = trim(preg_replace('/(^|\s)n\s?[°º.]+\s*/iu', ' ', $texto));

        return $texto === '' ? [] : $this->responder(
            Expediente::query()->visiblesPara($usuario)->buscar($texto)->conEspera(),
            self::MAXIMO['busqueda'],
            $usuario,
        );
    }

    /** Lo que se le dice cuando no hay nadie: Secretaría y Administración los ven todos; las demás, los que ya les llegaron. */
    public function siNoHayNadie(Usuario $usuario): string
    {
        return 'Prueba con el DNI o con una parte del nombre.'
            .($this->areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION) ? '' : ' Aquí salen las que ya llegaron a tu oficina; Secretaría las ve todas.');
    }

    private function delGrupo(string $clave, Usuario $usuario): Builder
    {
        $consulta = Expediente::query()->visiblesPara($usuario)->conEspera();

        return match ($clave) {
            // Los tiene una oficina o el director; los que esperan al estudiante no son una demora de la Escuela
            'demorados' => $consulta->enEstado([
                EstadoExpediente::Registrado, EstadoExpediente::RevisionAcademica, EstadoExpediente::RevisionPagos,
                EstadoExpediente::EnInforme, EstadoExpediente::PorEmitir, EstadoExpediente::Emitido,
            ])->havingRaw('COALESCE(espera_desde, created_at) <= ?', [DiasHabiles::hace(Espera::ALERTA)->endOfDay()]),
            'firma' => $consulta->enEstado(EstadoExpediente::Emitido),
            'recoger' => $consulta->enEstado(EstadoExpediente::Listo),
            'observados' => $consulta->enEstado(EstadoExpediente::Observado),
            'deuda' => $consulta->enEstado(EstadoExpediente::ConDeuda),
        };
    }

    /** @return list<array<string, mixed>> */
    private function responder(Builder $consulta, int $maximo, Usuario $usuario): array
    {
        return $consulta
            ->with(['tipo.requisitos', 'persona', ...Estudios::USA, 'evaluaciones.area', 'movimientos.area', 'documentos.requisito', 'informes', 'constancia'])
            ->orderByRaw('estado IN (?, ?)', [EstadoExpediente::Entregado->value, EstadoExpediente::Anulado->value])
            ->orderBy('espera_desde')
            ->orderBy('id_tramite_expediente')
            ->limit($maximo)
            ->get()
            ->map(fn (Expediente $expediente) => $this->fila($expediente, $usuario))
            ->all();
    }

    /** @return array<string, mixed> */
    private function fila(Expediente $expediente, Usuario $usuario): array
    {
        $etapas = count(Ruta::ETAPAS);
        $paso = min(Ruta::etapa($expediente) + 1, $etapas);
        $espera = $expediente->espera();

        return [
            'id' => $expediente->id_tramite_expediente,
            'nombre' => $expediente->nombreEstudiante(),
            'dni' => Identidad::numero($expediente->persona),
            'numero' => $expediente->constancia?->numero,
            'constancia' => $expediente->tipo->corto,
            'estado' => $this->corto($expediente),
            ...$this->respuesta($expediente, $usuario),
            'segmentos' => Ruta::segmentos($expediente),
            'paso' => match ($expediente->estado) {
                EstadoExpediente::Entregado => 'Terminado',
                EstadoExpediente::Anulado => "Anulado en el paso {$paso} de {$etapas}",
                default => "Paso {$paso} de {$etapas}",
            }.' · '.Ruta::ETAPAS[$paso - 1][0],
            'tarde' => $espera?->tarde() ? "Hace {$espera->texto()}" : null,
            'url' => route('tramite.personal.expediente', $expediente),
        ];
    }

    /** Cómo se dice en la lista de resultados. */
    private function corto(Expediente $expediente): string
    {
        return match ($expediente->estado) {
            EstadoExpediente::Observado => 'Observado',
            EstadoExpediente::ConDeuda => 'Con deuda',
            EstadoExpediente::Emitido => 'En firma',
            EstadoExpediente::Listo => 'Lista para recoger',
            EstadoExpediente::Entregado => 'Entregada',
            EstadoExpediente::Anulado => 'Anulado',
            default => 'En '.str_replace(' Académica', '', (string) $expediente->quienLoTiene()),
        };
    }

    /**
     * frase: para decirla en voz alta. mensaje: para mandárselo, de tú. nota: con qué cuidado.
     *
     * @return array{frase: string, mensaje: string, nota: ?string}
     */
    private function respuesta(Expediente $expediente, Usuario $usuario): array
    {
        $corto = $expediente->nombreCorto();
        $cuando = Texto::elDia($expediente->espera()?->desde ?? $expediente->entregado_at ?? $expediente->anulado_at ?? $expediente->created_at);
        $tuya = 'Tu '.Texto::minuscula($expediente->tipo->nombre);
        $conNumero = $tuya.($expediente->constancia ? " (N° {$expediente->constancia->numero})" : '');
        $calma = 'No tienes que hacer nada: te escribiremos si falta algo y cuando esté lista.';

        [$frase, $mensaje] = match ($expediente->estado) {
            EstadoExpediente::Observado => $this->observado($expediente, $corto, $tuya, $cuando),
            EstadoExpediente::ConDeuda => (function () use ($expediente, $corto, $tuya, $cuando) {
                $saldo = Saldo::de($expediente)->monto();

                return ["Espera que {$corto} pague {$saldo}.",
                    "{$tuya} espera un pago. Contabilidad revisó tus pagos {$cuando} y encontró un saldo de {$saldo}. Págalo, regístralo en Mis pagos y avísale a Contabilidad desde tu trámite."];
            })(),
            EstadoExpediente::Emitido => ["Está en firma del director desde {$cuando}.",
                "{$conNumero} está en firma del director desde {$cuando}. Te escribiremos cuando puedas recogerla."],
            EstadoExpediente::Listo => ['Ya está firmada: puede venir a recogerla.',
                "{$conNumero} ya está firmada. Recógela en Secretaría Académica con ".Identidad::tu($expediente->persona).'. Si no puedes venir, puede hacerlo otra persona con el suyo.'],
            EstadoExpediente::Entregado => ["Ya se entregó, {$cuando}.",
                "{$conNumero} se entregó {$cuando}. Si necesitas otra, pídela en Mis trámites."],
            EstadoExpediente::Anulado => $expediente->seCerroSuCuenta() ? ["Se cerró su cuenta {$cuando}: la solicitud ya no sigue.",
                "{$tuya} ya no sigue: {$cuando} cerramos la cuenta con la que la pediste. El motivo: ".self::citar($expediente->motivo_anulacion).' Si es un error, escribe a '.self::CORREO.' y lo vemos contigo.',
            ] : ["Se anuló {$cuando}: ya no sigue.",
                "{$tuya} ya no sigue: se anuló {$cuando}. El motivo: ".self::citar($expediente->motivo_anulacion).' Tu pago quedó libre y te sirve si vuelves a pedir la misma constancia en Mis trámites.'],
            EstadoExpediente::EnInforme => [$this->quienLaTiene($expediente, $usuario, $cuando),
                "{$tuya} ya pasó la revisión de pagos. Desde {$cuando}, Coordinación Académica prepara el informe para Dirección. {$calma}"],
            EstadoExpediente::PorEmitir => [$this->quienLaTiene($expediente, $usuario, $cuando),
                "{$tuya} ya pasó todas las revisiones y Secretaría Académica está por emitirla. Te escribiremos cuando puedas recogerla."],
            EstadoExpediente::Registrado, EstadoExpediente::RevisionAcademica, EstadoExpediente::RevisionPagos => [$this->quienLaTiene($expediente, $usuario, $cuando),
                "{$tuya} está en ".Texto::minuscula(Ruta::ETAPAS[Ruta::etapa($expediente)][0]).", en {$expediente->quienLoTiene()}, desde {$cuando}. {$calma}"],
        };

        return [
            'frase' => $frase,
            'mensaje' => $mensaje,
            'nota' => $expediente->estado === EstadoExpediente::ConDeuda ? "El monto, solo a {$corto}." : null,
        ];
    }

    /** @return array{0: string, 1: string} */
    private function observado(Expediente $expediente, string $corto, string $tuya, string $cuando): array
    {
        $pedido = Pedido::de($expediente);
        $oficina = $pedido?->oficina() ?? 'Coordinación Académica';
        $trae = fn (string $posesivo) => CarpetaDeIngreso::resumen(
            array_keys($pedido?->fisico ?? []), $expediente->estudios()->programa, $posesivo);

        if ($pedido?->soloFisico()) {
            return ["Espera que {$corto} traiga {$trae('su')}.",
                "{$tuya} espera {$trae('tu')}. {$oficina} te lo pidió {$cuando}. Se entrega en físico en la Escuela de Posgrado: cuando lo dejes, avísalo en Mis trámites y sigue donde se quedó."];
        }

        return ["Espera que {$corto} corrija ".($pedido?->queCorregir('su') ?? 'su solicitud').'.',
            "{$tuya} espera una corrección. {$oficina} te la pidió {$cuando}: ".self::citar($pedido?->texto)
                .($pedido?->fisico ? " Además, trae en físico a la Escuela de Posgrado {$trae('tu')}." : '').' Corrígelo en Mis trámites y sigue donde se quedó.'];
    }

    /** "La tienes tú, en «Por revisar», desde el martes 15/12." o "La tiene Contabilidad desde hoy a las 11:20." */
    private function quienLaTiene(Expediente $expediente, Usuario $usuario, string $cuando): string
    {
        [$area, $cola] = match ($expediente->estado) {
            EstadoExpediente::Registrado => [Area::SECRETARIA, 'recibir'],
            EstadoExpediente::RevisionAcademica => [Area::COORDINACION, 'revisar'],
            EstadoExpediente::RevisionPagos => [Area::CONTABILIDAD, 'revisar'],
            EstadoExpediente::EnInforme => [Area::COORDINACION, 'informar'],
            EstadoExpediente::PorEmitir => [Area::SECRETARIA, 'emitir'],
        };

        return $this->areas->perteneceA($usuario, $area)
            ? 'La tienes tú, en «'.Colas::COLAS[$cola][0]."», desde {$cuando}."
            : "La tiene {$expediente->quienLoTiene()} desde {$cuando}.";
    }

    /** Lo que escribió la oficina, en una línea y con su punto: «Falta la firma». */
    private static function citar(?string $texto): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $texto));

        return "«{$texto}»".(preg_match('/[.!?…]$/u', $texto) ? '' : '.');
    }
}
