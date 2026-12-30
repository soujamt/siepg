<?php

namespace App\Http\Controllers\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\ClaseInforme;
use App\Http\Controllers\Controller;
use App\Mail\Tramite\ClaveNuevaMail;
use App\Mail\Tramite\CodigoDeRegistroMail;
use App\Mail\Tramite\ConstanciaListaMail;
use App\Mail\Tramite\CorreoTramite;
use App\Mail\Tramite\CuentaCerradaMail;
use App\Mail\Tramite\ExpedienteAnuladoMail;
use App\Mail\Tramite\ExpedienteConDeudaMail;
use App\Mail\Tramite\ExpedienteObservadoMail;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Documento;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Informe;
use App\Models\Tramite\Movimiento;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use Illuminate\Database\Eloquent\Collection;

/**
 * Muestra los correos del módulo con datos de ejemplo, para revisar su diseño en el navegador.
 * Solo existe en local (ver routes/tramite.php) y no toca la base de datos.
 */
class PreviewCorreoController extends Controller
{
    public const CORREOS = ['observado', 'observado-recepcion', 'fisico', 'los-dos', 'con-deuda', 'lista', 'anulado', 'codigo', 'clave', 'cuenta-cerrada'];

    public function __invoke(string $correo): CorreoTramite
    {
        $mail = match ($correo) {
            'observado' => $this->observado(Area::COORDINACION, 'El récord académico no tiene la firma ni el sello de la oficina que lo emite.', ['record']),
            'observado-recepcion' => $this->observado(Area::SECRETARIA, 'La solicitud simple no tiene tu firma.', ['solicitud']),
            'fisico' => $this->observado(Area::COORDINACION, 'Tu récord está conforme. Para seguir, falta completar tu carpeta de ingreso.', [], ['fotos', 'dni']),
            'los-dos' => $this->observado(Area::COORDINACION, 'El récord académico está cortado: no se ve el promedio.', ['record'], ['partida']),
            'con-deuda' => new ExpedienteConDeudaMail($this->expediente()),
            'lista' => new ConstanciaListaMail($this->expediente()),
            'anulado' => new ExpedienteAnuladoMail($this->expediente(), $this->area(Area::SECRETARIA), 'Nos pediste anularla porque ya no la necesitas.'),
            'codigo' => new CodigoDeRegistroMail('INÉS', '482016'),
            'clave' => new ClaveNuevaMail(new Persona(['nombre' => 'ELENA']), route('tramite.cuenta.clave', 'de-ejemplo')),
            'cuenta-cerrada' => new CuentaCerradaMail($this->expediente(), $this->area(Area::SECRETARIA), 'El récord académico que adjuntaste es de otra persona, así que no pudimos comprobar que estos datos sean tuyos.', [$this->expediente()->codigo]),
            default => abort(404),
        };

        return $mail->enVistaPrevia();
    }

    private function observado(string $area, string $texto, array $requisitos, array $fisico = []): ExpedienteObservadoMail
    {
        $movimiento = (new Movimiento)->forceFill([
            'id_tramite_movimiento' => 1,
            'accion' => AccionMovimiento::Observar,
            'datos' => ['texto' => $texto, 'requisitos' => $requisitos, 'fisico' => $fisico],
        ])->setRelation('area', $this->area($area));

        return new ExpedienteObservadoMail($this->expediente()->setRelation('movimientos', new Collection([$movimiento])));
    }

    /** Un expediente con lo que leen los correos, sin guardar. */
    private function expediente(): Expediente
    {
        $requisito = fn (int $id, string $codigo, string $nombre) => (new Requisito)->forceFill(['id_tramite_requisito' => $id, 'codigo' => $codigo, 'nombre' => $nombre]);
        $requisitos = new Collection([$requisito(1, 'solicitud', 'Solicitud simple'), $requisito(2, 'record', 'Récord académico')]);
        $tipo = (new Tipo(['nombre' => 'Constancia de no adeudo']))->setRelation('requisitos', $requisitos);
        $informe = (new Informe)->forceFill(['clase' => ClaseInforme::Deuda, 'monto_deuda' => 2450, 'cuadro' => [
            ['ciclo' => 'III ciclo', 'detalle' => '2 mensualidades por pagar', 'saldo' => 700],
            ['ciclo' => 'IV ciclo', 'detalle' => 'Todo el ciclo por pagar', 'saldo' => 1750],
        ]]);

        return (new Expediente)->forceFill(['id_tramite_expediente' => 0, 'codigo' => 'EXP-2026-0124'])->setRelations([
            'tipo' => $tipo,
            'persona' => new Persona(['nombre' => 'ANA MARÍA', 'nombre_completo' => 'ANA MARÍA PRUEBA ROJAS', 'id_tipo_documento' => 1]),
            'pago' => (new Pago)->forceFill(['pago_monto' => 30]),
            'constancia' => new Constancia(['numero' => 'CNA0039']),
            'informes' => new Collection([$informe]),
            'evaluaciones' => new Collection,
            'documentos' => $requisitos->map(fn (Requisito $r) => (new Documento)->forceFill(['id_tramite_requisito' => $r->getKey(), 'vigente' => true])->setRelation('requisito', $r)),
            'movimientos' => new Collection,
            'admitido' => null,
        ]);
    }

    private function area(string $codigo): Area
    {
        return new Area(['codigo' => $codigo, 'nombre' => $codigo === Area::SECRETARIA ? 'Secretaría Académica' : 'Coordinación Académica']);
    }
}
