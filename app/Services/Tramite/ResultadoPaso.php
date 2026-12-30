<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Informe;
use App\Models\Tramite\Movimiento;
use App\Models\Usuario;

/**
 * Lo que lee alguien de una oficina justo después de dar un paso: qué hizo, quién lo tiene ahora y cuál sigue en su bandeja. O, si otra
 * persona se le adelantó con la página abierta, quién y cuándo.
 *
 * Sale del último movimiento del expediente, que es el paso que se acaba de dar. Se muestra en el lugar de «Te toca» y dura hasta la
 * siguiente petición. Usa lo de Expediente::cargarDetalle.
 */
final class ResultadoPaso
{
    /** Paso => cola de donde salió el expediente. Entregar y anular no llevan a otro: se vuelve a la lista. */
    private const COLAS = [
        'recibir' => 'recibir',
        'observar-recepcion' => 'recibir',
        'observar' => 'revisar',
        'aprobar' => 'revisar',
        'sin_deuda' => 'revisar',
        'con_deuda' => 'revisar',
        'informar' => 'informar',
    ];

    /** Cola => [lo que queda, "Te quedan 2 por revisar"; cuando no queda nada] */
    private const QUEDAN = [
        'recibir' => ['por recibir', 'No te queda ninguna por recibir.'],
        'emitir' => ['por emitir', 'No te queda ninguna por emitir.'],
        'entregar' => ['por entregar', 'No te queda ninguna por entregar.'],
        'revisar' => ['por revisar', 'No te queda ninguno por revisar.'],
        'informar' => ['por informar', 'No te queda ninguno por informar.'],
    ];

    /**
     * @param  Informe|null  $informe  el que se acaba de generar
     * @param  array{clave: string, cantidad: int, expediente: Expediente}|null  $siguiente  Colas::siguiente
     */
    private function __construct(
        public readonly string $titulo,
        public readonly string $texto,
        /** false: lo hizo otra persona antes. */
        public readonly bool $hecho = true,
        public readonly ?Informe $informe = null,
        public readonly ?array $siguiente = null,
    ) {
    }

    /** El paso que el usuario acaba de dar. */
    public static function de(Expediente $expediente, Usuario $usuario): self
    {
        $movimiento = self::ultimo($expediente);
        $corto = $expediente->nombreCorto();
        $correo = self::tieneCorreo($expediente);
        $informe = null;

        [$titulo, $texto] = match ($movimiento->accion) {
            AccionMovimiento::Recibir => match ($movimiento->datos['confirmo'] ?? null) {
                'cuenta' => ["Recibiste la solicitud y confirmaste los datos de {$corto}",
                    "Ahora la tiene {$expediente->quienLoTiene()}. Cuando {$corto} pida otra constancia, ya no tendrás que comprobarlos."],
                'programa' => ['Recibiste la solicitud y confirmaste el programa que agregó',
                    "Ahora la tiene {$expediente->quienLoTiene()}. Cuando {$corto} pida otra constancia de ese programa, ya no tendrás que comprobarlo."],
                default => ['Recibiste la solicitud', "Ahora la tiene {$expediente->quienLoTiene()}."],
            },
            AccionMovimiento::Observar => self::observacion($expediente),
            AccionMovimiento::Aprobar => ['Aprobaste la revisión académica', $expediente->estado === EstadoExpediente::RevisionPagos
                ? 'Ahora la tiene Contabilidad. Si no hay deuda, vuelve a tu pestaña «Por informar».'
                : 'Contabilidad ya revisó sus pagos: sigue el informe para Dirección.'],
            AccionMovimiento::SinDeuda => ['Generaste el Informe de no adeudo N° '.($informe = self::informe($expediente, ClaseInforme::NoAdeudo))?->numero,
                self::informe($expediente, ClaseInforme::Deuda)
                    ? "Quedó en el expediente, junto al de la deuda. Ahora lo tiene {$expediente->quienLoTiene()}."
                    : "Quedó en el expediente, que ahora tiene {$expediente->quienLoTiene()}."],
            AccionMovimiento::ConDeuda => ['Generaste el Informe de verificación de pagos N° '.($informe = self::informe($expediente, ClaseInforme::Deuda))?->numero,
                ($correo ? "A {$corto} le llegó por correo cuánto debe: ".Texto::soles($informe?->monto_deuda).'.' : "{$corto} verá en su trámite cuánto debe: no tiene un correo registrado.")
                    .' Cuando avise que pagó, vuelve a tu pestaña «Por revisar».'],
            AccionMovimiento::Informar => ['Generaste el Informe para Dirección N° '.($informe = self::informe($expediente, ClaseInforme::Direccion))?->numero,
                'Con los dos informes, ahora le toca a Secretaría Académica generar la constancia.'],
            AccionMovimiento::Entregar => ['Entregaste la constancia',
                'La recibió '.self::quienRecibio($expediente).' el '.$expediente->entregado_at->format('d/m/Y').' a las '.$expediente->entregado_at->format('H:i').'. El expediente quedó terminado.'],
            AccionMovimiento::Anular => $expediente->seCerroSuCuenta() ? self::cuentaCerrada($movimiento, $expediente) : ['Anulaste el expediente', ($correo ? "A {$corto} le llegó el motivo por correo y su" : "{$corto} verá el motivo en su trámite, porque no tiene un correo registrado. Su")
                .' pago de '.Texto::soles($expediente->pago->pago_monto).' quedó libre.'],
            default => ['Listo', "Ahora lo tiene {$expediente->quienLoTiene()}."],
        };

        $clave = $movimiento->accion === AccionMovimiento::Observar && $movimiento->estado_anterior === EstadoExpediente::Registrado
            ? 'observar-recepcion' : $movimiento->accion->value;
        $cola = self::COLAS[$clave] ?? null;
        $siguiente = $cola ? app(Colas::class)->siguiente($usuario, $cola) : null;

        return new self($titulo, $cola && $siguiente === null ? $texto.' '.self::QUEDAN[$cola][1] : $texto, informe: $informe, siguiente: $siguiente);
    }

    /**
     * El usuario pulsó algo que ya no se podía hacer: casi siempre, otra persona dio ese paso mientras tenía la página abierta.
     *
     * @param  string  $habilidad  lo que quiso hacer (ExpedientePolicy)
     */
    public static function ajeno(Expediente $expediente, Usuario $usuario, string $habilidad): self
    {
        $movimiento = self::ultimo($expediente);
        // Lo que hizo: [en tercera persona, de tú, qué, ¿se dice «la»?, la habilidad de ese paso]
        $hizo = match ($movimiento?->accion) {
            AccionMovimiento::Recibir => ['recibió', 'recibiste', 'esta solicitud', true, ['recibir']],
            AccionMovimiento::Observar => $movimiento->estado_anterior === EstadoExpediente::Registrado
                ? ['observó', 'observaste', 'esta solicitud', true, ['recibir']]
                : ['observó', 'observaste', 'este expediente', false, ['observar']],
            AccionMovimiento::Aprobar => ['aprobó', 'aprobaste', 'este expediente', false, ['revisar']],
            AccionMovimiento::SinDeuda => ['generó', 'generaste', 'el informe de no adeudo', false, ['revisarPagos']],
            AccionMovimiento::ConDeuda => ['registró', 'registraste', 'su deuda', false, ['revisarPagos']],
            AccionMovimiento::Informar => ['generó', 'generaste', 'el informe para Dirección', false, ['informar']],
            AccionMovimiento::Emitir => ['generó', 'generaste', 'la constancia', false, ['emitir']],
            AccionMovimiento::Firmar => ['registró', 'registraste', 'la firma', false, ['firmar']],
            AccionMovimiento::Entregar => ['registró', 'registraste', 'la entrega', false, ['entregar']],
            AccionMovimiento::CorregirDatos => ['corrigió', 'corrigiste', 'sus datos', true, ['corregirDatos']],
            AccionMovimiento::Anular => $expediente->seCerroSuCuenta()
                ? ['cerró', 'cerraste', 'esta cuenta', true, ['cerrarCuenta']]
                : ['anuló', 'anulaste', 'este expediente', false, ['anular']],
            default => null,
        };
        $tiene = match (true) {
            $expediente->estado->esFinal() => '',
            in_array($expediente->estado, [EstadoExpediente::Observado, EstadoExpediente::ConDeuda], true) => "ahora espera a {$expediente->nombreCorto()}",
            default => 'ahora '.(($hizo[3] ?? false) ? 'la' : 'lo')." tiene {$expediente->quienLoTiene()}",
        };

        if ($hizo === null || $movimiento->id_usuario === null) {
            return new self('Ese paso ya no se puede dar', 'El expediente cambió mientras lo tenías abierto'.($tiene !== '' ? ": {$tiene}." : '.'), hecho: false);
        }

        $mio = (int) $movimiento->id_usuario === (int) $usuario->id_usuario;
        [$el, $tu, $que, $la, $habilidades] = $hizo;
        $cuando = ($movimiento->created_at->isToday() ? '' : 'el '.$movimiento->created_at->format('d/m').' ').'a las '.$movimiento->created_at->format('H:i');

        return new self(
            $mio ? 'Ya '.$tu.' '.$que : self::nombreDe($movimiento).' ya '.$el.' '.$que,
            ($mio ? "Lo hiciste {$cuando}, en otra pestaña o en otro equipo. " : "Lo hizo {$cuando}, mientras ".($la ? 'la tenías abierta. ' : 'lo tenías abierto. '))
                .(in_array($habilidad, $habilidades, true) ? 'Lo que pulsaste no se hizo dos veces' : 'Lo que pulsaste no se hizo')
                .($tiene !== '' ? ": {$tiene}." : '.'),
            hecho: false,
        );
    }

    /** "por revisar": lo que se dice junto al botón que lleva al siguiente, después de cuántos quedan. Null si no hay otro. */
    public function quedan(): ?string
    {
        return $this->siguiente ? self::QUEDAN[$this->siguiente['clave']][0] : null;
    }

    /** @return array{0: string, 1: string} */
    private static function observacion(Expediente $expediente): array
    {
        $pedido = Pedido::de($expediente);
        $corto = $expediente->nombreCorto();
        $pestana = $pedido->alRecibir() ? '«Por recibir»' : '«Por revisar»';

        if ($pedido->soloFisico()) {
            $cuantos = count($pedido->fisico);

            return ['Le pediste '.Texto::cuantos($cuantos, 'documento')." a {$corto}",
                (self::tieneCorreo($expediente) ? 'Le llegó por correo qué traer y a dónde.' : 'En su trámite verá qué traer y a dónde: no tiene un correo registrado.')
                .' Cuando avise que '.($cuantos === 1 ? 'lo' : 'los')." entregó, vuelve a tu pestaña {$pestana}."];
        }

        return ['Enviaste tu observación', (self::tieneCorreo($expediente) ? "A {$corto} le llegó por correo." : "{$corto} la verá en su trámite: no tiene un correo registrado.")
            .' Cuando '.($pedido->requisitos->isEmpty() ? 'la responda' : 'corrija '.$pedido->queCorregir(null)).", vuelve a tu pestaña {$pestana}."];
    }

    /** @return array{0: string, 1: string} */
    private static function cuentaCerrada(Movimiento $movimiento, Expediente $expediente): array
    {
        $corto = $expediente->nombreCorto();
        $cuantas = (int) ($movimiento->datos['solicitudes'] ?? 1);

        return ["Cerraste la cuenta de {$corto}", ($cuantas > 1 ? 'Sus '.Texto::cuantos($cuantas, 'solicitud', 'solicitudes').' quedaron anuladas' : 'Su solicitud quedó anulada')
            .(self::tieneCorreo($expediente) ? ' y le llegó el motivo por correo' : '').'. El '.Identidad::de($expediente->persona).' ya se puede usar para crear otra cuenta.'];
    }

    /** Si no tiene un correo válido en SIEPG, los avisos no salen (AvisarAlEstudiante) y aquí no se dice que le llegaron. */
    public static function tieneCorreo(Expediente $expediente): bool
    {
        return filter_var(trim((string) $expediente->persona?->correo), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** "Ana María" si la recogió ella; si fue otra persona, su nombre y su documento. */
    public static function quienRecibio(Expediente $expediente): string
    {
        return $expediente->entregadaAlTitular() ? $expediente->nombreCorto() : (string) $expediente->entregado_a;
    }

    private static function informe(Expediente $expediente, ClaseInforme $clase): ?Informe
    {
        return $expediente->informes->where('clase', $clase)->last();
    }

    /** El primer nombre de quien lo hizo, del personal. */
    private static function nombreDe(Movimiento $movimiento): string
    {
        $nombre = $movimiento->usuario?->trabajador_tipo_trabajador?->trabajador?->trabajador_nombre ?: $movimiento->actor;

        return Texto::titulo(strtok(trim((string) $nombre), ' ') ?: 'Alguien de tu oficina');
    }

    private static function ultimo(Expediente $expediente): ?Movimiento
    {
        return $expediente->movimientos->sortBy('id_tramite_movimiento')->last();
    }
}
