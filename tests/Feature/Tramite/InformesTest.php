<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\Informes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Informes que genera el sistema al revisar los pagos y al informar a Dirección: número por área y año,
 * texto con los datos del expediente, firma del responsable y PDF guardado.
 */
class InformesTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    private const ANIO = 2031;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteConDeuda::class]);
        $this->travelTo(now()->setDate(self::ANIO, 3, 10)->setTime(9, 0));
    }

    public function test_cada_paso_genera_su_informe_con_numero_por_area(): void
    {
        $expediente = $this->enPagos();
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);

        $noAdeudo = $expediente->informes->sole();
        $this->assertSame(ClaseInforme::NoAdeudo, $noAdeudo->clase);
        $this->assertSame('001-2031-CONT-EPG', $noAdeudo->numero);
        $this->assertSame($this->contabilidad->id_tramite_area, $noAdeudo->id_tramite_area);
        $this->assertSame($expediente->revisionDe('contabilidad')->id_tramite_evaluacion, $noAdeudo->id_tramite_evaluacion);
        $this->assertSame('2031-03-10', $noAdeudo->fecha->toDateString());
        $this->assertStringContainsString("Mediante el expediente {$expediente->codigo}", $noAdeudo->antecedentes);
        $this->assertStringContainsString('Coordinación Académica aprobó la revisión académica el 10/03/2031', $noAdeudo->antecedentes);
        $this->assertStringContainsString('no mantiene deuda', $noAdeudo->conclusion);
        $this->assertStringContainsString("Informe de no adeudo Nº {$noAdeudo->numero}", $expediente->movimientos->last()->descripcion);

        // El PDF se guarda al confirmarse el paso
        $this->assertNotNull($noAdeudo->ruta_pdf);
        Storage::disk(AlmacenDocumentos::DISCO)->assertExists($noAdeudo->ruta_pdf);
        $this->assertStringStartsWith('%PDF', Storage::disk(AlmacenDocumentos::DISCO)->get($noAdeudo->ruta_pdf));

        // Coordinación numera aparte y cita el informe de Contabilidad
        $expediente = $this->flujo->informar($expediente, $this->coordinador);
        $direccion = $expediente->informes->firstWhere('clase', ClaseInforme::Direccion);
        $this->assertSame('001-2031-COORD-EPG', $direccion->numero);
        $this->assertSame("Informe Nº 001-2031-CONT-EPG · Expediente {$expediente->codigo}", $direccion->referencia);
        $this->assertStringContainsString('Con el Informe Nº 001-2031-CONT-EPG, el Área de Contabilidad', $direccion->antecedentes);
        $this->assertNotNull($expediente->informado_at);

        // El siguiente de Contabilidad es el 002
        $otro = $this->flujo->sinDeuda($this->enPagos(), $this->contable);
        $this->assertSame('002-2031-CONT-EPG', $otro->informes->sole()->numero);
    }

    public function test_con_deuda_genera_el_informe_de_deuda_y_al_pagar_otro_de_no_adeudo(): void
    {
        $expediente = $this->flujo->conDeuda($this->enPagos(), $this->contable, 450, 'Pensiones de enseñanza del ciclo 2030-II.');

        $deuda = $expediente->informes->sole();
        $this->assertSame(ClaseInforme::Deuda, $deuda->clase);
        $this->assertSame('450.00', $deuda->monto_deuda);
        $this->assertStringStartsWith('VERIFICACIÓN DE PAGOS EFECTUADOS', $deuda->asunto);
        $this->assertStringContainsString("Pensiones de enseñanza del ciclo 2030-II.\nSaldo pendiente: S/ 450.00.", $deuda->analisis);
        $this->assertStringContainsString('No procede la emisión', $deuda->conclusion);

        $html = app(Informes::class)->vista($deuda)->render();
        $this->assertStringContainsString('IV. RECOMENDACIONES', $html, 'Son dos: va en plural');

        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $this->assertSame(['001-2031-CONT-EPG', '002-2031-CONT-EPG'], $expediente->informes->pluck('numero')->all());
        $this->assertSame(ClaseInforme::NoAdeudo, $expediente->informes->last()->clase);
    }

    public function test_lo_firma_el_responsable_con_su_firma_cargada(): void
    {
        // Sin responsable: lo firma quien lo genera, a mano
        $sinResponsable = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $this->assertSame($this->contable->id_usuario, $sinResponsable->firmado_por);
        $this->assertFalse($sinResponsable->con_firma);
        $this->assertStringContainsString('Firma y sello', app(Informes::class)->vista($sinResponsable)->render());
        $this->assertStringContainsString('Contador – Escuela de Posgrado', $sinResponsable->firmante_cargo, 'Su cargo en el área');

        // Con responsable y su firma: lo firma él aunque lo genere otra persona
        $responsable = $this->otroDeContabilidad();
        $this->contabilidad->update(['id_usuario_responsable' => $responsable->id_usuario]);
        Storage::disk(AlmacenDocumentos::DISCO)->put('firmas/prueba.png', $this->png());
        Firma::create(['id_usuario' => $responsable->id_usuario, 'ruta' => 'firmas/prueba.png', 'ancho' => 600, 'alto' => 200, 'tamano' => 100, 'cargado_por' => $this->administrador()->id_usuario]);

        $firmado = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $this->assertSame($responsable->id_usuario, $firmado->firmado_por);
        $this->assertSame($this->contable->id_usuario, $firmado->elaborado_por);
        $this->assertTrue($firmado->con_firma);
        $html = app(Informes::class)->vista($firmado)->render();
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('Firma y sello', $html);
    }

    public function test_el_numero_y_la_fecha_se_pueden_cambiar(): void
    {
        $informes = app(Informes::class);
        $expediente = $this->enPagos();
        $borrador = $informes->borrador($expediente, ClaseInforme::NoAdeudo);
        $this->assertSame('1', $borrador['correlativo']);
        $this->assertSame('-2031-CONT-EPG', $informes->sufijo(ClaseInforme::NoAdeudo));
        $this->assertStringStartsWith(Ajuste::CARGO_DIRECTOR, $borrador['para']);

        // Continúa la numeración que llevaban a mano, con la fecha en que se hizo: el siguiente es el 146
        $this->travelTo(now()->setDate(self::ANIO, 3, 12));
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable, ['correlativo' => '145', 'fecha' => '2031-03-11'] + $borrador);
        $informe = $expediente->informes->sole();
        $this->assertSame('145-2031-CONT-EPG', $informe->numero);
        $this->assertSame('2031-03-11', $informe->fecha->toDateString());
        $this->assertSame('146', $informes->borrador($this->enPagos(), ClaseInforme::NoAdeudo)['correlativo']);

        // Un número usado, una fecha futura o un texto vacío no pasan, y el paso no se da
        foreach ([
            [['correlativo' => '145'], 'ya existe'],
            [['correlativo' => 'abc'], 'número entero'],
            [['fecha' => '2031-03-13'], 'posterior a hoy'],
            [['fecha' => '2031-03-11'], 'anterior a la solicitud'],
            [['conclusion' => '  '], 'Conclusión'],
        ] as [$cambio, $mensaje]) {
            $siguiente = $this->enPagos();
            try {
                $this->flujo->sinDeuda($siguiente, $this->contable, $cambio + $informes->borrador($siguiente, ClaseInforme::NoAdeudo));
                $this->fail("Debió rechazar: {$mensaje}");
            } catch (TramiteException $e) {
                $this->assertStringContainsString($mensaje, $e->getMessage());
            }
            $this->assertSame(0, $siguiente->informes()->count());
            $this->assertSame(EstadoExpediente::RevisionPagos, $siguiente->fresh()->estado);
        }
    }

    public function test_el_informe_para_direccion_pide_confirmar(): void
    {
        $expediente = $this->flujo->sinDeuda($this->enPagos(), $this->contable);

        $this->expectExceptionMessage('documentos administrativos pendientes');
        $this->flujo->informar($expediente, $this->coordinador, ['confirmado' => false]);
    }

    public function test_texto_del_pdf_y_datos_de_administracion(): void
    {
        Ajuste::guardar(Ajuste::claveDelAnio(self::ANIO), 'Año de Prueba del Trámite', $this->administrador());
        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, 'Dr. Daniel Prueba Director', $this->administrador());

        $expediente = $this->flujo->sinDeuda($this->enPagos(), $this->contable);
        $informe = $expediente->informes->sole();
        $html = app(Informes::class)->vista($informe)->render();

        $this->assertStringContainsString('“Año de Prueba del Trámite”', $html);
        $this->assertStringContainsString('INFORME Nº 001-2031-CONT-EPG', $html);
        $this->assertStringContainsString('Dr. Daniel Prueba Director<br />', $html);
        $this->assertStringContainsString('Área de Contabilidad – Escuela de Posgrado', $html);
        $this->assertStringContainsString('Pucallpa, 10 de marzo de 2031', $html);
        $this->assertStringContainsString('C.c.: Archivo', $html);

        // Otro año sin nombre registrado: no lleva la línea
        Ajuste::guardar(Ajuste::claveDelAnio(self::ANIO), '', $this->administrador());
        $this->assertStringNotContainsString('class="anio"', app(Informes::class)->vista($informe->fresh())->render());
    }

    public function test_el_pdf_lo_ve_el_personal_que_ve_el_expediente(): void
    {
        $informe = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $url = route('tramite.personal.informe.pdf', $informe);

        $this->conSesion($this->contable)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="informe-001-2031-cont-epg.pdf"');

        // Si el archivo se perdió, lo vuelve a armar
        Storage::disk(AlmacenDocumentos::DISCO)->delete($informe->ruta_pdf);
        $this->conSesion($this->secretaria)->get($url)->assertOk();
        Storage::disk(AlmacenDocumentos::DISCO)->assertExists($informe->fresh()->ruta_pdf);

        Auth::guard(AccesoPersonal::GUARD)->logout();
        $this->get($url)->assertRedirect();
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** Recibido y con la revisión académica aprobada: le toca a Contabilidad. */
    private function enPagos(): Expediente
    {
        return $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
    }

    private function otroDeContabilidad(): Usuario
    {
        $otro = Usuario::query()->whereKeyNot([$this->contable->id_usuario, $this->secretaria->id_usuario, $this->coordinador->id_usuario])
            ->where('usuario_estado', 1)->orderBy('id_usuario')->firstOrFail();
        $this->contabilidad->usuarios()->syncWithoutDetaching([$otro->id_usuario => ['cargo' => 'Jefe de Contabilidad']]);

        return $otro;
    }

    private function png(): string
    {
        $imagen = imagecreatetruecolor(600, 200);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 0, 0, 0, 127));
        imagesetthickness($imagen, 6);
        imageline($imagen, 20, 150, 580, 40, imagecolorallocate($imagen, 20, 30, 120));
        ob_start();
        imagepng($imagen);

        return (string) ob_get_clean();
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }
}
