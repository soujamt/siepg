<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Tramite\Requisito;

/**
 * El historial de un expediente dicho en palabras: la oficina en negrita, lo que hizo y, para el personal, quién fue.
 *
 * Al estudiante se le habla de tú y no ve los informes, que son internos (InformePolicy), ni el nombre de quien lo atendió.
 * Usa movimientos.area, informes, constancia, persona y tipo.requisitos (Expediente::cargarDetalle).
 */
final class Historial
{
    private function __construct(private readonly Expediente $expediente, private readonly bool $estudiante)
    {
    }

    /**
     * Las entradas, de la última a la primera.
     *
     * @return list<array{clave: int, cuando: \Carbon\CarbonInterface, quien: string, que: string, cita: ?string, persona: ?string}>
     */
    public static function de(Expediente $expediente, bool $estudiante = false): array
    {
        $historial = new self($expediente, $estudiante);

        return $expediente->movimientos
            ->sortByDesc('id_tramite_movimiento')
            ->map(fn (Movimiento $movimiento) => $historial->linea($movimiento))
            ->values()
            ->all();
    }

    /**
     * Un movimiento dicho fuera de su expediente, para la «Actividad reciente» del inicio: quién fue y qué hizo con el de quién.
     * Usa area, expediente.persona y expediente.tipo.
     *
     * @return array{quien: string, que: string}
     */
    public static function entrada(Movimiento $movimiento): array
    {
        $expediente = $movimiento->expediente;
        // Las dos primeras palabras de su nombre: el código del expediente va debajo
        $de = implode(' ', array_slice(explode(' ', $expediente->nombreEstudiante()), 0, 2));
        $datos = $movimiento->datos ?? [];
        $oficina = $movimiento->area?->oficina() ?? 'Posgrado';

        [$quien, $que] = match ($movimiento->accion) {
            AccionMovimiento::Registrar => [$de, 'pidió su '.Texto::minuscula($expediente->tipo->nombre)],
            AccionMovimiento::Subsanar => [$de, ($datos['entregados'] ?? []) !== [] && ($datos['requisitos'] ?? []) === [] ? 'avisó que entregó sus documentos' : 'envió su corrección'],
            AccionMovimiento::AvisarPago => [$de, 'avisó que ya pagó'],
            AccionMovimiento::Recibir => [$oficina, "recibió la solicitud de {$de}"],
            AccionMovimiento::CorregirDatos => [$oficina, "corrigió los datos de {$de}"],
            AccionMovimiento::Observar => [$oficina, "observó la solicitud de {$de}"],
            AccionMovimiento::Aprobar => [$oficina, "aprobó la revisión de {$de}"],
            AccionMovimiento::SinDeuda => [$oficina, "informó que {$de} no tiene deuda"],
            AccionMovimiento::ConDeuda => [$oficina, "le informó un saldo pendiente a {$de}"],
            AccionMovimiento::Informar => [$oficina, "hizo el informe para Dirección de {$de}"],
            AccionMovimiento::Conformidad => [$oficina, "dio su conformidad a la solicitud de {$de}"],
            AccionMovimiento::Emitir => [$oficina, "generó la constancia de {$de}"],
            AccionMovimiento::Firmar => [$oficina, "registró la firma de la constancia de {$de}"],
            AccionMovimiento::Entregar => [$oficina, "entregó la constancia de {$de}"],
            AccionMovimiento::Anular => [$oficina, (($datos['cuenta'] ?? null) === 'cerrada' ? 'cerró la cuenta' : 'anuló el expediente')." de {$de}"],
        };

        return ['quien' => $quien, 'que' => $que];
    }

    private function linea(Movimiento $movimiento): array
    {
        $deEl = $movimiento->id_usuario_estudiante !== null;
        [$que, $cita] = $this->estudiante ? $this->paraEstudiante($movimiento) : $this->paraPersonal($movimiento);

        return [
            'clave' => $movimiento->id_tramite_movimiento,
            'cuando' => $movimiento->created_at,
            'quien' => $deEl ? ($this->estudiante ? 'Tú' : $this->expediente->nombreCorto()) : ($movimiento->area?->oficina() ?? 'Posgrado'),
            'que' => $que,
            'cita' => $cita,
            'persona' => $deEl || $this->estudiante ? null : Texto::titulo($movimiento->actor),
        ];
    }

    /** @return array{0: string, 1: ?string} lo que hizo y, si citó algo, sus palabras */
    private function paraPersonal(Movimiento $m): array
    {
        $datos = $m->datos ?? [];
        $corto = $this->expediente->nombreCorto();
        $constancia = $datos['numero'] ?? $this->expediente->constancia?->numero;

        return match ($m->accion) {
            AccionMovimiento::Registrar => ['registró la solicitud y adjuntó sus documentos.', null],
            AccionMovimiento::Recibir => ['recibió la solicitud'.match ($datos['confirmo'] ?? null) {
                'cuenta' => ', confirmó los datos de su cuenta nueva',
                'programa' => ', confirmó el programa que agregó',
                default => '',
            }.' y la pasó a Coordinación Académica.', null],
            AccionMovimiento::CorregirDatos => ['corrigió los datos '.(($datos['de'] ?? 'cuenta') === 'cuenta' ? 'de su cuenta' : 'del programa que agregó').": {$datos['que']}.", null],
            AccionMovimiento::Observar => $this->observo($m),
            AccionMovimiento::Subsanar => [$this->respondio($m), $datos['comentario'] ?? null],
            AccionMovimiento::Aprobar => [$m->estado_nuevo === EstadoExpediente::RevisionPagos
                ? 'aprobó la revisión académica y la pasó a Contabilidad.'
                : 'aprobó la revisión académica. Sigue el informe para Dirección.', null],
            AccionMovimiento::SinDeuda => [($m->estado_anterior === EstadoExpediente::ConDeuda || $this->yaDebia($m) ? 'verificó los pagos: ya no tiene deuda.' : 'verificó los pagos: no tiene deuda.')
                .$this->genero(ClaseInforme::NoAdeudo, $m), null],
            AccionMovimiento::ConDeuda => ['verificó los pagos: debe '.Texto::soles($datos['monto'] ?? $this->montoDe($m)).'.'.$this->genero(ClaseInforme::Deuda, $m), null],
            AccionMovimiento::AvisarPago => ['avisó que ya pagó su deuda. Contabilidad volverá a revisar sus pagos.', $datos['comentario'] ?? null],
            AccionMovimiento::Informar => ['generó el Informe para Dirección N° '.$this->informe(ClaseInforme::Direccion, $m).' y pasó el expediente a Secretaría.', null],
            AccionMovimiento::Emitir => ["generó la constancia N° {$constancia}.", null],
            AccionMovimiento::Firmar => ["registró la firma del director. A {$corto} le llegó el correo para recogerla.", null],
            AccionMovimiento::Entregar => ["entregó la constancia N° {$constancia} a {$this->quienRecibio()}.", null],
            AccionMovimiento::Anular => [($datos['cuenta'] ?? null) === 'cerrada' ? 'cerró la cuenta y anuló la solicitud:' : 'anuló el expediente:', $this->expediente->motivo_anulacion],
            AccionMovimiento::Conformidad => ['dio su conformidad.', null],
        };
    }

    /** @return array{0: string, 1: ?string} */
    private function paraEstudiante(Movimiento $m): array
    {
        $datos = $m->datos ?? [];
        $constancia = $datos['numero'] ?? $this->expediente->constancia?->numero;

        return match ($m->accion) {
            AccionMovimiento::Registrar => ['enviaste la solicitud con tus documentos.', null],
            AccionMovimiento::Recibir => ['recibió tu solicitud'.match ($datos['confirmo'] ?? null) {
                'cuenta' => ', confirmó tus datos',
                'programa' => ', confirmó el programa que agregaste',
                default => '',
            }.' y la pasó a Coordinación Académica.', null],
            AccionMovimiento::CorregirDatos => ["{$datos['tus']}.", null],
            AccionMovimiento::Observar => $this->observo($m),
            AccionMovimiento::Subsanar => [$this->respondio($m), $datos['comentario'] ?? null],
            AccionMovimiento::Aprobar => [$m->estado_nuevo === EstadoExpediente::RevisionPagos ? 'aprobó tus documentos y pasó tu solicitud a Contabilidad.' : 'aprobó tus documentos.', null],
            AccionMovimiento::SinDeuda => [$m->estado_anterior === EstadoExpediente::ConDeuda || $this->yaDebia($m) ? 'verificó tus pagos: ya no tienes deudas.' : 'verificó tus pagos: no tienes deudas.', null],
            AccionMovimiento::ConDeuda => ['verificó tus pagos: tienes un saldo de '.Texto::soles($datos['monto'] ?? $this->montoDe($m)).'.', null],
            AccionMovimiento::AvisarPago => ['avisaste a Contabilidad que ya pagaste.', $datos['comentario'] ?? null],
            AccionMovimiento::Informar => ['recomendó a Dirección darte la constancia.', null],
            AccionMovimiento::Emitir => ["generó tu constancia N° {$constancia}.", null],
            AccionMovimiento::Firmar => ['registró la firma del director: ya puedes recogerla.', null],
            AccionMovimiento::Entregar => [$this->expediente->entregadaAlTitular() ? 'te entregó la constancia.' : "entregó tu constancia a {$this->quienRecibio()}.", null],
            AccionMovimiento::Anular => [($datos['cuenta'] ?? null) === 'cerrada' ? 'cerró tu cuenta y anuló tu solicitud.' : 'anuló tu solicitud.', null],
            AccionMovimiento::Conformidad => ['dio su conformidad.', null],
        };
    }

    /**
     * Lo que pidió corregir: los documentos que marcó, los que hay que traer en físico y lo que escribió.
     *
     * @return array{0: string, 1: ?string}
     */
    private function observo(Movimiento $m): array
    {
        $datos = $m->datos;

        if ($datos === null) {
            return [$this->estudiante ? 'te pidió corregir tu solicitud.' : 'la observó.', null];
        }

        $programa = $this->expediente->estudios()->programa;
        $marcados = Texto::enumerar($this->nombres($datos['requisitos'] ?? []));
        $fisico = $datos['fisico'] ?? [];
        $enFisico = $fisico !== []
            ? Texto::cuantos(count($fisico), 'documento').' en físico: '.CarpetaDeIngreso::resumen($fisico, $programa, $this->estudiante ? 'tu' : null)
            : '';
        $antes = ! $this->estudiante && $m->estado_anterior === EstadoExpediente::Registrado ? ' antes de recibirla' : '';
        $te = $this->estudiante ? 'te ' : '';

        $que = match (true) {
            $marcados !== '' && $enFisico !== '' => "{$te}pidió corregir {$marcados} y traer {$enFisico}",
            $marcados !== '' => ($antes !== '' ? "la observó{$antes}: pidió" : "{$te}pidió")." corregir {$marcados}",
            $enFisico !== '' => "{$te}pidió {$enFisico}",
            default => $this->estudiante ? 'te pidió corregir tu solicitud' : "la observó{$antes}",
        };

        return [$que.(filled($datos['texto'] ?? null) ? ':' : '.'), $datos['texto'] ?? null];
    }

    /** Lo que mandó el estudiante para corregir. */
    private function respondio(Movimiento $m): string
    {
        $datos = $m->datos ?? [];
        $requisitos = $this->expediente->tipo->requisitos->concat($this->expediente->documentos->pluck('requisito'))
            ->whereIn('codigo', $datos['requisitos'] ?? [])->unique('codigo')->pluck('nombre')->all();
        $entregados = count($datos['entregados'] ?? []);
        $tu = $this->estudiante;

        $partes = array_filter([
            $requisitos !== [] ? ($tu ? 'enviaste ' : 'envió ').Texto::enumerar($this->nombres($datos['requisitos'])).' corregid'.Texto::terminacion($requisitos) : '',
            $entregados > 0 ? ($tu ? 'avisaste que entregaste ' : 'avisó que entregó ').Texto::parte($entregados, max($entregados, $this->fisicosPedidos($m)), 'documento').' en físico' : '',
        ]);

        return ($partes === [] ? ($tu ? 'respondiste la observación' : 'respondió la observación') : implode(' y ', $partes)).'.';
    }

    /** Cuántos documentos en físico le habían pedido cuando respondió. */
    private function fisicosPedidos(Movimiento $m): int
    {
        $pedido = $this->expediente->movimientos
            ->filter(fn (Movimiento $otro) => $otro->accion === AccionMovimiento::Observar && $otro->id_tramite_movimiento < $m->id_tramite_movimiento)
            ->sortBy('id_tramite_movimiento')->last();

        return count($pedido?->datos['fisico'] ?? []);
    }

    /** @return list<string> "el récord académico", o "tu récord académico" cuando se lo dice al estudiante lo que le pidieron */
    private function nombres(array $codigos): array
    {
        return $this->expediente->tipo->requisitos->concat($this->expediente->documentos->pluck('requisito'))
            ->whereIn('codigo', $codigos)
            ->unique('codigo')
            ->map(fn (Requisito $requisito) => Texto::conArticulo($requisito->nombre))
            ->values()
            ->all();
    }

    private function genero(ClaseInforme $clase, Movimiento $m): string
    {
        $numero = $this->informe($clase, $m);

        return $numero !== '' ? " Generó el {$clase->titulo()} N° {$numero}." : '';
    }

    /** El número del informe que generó ese paso; en los de antes de guardar los datos, el último de su clase. */
    private function informe(ClaseInforme $clase, Movimiento $m): string
    {
        return (string) ($m->datos['informe'] ?? $this->expediente->informes->where('clase', $clase)->last()?->numero);
    }

    private function montoDe(Movimiento $m): ?string
    {
        return $this->expediente->evaluaciones->firstWhere('id_tramite_area', $m->id_tramite_area)?->monto_deuda
            ?? $this->expediente->informes->where('clase', ClaseInforme::Deuda)->last()?->monto_deuda;
    }

    /** Antes de ese paso ya se le había encontrado una deuda. */
    private function yaDebia(Movimiento $m): bool
    {
        return $this->expediente->movimientos->contains(fn (Movimiento $otro) => $otro->accion === AccionMovimiento::ConDeuda && $otro->id_tramite_movimiento < $m->id_tramite_movimiento);
    }

    private function quienRecibio(): string
    {
        return $this->expediente->entregadaAlTitular() ? $this->expediente->nombreCorto() : (string) $this->expediente->entregado_a;
    }
}
