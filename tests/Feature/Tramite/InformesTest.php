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
use App\Services\Tramite\CuadroDeuda;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Informes;
use App\Services\Tramite\Texto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Informes que genera el sistema al revisar los pagos y al informar a Dirección: número por área y año (en
 * Contabilidad, con las iniciales de quien firma), texto con los datos del expediente, firma del responsable,
 * cuadro de pagos por ciclo en el de deuda y PDF guardado.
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
        $this->assertSame('001/CPC', $noAdeudo->numero, 'Número y las iniciales de quien firma');
        $this->assertSame($this->contabilidad->id_tramite_area, $noAdeudo->id_tramite_area);
        $this->assertSame($expediente->revisionDe('contabilidad')->id_tramite_evaluacion, $noAdeudo->id_tramite_evaluacion);
        $this->assertSame('2031-03-10', $noAdeudo->fecha->toDateString());
        $this->assertSame('CONSTANCIA DE NO ADEUDO', $noAdeudo->asunto);
        $this->assertNull($noAdeudo->referencia);
        $this->assertStringStartsWith("Mediante el expediente {$expediente->codigo}, el estudiante solicita una Constancia de", $noAdeudo->antecedentes);
        $this->assertStringContainsString('no registra deuda pendiente por concepto de pensiones de enseñanza', $noAdeudo->analisis);
        $this->assertStringContainsString('se encuentra al día en sus obligaciones económicas', $noAdeudo->conclusion);
        $this->assertStringStartsWith('Se recomienda dar continuidad al trámite', $noAdeudo->recomendacion);
        $this->assertStringContainsString("Informe de no adeudo Nº {$noAdeudo->numero}", $expediente->movimientos->last()->descripcion);

        // El PDF se guarda al confirmarse el paso
        $this->assertNotNull($noAdeudo->ruta_pdf);
        Storage::disk(AlmacenDocumentos::DISCO)->assertExists($noAdeudo->ruta_pdf);
        $this->assertStringStartsWith('%PDF', Storage::disk(AlmacenDocumentos::DISCO)->get($noAdeudo->ruta_pdf));

        // Coordinación numera aparte, con el año y las iniciales de quien firma, y cita el informe de Contabilidad
        $expediente = $this->flujo->informar($expediente, $this->coordinador);
        $direccion = $expediente->informes->firstWhere('clase', ClaseInforme::Direccion);
        $this->assertSame('001-2031-CPC', $direccion->numero);
        $this->assertSame("Informe Nº 001/CPC · Expediente {$expediente->codigo}", $direccion->referencia);
        $this->assertStringStartsWith('CONSTANCIA DE EGRESADO – ', $direccion->asunto);
        $this->assertStringContainsString("emisión de la Constancia de egresado, solicitada con el expediente {$expediente->codigo}", $direccion->antecedentes);
        $this->assertStringContainsString('ha cumplido con el pago de las pensiones de enseñanza', $direccion->analisis);
        $this->assertStringContainsString('de conformidad con lo señalado en el Informe N.° 001/CPC del Área contable', $direccion->analisis);
        $this->assertStringContainsString('para la emisión de la Constancia de egresado, al no registrar deudas pendientes', $direccion->conclusion);
        $this->assertMatchesRegularExpression('/se encuentra expedit[oa] para/u', $direccion->conclusion, 'Expedito, no «expedido»');
        $this->assertStringStartsWith('En mérito a lo expuesto, se recomienda la emisión de la Constancia de egresado, a favor de', $direccion->recomendacion);
        $this->assertNotNull($expediente->informado_at);

        $html = app(Informes::class)->vista($direccion)->render();
        $this->assertStringContainsString('INFORME Nº 001-2031-CPC', $html);
        $this->assertStringContainsString('III. CONCLUSIONES', $html);
        $this->assertStringContainsString('IV. RECOMENDACIONES', $html);
        $this->assertStringContainsString(Informes::CIERRE, $html);

        // El siguiente de Contabilidad es el 002
        $otro = $this->flujo->sinDeuda($this->enPagos(), $this->contable);
        $this->assertSame('002/CPC', $otro->informes->sole()->numero);
    }

    public function test_con_deuda_genera_el_informe_de_deuda_y_al_pagar_otro_de_no_adeudo(): void
    {
        $cuadro = CuadroDeuda::desde([
            ['ciclo' => 'I ciclo', 'detalle' => '4 pagos: S/ 401, S/ 401, S/ 410 y S/ 392', 'saldo' => ''],
            ['ciclo' => 'II ciclo', 'detalle' => '', 'saldo' => ''], // vacía: no sale
            ['ciclo' => 'V ciclo', 'detalle' => '3 mensualidades pagadas', 'saldo' => '1,068.00'],
            ['ciclo' => 'VI ciclo', 'detalle' => 'no registra pago de pensión', 'saldo' => '450,5'],
        ]);
        $expediente = $this->flujo->conDeuda($this->enPagos(), $this->contable, $cuadro);

        $deuda = $expediente->informes->sole();
        $this->assertSame(ClaseInforme::Deuda, $deuda->clase);
        $this->assertSame('1518.50', $deuda->monto_deuda, 'La suma de los saldos');
        $this->assertCount(3, $deuda->cuadro);
        $this->assertStringStartsWith('VERIFICACIÓN DE PAGOS EFECTUADOS – ', $deuda->asunto);
        $this->assertStringEndsWith('se presentan los pagos realizados por ciclo:', $deuda->analisis);
        $this->assertStringContainsString('mantiene deuda pendiente de S/ 1,518.50 (V ciclo: S/ 1,068.00; VI ciclo: S/ 450.50), por lo que no procede la emisión', $deuda->conclusion);
        $this->assertStringContainsString(Informes::CORREO_CONTABILIDAD, $deuda->recomendacion);
        $this->assertSame('V ciclo: S/ 1,068.00 (3 mensualidades pagadas). VI ciclo: S/ 450.50 (no registra pago de pensión).',
            $expediente->revisionDe('contabilidad')->observacion, 'El estudiante ve los ciclos que debe');

        $html = app(Informes::class)->vista($deuda)->render();
        $this->assertStringContainsString('IV. RECOMENDACIONES', $html);
        $this->assertStringContainsString('<strong>I ciclo:</strong>', $html);
        $this->assertStringContainsString('4 pagos: S/ 401, S/ 401, S/ 410 y S/ 392.', $html);
        $this->assertStringNotContainsString('II ciclo:', $html);
        $this->assertMatchesRegularExpression('/Saldo pendiente:\s+<strong class="junto">S\/ 1,068\.00<\/strong>/', $html);
        $this->assertStringContainsString('Hago propicia la ocasión para reiterarle mi estima personal.', $html);

        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $this->assertSame(['001/CPC', '002/CPC'], $expediente->informes->pluck('numero')->all());
        $this->assertSame(ClaseInforme::NoAdeudo, $expediente->informes->last()->clase);
    }

    public function test_lo_firma_el_responsable_con_su_firma_cargada(): void
    {
        // Sin responsable: lo firma quien lo genera, a mano
        $sinResponsable = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $this->assertSame($this->contable->id_usuario, $sinResponsable->firmado_por);
        $this->assertFalse($sinResponsable->con_firma);
        $this->assertStringNotContainsString('data:image/png;base64,', app(Informes::class)->vista($sinResponsable)->render());
        $this->assertSame(Informes::AREA_CONTABLE, $sinResponsable->firmante_cargo, 'El formato del Área contable no lleva el cargo');

        // Con responsable y su firma: lo firma él aunque lo genere otra persona
        $responsable = $this->otroDeContabilidad();
        $this->contabilidad->update(['id_usuario_responsable' => $responsable->id_usuario]);
        Storage::disk(AlmacenDocumentos::DISCO)->put('firmas/prueba.png', $this->png());
        Firma::create(['id_usuario' => $responsable->id_usuario, 'ruta' => 'firmas/prueba.png', 'ancho' => 600, 'alto' => 200, 'tamano' => 100, 'cargado_por' => $this->administrador()->id_usuario]);

        $firmado = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $this->assertSame($responsable->id_usuario, $firmado->firmado_por);
        $this->assertSame($this->contable->id_usuario, $firmado->elaborado_por);
        $this->assertTrue($firmado->con_firma);
        $this->assertMatchesRegularExpression('/^\d{3}(\/\p{Lu}{1,4})?$/u', $firmado->numero);
        $this->assertStringEndsNotWith('/CPC', $firmado->numero, 'Lleva las iniciales del responsable, no las de quien lo genera');
        $html = app(Informes::class)->vista($firmado)->render();
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertSame([$firmado->firmante_nombre, 'ÁREA CONTABLE'], app(Informes::class)->alPie($this->contabilidad, $responsable), 'Lo que muestra Administración al cargar la firma');
    }

    public function test_si_el_responsable_ya_no_puede_firma_quien_lo_genera(): void
    {
        $responsable = $this->otroDeContabilidad();
        $this->contabilidad->update(['id_usuario_responsable' => $responsable->id_usuario]);
        $this->assertTrue($responsable->is($this->contabilidad->fresh()->quienFirma()));

        // Su usuario quedó inactivo en SIEPG
        $responsable->update(['usuario_estado' => 0]);
        $this->assertNull($this->contabilidad->fresh()->quienFirma());
        $this->assertSame($this->contable->id_usuario, $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole()->firmado_por);

        // Dejó el área
        $responsable->update(['usuario_estado' => 2]);
        $this->assertTrue($responsable->is($this->contabilidad->fresh()->quienFirma()));
        $this->contabilidad->usuarios()->detach($responsable->id_usuario);
        $this->assertNull($this->contabilidad->fresh()->quienFirma());
        $this->assertSame($this->contable->id_usuario, $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole()->firmado_por);
    }

    public function test_el_numero_y_la_fecha_se_pueden_cambiar(): void
    {
        $informes = app(Informes::class);
        $expediente = $this->enPagos();
        $borrador = $informes->borrador($expediente, ClaseInforme::NoAdeudo);
        $this->assertSame('1', $borrador['correlativo']);
        $this->assertSame('/CPC', $informes->sufijo(ClaseInforme::NoAdeudo, $this->contable));
        $this->assertSame('-2031-CPC', $informes->sufijo(ClaseInforme::Direccion, $this->coordinador));
        $this->assertStringStartsWith(Ajuste::CARGO_DIRECTOR, $borrador['para']);

        // Continúa la numeración que llevaban a mano, con la fecha en que se hizo: el siguiente es el 146
        $this->travelTo(now()->setDate(self::ANIO, 3, 12));
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable, ['correlativo' => '145', 'fecha' => '2031-03-11'] + $borrador);
        $informe = $expediente->informes->sole();
        $this->assertSame('145/CPC', $informe->numero);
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

        $this->assertStringContainsString('“AÑO DE PRUEBA DEL TRÁMITE”', $html);
        $this->assertStringContainsString('RUC 20154598244', $html);
        $this->assertStringContainsString('INFORME Nº 001/CPC', $html);
        $this->assertStringContainsString('<strong>Dr. DANIEL PRUEBA DIRECTOR</strong>', $html, 'El nombre en mayúsculas y el grado como está');
        $this->assertStringContainsString(Informes::AREA_CONTABLE, $html);
        $this->assertStringContainsString('Pucallpa, 10 de marzo del 2031', $html);
        $this->assertStringContainsString('III. CONCLUSIONES', $html);
        $this->assertStringContainsString('ÁREA CONTABLE', $html);
        $this->assertStringContainsString('CPC<br>C.c.<br>Archivo', $html, 'Las iniciales de quien lo generó');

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
            ->assertHeader('Content-Disposition', 'inline; filename="informe-001-cpc.pdf"');

        // Si el archivo se perdió, lo vuelve a armar
        Storage::disk(AlmacenDocumentos::DISCO)->delete($informe->ruta_pdf);
        $this->conSesion($this->secretaria)->get($url)->assertOk();
        Storage::disk(AlmacenDocumentos::DISCO)->assertExists($informe->fresh()->ruta_pdf);

        Auth::guard(AccesoPersonal::GUARD)->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_administracion_fija_con_que_numero_sigue(): void
    {
        $informes = app(Informes::class);
        $this->assertSame('Nº 001', 'Nº '.$informes->siguienteNumeroDelArea($this->contabilidad), 'Sin responsable aún no hay iniciales');

        // Continúa la numeración del Word: el último fue el 270
        $informes->fijarSiguiente($this->contabilidad, 271);
        $this->assertSame('271', $informes->borrador($this->enPagos(), ClaseInforme::NoAdeudo)['correlativo']);
        $informe = $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole();
        $this->assertSame('271/CPC', $informe->numero);
        $this->assertSame(272, $informes->siguienteDelArea($this->contabilidad));

        // Un número usado no
        try {
            $informes->fijarSiguiente($this->contabilidad, 271);
            $this->fail('Debió rechazar un número usado');
        } catch (TramiteException $e) {
            $this->assertStringContainsString('ya se usó este año', $e->getMessage());
        }

        // Uno anterior libre sí, y después salta los usados
        $informes->fijarSiguiente($this->contabilidad, 270);
        $this->assertSame(270, $informes->siguienteDelArea($this->contabilidad));
        $this->assertSame('270/CPC', $this->flujo->sinDeuda($this->enPagos(), $this->contable)->informes->sole()->numero);
        $this->assertSame(272, $informes->siguienteDelArea($this->contabilidad));
    }

    public function test_el_cuadro_de_deuda_revisa_sus_filas(): void
    {
        $this->assertSame(1068.0, CuadroDeuda::monto('1,068.00'));
        $this->assertSame(450.5, CuadroDeuda::monto('450,5'));
        $this->assertSame(450.0, CuadroDeuda::monto('S/ 450'));
        $this->assertSame(0.0, CuadroDeuda::monto(''));
        $this->assertNull(CuadroDeuda::monto('abc'));
        $this->assertSame(['I ciclo', 'II ciclo', 'III ciclo'], array_column(CuadroDeuda::enBlanco(3), 'ciclo'));

        foreach ([
            [[['ciclo' => 'I ciclo', 'detalle' => 'Pagado', 'saldo' => '']], 'al menos un ciclo'],
            [[['ciclo' => 'I ciclo', 'detalle' => '', 'saldo' => ''], ['ciclo' => '', 'detalle' => 'Debe', 'saldo' => '10']], 'Escribe el ciclo de la fila 2'],
            [[['ciclo' => 'I ciclo', 'detalle' => '', 'saldo' => 'mucho']], 'El saldo de la fila 1'],
            [[['ciclo' => 'I ciclo', 'detalle' => str_repeat('x', 151), 'saldo' => '10']], 'El detalle de la fila 1 es muy largo'],
            [[['ciclo' => 'I ciclo', 'detalle' => '', 'saldo' => '99999'], ['ciclo' => 'II ciclo', 'detalle' => '', 'saldo' => '1']], 'menor de S/ 100,000.00'],
            [array_fill(0, 11, ['ciclo' => 'I ciclo', 'detalle' => '', 'saldo' => '1']), 'como mucho 10 filas'],
        ] as [$filas, $mensaje]) {
            try {
                CuadroDeuda::desde($filas);
                $this->fail("Debió rechazar: {$mensaje}");
            } catch (TramiteException $e) {
                $this->assertStringContainsString($mensaje, $e->getMessage());
            }
        }
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** Recibido y con la revisión académica aprobada: le toca a Contabilidad. */
    private function enPagos(): Expediente
    {
        return $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
    }

    /** Otro trabajador en Contabilidad: en SIEPG, su usuario está «asignado» (estado 2). */
    private function otroDeContabilidad(): Usuario
    {
        $otro = Usuario::query()->whereKeyNot([$this->contable->id_usuario, $this->secretaria->id_usuario, $this->coordinador->id_usuario])
            ->where('usuario_estado', 2)->whereHas('trabajador_tipo_trabajador.trabajador')
            ->whereNotIn('id_usuario', $this->contabilidad->usuarios()->select('usuario.id_usuario'))->orderBy('id_usuario')->firstOrFail();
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

    public function test_el_informe_para_direccion_dice_para_que_tramite_la_pidio(): void
    {
        $expediente = $this->flujo->registrar($this->estudiante, $this->egresado, Estudios::deAdmitido($this->admitido), $this->pago(), $this->archivos(),
            null, '  para continuar con mi  trámite de reingreso y adecuación al plan 2025. ');
        $this->assertSame('Reingreso y adecuación al plan 2025', $expediente->finalidad, 'Sin lo que sobra al inicio ni el punto');

        $expediente = $this->flujo->sinDeuda($this->flujo->aprobar($this->flujo->recibir($expediente, $this->secretaria), $this->coordinador), $this->contable);
        $borrador = app(Informes::class)->borrador($expediente, ClaseInforme::Direccion);
        $this->assertSame(['correlativo', 'propuesto', 'fecha', 'confirmado', 'conclusion', 'recomendacion'], array_keys($borrador), 'Coordinación puede cambiar la conclusión');
        $this->assertStringContainsString('para la emisión de la Constancia de egresado, para continuar con su trámite de reingreso y adecuación al plan 2025, al no registrar', $borrador['conclusion']);

        $expediente = $this->flujo->informar($expediente, $this->coordinador, ['confirmado' => true] + $borrador);
        $direccion = $expediente->informes->firstWhere('clase', ClaseInforme::Direccion);
        $this->assertStringContainsString(' – REINGRESO Y ADECUACIÓN AL PLAN 2025 – ', $direccion->asunto);
        $this->assertStringStartsWith('En mérito a lo expuesto, se recomienda la emisión de la Constancia de egresado, para continuar con su trámite de reingreso y adecuación al plan 2025, a favor de', $direccion->recomendacion);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', app(Informes::class)->contenido($direccion)), 'Cabe en una hoja, como los informes de la Escuela');

        // Lo que el estudiante escribe de más al inicio no pasa al informe; las siglas quedan como están
        $this->assertSame('Retiro de maestría', FlujoExpediente::limpiarFinalidad('Para el trámite de retiro de maestría.'));
        $this->assertSame('Examen de subsanación', FlujoExpediente::limpiarFinalidad('examen   de subsanación'));
        $this->assertSame('SUNEDU', Informes::enMinuscula('SUNEDU'));
        $this->assertSame('Maestría en Gestión Pública con mención en Gestión de Proyectos',
            Texto::titulo('MAESTRÍA EN GESTIÓN PÚBLICA CON MENCIÓN EN GESTIÓN DE PROYECTOS'));
        $this->assertSame('retiro', Informes::enMinuscula('Retiro'));
        $this->assertSame('', FlujoExpediente::limpiarFinalidad('   '));
    }
}
