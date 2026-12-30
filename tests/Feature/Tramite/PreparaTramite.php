<?php

namespace Tests\Feature\Tramite;

use App\Models\Admitido;
use App\Models\ConceptoPago;
use App\Models\Pago;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\CuadroDeuda;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\FlujoExpediente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de prueba del módulo de trámite contra la base local de SIEPG: el personal de cada área,
 * la constancia de egresado activa y un estudiante admitido con su pago. Usar junto con DatabaseTransactions.
 *
 * Necesita los catálogos y los usuarios de prueba:
 *   php artisan db:seed --class="Database\Seeders\Tramite\UsuariosPruebaSeeder"
 * Sin esos usuarios (que solo existen en local) las pruebas se saltan.
 */
trait PreparaTramite
{
    use SinNombresRepetidos;

    private FlujoExpediente $flujo;

    private Usuario $secretaria;

    private Usuario $contable;

    private Usuario $coordinador;

    private Area $coordinacion;

    private Area $contabilidad;

    private Tipo $egresado;

    private UsuarioEstudiante $estudiante;

    private Admitido $admitido;

    private UsuarioEstudiante $otroEstudiante;

    private function prepararTramite(): void
    {
        $usuarios = Usuario::query()
            ->whereIn('usuario_correo', ['secretaria@tramite.test', 'contabilidad@tramite.test', 'coordinacion@tramite.test'])
            ->get()->keyBy('usuario_correo');

        if ($usuarios->count() < 3) {
            $this->markTestSkipped('Faltan los usuarios de prueba: ejecuta UsuariosPruebaSeeder en local.');
        }

        Storage::fake(AlmacenDocumentos::DISCO);

        $this->flujo = app(FlujoExpediente::class);
        $this->secretaria = $usuarios['secretaria@tramite.test'];
        $this->contable = $usuarios['contabilidad@tramite.test'];
        $this->coordinador = $usuarios['coordinacion@tramite.test'];
        $this->coordinacion = Area::where('codigo', Area::COORDINACION)->firstOrFail();
        $this->contabilidad = Area::where('codigo', Area::CONTABILIDAD)->firstOrFail();

        $concepto = ConceptoPago::create([
            'concepto_pago' => 'Constancia de egresado (prueba)',
            'concepto_pago_monto' => 70,
            'concepto_pago_estado' => 1,
        ]);
        $this->egresado = Tipo::where('codigo', 'egresado')->firstOrFail();
        $this->egresado->update(['id_concepto_pago' => $concepto->id_concepto_pago, 'activo' => true]);

        $this->admitido = Admitido::query()
            ->whereIn('id_persona', UsuarioEstudiante::query()->select('id_persona'))
            ->orderBy('id_admitido')
            ->firstOrFail();
        $this->estudiante = UsuarioEstudiante::where('id_persona', $this->admitido->id_persona)->firstOrFail();
        $this->otroEstudiante = UsuarioEstudiante::where('id_persona', '!=', $this->admitido->id_persona)->firstOrFail();
    }

    /** Administrativo activo de Soporte Informático: pertenece a Administración del módulo por su área de SIEPG. */
    private function administrador(): Usuario
    {
        return Usuario::query()
            ->whereHas('trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 3)->where('trabajador_tipo_trabajador_estado', 1)
                ->whereHas('trabajador.administrativo', fn ($q) => $q->where('id_area_administrativo', 3)->where('administrativo_estado', 1)))
            ->firstOrFail();
    }

    private function registrar(?Pago $pago = null, ?array $archivos = null): Expediente
    {
        return $this->flujo->registrar(
            $this->estudiante,
            $this->egresado,
            Estudios::deAdmitido($this->admitido),
            $pago ?? $this->pago(),
            $archivos ?? $this->archivos(),
            'Para mi trámite de grado.',
        );
    }

    /** Recibido y revisado por Coordinación y Contabilidad, con el informe hecho: queda por emitir. */
    private function revisado(?Expediente $expediente = null): Expediente
    {
        $expediente = $this->flujo->recibir($expediente ?? $this->registrar(), $this->secretaria);
        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);

        return $this->flujo->informar($expediente, $this->coordinador);
    }

    /** Lo que Secretaría toma del récord al generar la constancia; cada tipo guarda solo lo que su texto lleva. */
    private function record(): array
    {
        return ['fecha_egreso' => '2024-08-04', 'fecha_matricula' => '2024-03-27', 'ciclo' => 'II'];
    }

    /** Cuadro de deuda de una fila: el VI ciclo con su saldo. */
    private function deuda(float $saldo, string $detalle = 'Pensiones de enseñanza.'): CuadroDeuda
    {
        return CuadroDeuda::desde([['ciclo' => 'VI ciclo', 'detalle' => $detalle, 'saldo' => number_format($saldo, 2, '.', '')]]);
    }

    private function pago(int $verificacion = 2, ?int $idPersona = null, ?int $idConcepto = null, float $monto = 70): Pago
    {
        return Pago::create([
            'pago_documento' => '00000000',
            'pago_operacion' => 'PRUEBA-'.uniqid(),
            'pago_monto' => $monto,
            'pago_fecha' => now()->toDateString(),
            'pago_estado' => 1,
            'pago_verificacion' => $verificacion,
            'id_canal_pago' => 1,
            'id_concepto_pago' => $idConcepto ?? $this->egresado->id_concepto_pago,
            'id_persona' => $idPersona ?? $this->estudiante->id_persona,
        ]);
    }

    private function archivos(): array
    {
        return ['solicitud' => $this->pdf('solicitud.pdf'), 'record' => $this->pdf('record.pdf')];
    }

    private function pdf(string $nombre = 'documento.pdf', int $kb = 200): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }
}
