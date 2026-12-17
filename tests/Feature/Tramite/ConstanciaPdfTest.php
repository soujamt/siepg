<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteObservado;
use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Informe;
use App\Models\Usuario;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\FuentesConstancia;
use App\Services\Tramite\PlantillaConstancia;
use App\Services\Tramite\TituloConstancia;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** PDF de la constancia, que Secretaría imprime para la firma del director, y el texto de cada tipo. */
class ConstanciaPdfTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ConstanciaLista::class, ExpedienteAnulado::class]);
        $this->travelTo(CarbonImmutable::parse('2031-05-14 10:00'));
    }

    public function test_secretaria_y_administracion_la_imprimen(): void
    {
        $constancia = $this->emitida()->constancia;
        $ruta = route('tramite.personal.constancia.pdf', $constancia);

        foreach ([$this->secretaria, $this->administrador()] as $usuario) {
            $respuesta = $this->conSesion($usuario)->get($ruta)->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $respuesta->getContent());
            $this->assertStringContainsString('constancia-'.strtolower($constancia->numero).'.pdf', $respuesta->headers->get('content-disposition'));
        }

        foreach ([$this->contable, $this->coordinador] as $usuario) {
            $this->conSesion($usuario)->get($ruta)->assertForbidden();
        }

        // Anulada, ya no se imprime
        $this->flujo->anular($constancia->expediente, $this->secretaria, 'El estudiante desistió del trámite.');
        $this->conSesion($this->secretaria)->get($ruta)->assertForbidden();
    }

    public function test_las_pantallas_enlazan_el_pdf(): void
    {
        $expediente = $this->emitida();
        $ruta = route('tramite.personal.constancia.pdf', $expediente->constancia);

        $this->conSesion($this->secretaria)->get(route('tramite.personal.expediente', $expediente))
            ->assertOk()->assertSee('Ver e imprimir la constancia')->assertSee($ruta, false);
        $this->conSesion($this->secretaria)->get(route('tramite.personal.constancias'))
            ->assertOk()->assertSee($ruta, false);

        // Contabilidad ve el expediente, pero no imprime la constancia
        $this->conSesion($this->contable)->get(route('tramite.personal.expediente', $expediente))
            ->assertOk()->assertDontSee($ruta, false);
    }

    public function test_texto_segun_el_tipo_y_el_estudiante(): void
    {
        $constancia = $this->emitida()->constancia;
        $persona = $this->admitido->persona;
        $femenina = (int) $persona->id_genero === 2;
        $html = $this->texto($constancia);

        // La sigla del tipo y el número del año, que comparten todas; y lo que Secretaría tomó del récord
        $this->assertMatchesRegularExpression('/^CE\d{3,}$/', $constancia->numero);
        $this->assertSame(['fecha_egreso' => '2024-08-04'], $constancia->datos);
        $this->assertStringContainsString("alt=\"CONSTANCIA DE EGRESADO N°{$constancia->numero}\"", $html);
        $this->assertStringContainsString('EL QUE SUSCRIBE, DIRECTOR (e) DE LA ESCUELA DE POSGRADO DE LA UNIVERSIDAD NACIONAL DE UCAYALI.', $html);
        $this->assertStringContainsString('HACE CONSTAR QUE:', $html);
        $nombre = e(mb_strtoupper("{$persona->apellido_paterno} {$persona->apellido_materno}, {$persona->nombre}"));
        $this->assertStringContainsString(($femenina ? 'Que la Sra.' : 'Que el Sr.')." <strong>{$nombre}, identificad"
            .($femenina ? 'a' : 'o')." con código de matrícula N.° {$this->admitido->admitido_codigo}</strong>, egresad".($femenina ? 'a' : 'o'), $html);
        $this->assertStringContainsString('ha culminado sus estudios satisfactoriamente el 04 de agosto del 2024', $html);
        $this->assertStringContainsString('<strong>Récord Académico emitido por la Dirección de Registro y Asuntos Académicos</strong>', $html);
        $this->assertStringContainsString($femenina ? 'solicitud de la interesada' : 'solicitud del interesado', $html);
        $this->assertStringContainsString('para los fines que estime convenientes', $html);
        $this->assertStringContainsString('Pucallpa, 14 de mayo del 2031', $html);
        $this->assertStringContainsString('Carretera F. Basadre Km. 6.200. - Pucallpa', $html);

        $constancia->expediente->persona->id_genero = $femenina ? 1 : 2;
        $html = $this->texto($constancia);
        $this->assertStringContainsString($femenina ? 'Que el Sr.' : 'Que la Sra.', $html);
        $this->assertStringContainsString($femenina ? 'identificado con' : 'identificada con', $html);

        // Suscribe con el cargo que registró Administración
        Ajuste::guardar(Ajuste::DIRECTOR_CARGO, 'Directora (e) de la Escuela de Posgrado', $this->administrador());
        $this->assertStringContainsString('LA QUE SUSCRIBE, DIRECTORA (e) DE LA ESCUELA DE POSGRADO DE LA UNIVERSIDAD NACIONAL DE UCAYALI.', $this->texto($constancia));

        // La de no adeudo cita el informe de Contabilidad como la Oficina: 001-2031-INICIALES
        $informe = $constancia->expediente->informes->where('clase', ClaseInforme::NoAdeudo)->last();
        $this->assertMatchesRegularExpression('/^\d{3}-2031-[A-Z0-9]+$/', ConstanciaPdf::referenciaInforme($informe));
        $constancia->expediente->tipo->forceFill(['codigo' => 'noadeudo', 'nombre' => 'Constancia de no adeudo']);
        $html = $this->texto($constancia);
        $this->assertStringContainsString('<strong>no registra deuda pendiente</strong> con esta Escuela de Posgrado', $html);
        $this->assertStringContainsString('<strong>INFORME N.° '.ConstanciaPdf::referenciaInforme($informe).'</strong>', $html);

        // Un dato del récord que no se guardó se nota antes de imprimir
        $constancia->expediente->tipo->forceFill(['codigo' => 'estudios', 'nombre' => 'Constancia de estudios']);
        $this->assertStringContainsString('cursando el <span class="falta">(ciclo sin registrar)</span> ciclo académico', $this->texto($constancia));

        // Un tipo creado en el mantenedor, sin texto propio, usa el general
        $constancia->expediente->tipo->forceFill(['codigo' => 'ordendemerito', 'nombre' => 'Constancia de orden de mérito']);
        $html = $this->texto($constancia);
        $this->assertStringContainsString('CONSTANCIA DE ORDEN DE MÉRITO', $html);
        $this->assertStringContainsString('es estudiante', $html);
        $this->assertStringNotContainsString('ha culminado', $html);

        // Con el texto que escribió Administración
        $constancia->expediente->tipo->forceFill(['plantilla' => '[ESTUDIANTE] tiene _primer puesto_ en [PROGRAMA].']);
        $this->assertStringContainsString('tiene <strong>primer puesto</strong> en', $this->texto($constancia));
    }

    public function test_lo_que_secretaria_toma_del_record(): void
    {
        $texto = PlantillaConstancia::predeterminada('estudios').' Desde el [FECHA DE MATRÍCULA].';
        $this->assertSame(['fecha_matricula', 'ciclo'], PlantillaConstancia::aMano($texto));
        $this->assertSame([], PlantillaConstancia::aMano(PlantillaConstancia::predeterminada('noadeudo')));

        // Solo lo que lleva el texto, limpio
        $this->assertSame(['fecha_matricula' => '2030-03-27', 'ciclo' => 'III'],
            PlantillaConstancia::revisarAMano($texto, ['ciclo' => ' iii ', 'fecha_matricula' => '2030-03-27', 'fecha_egreso' => '2030-01-01']));

        foreach ([
            [['ciclo' => 'III'], 'Falta la fecha de matrícula'],
            [['ciclo' => 'III', 'fecha_matricula' => '2031-05-15'], 'no posterior a hoy'],
            [['ciclo' => 'III', 'fecha_matricula' => '2030-02-30'], 'no es válida'],
            [['ciclo' => 'III', 'fecha_matricula' => '27/03/2030'], 'no es válida'],
            [['ciclo' => 'XIII', 'fecha_matricula' => '2030-03-27'], 'del I al XII'],
            [['fecha_matricula' => '2030-03-27'], 'Elige el ciclo'],
        ] as [$aMano, $mensaje]) {
            try {
                PlantillaConstancia::revisarAMano($texto, $aMano);
                $this->fail("Debió rechazar: {$mensaje}");
            } catch (TramiteException $e) {
                $this->assertStringContainsString($mensaje, $e->getMessage());
            }
        }

        $this->assertSame('04 de agosto del 2030', ConstanciaPdf::fechaDelRecord('2030-08-04'));
        $this->assertNull(ConstanciaPdf::fechaDelRecord('2030-02-30'));
        $this->assertNull(ConstanciaPdf::fechaDelRecord(null));

        // Sin la fecha de egreso no se genera la de egresado
        $expediente = $this->revisado();
        $this->expectException(TramiteException::class);
        $this->expectExceptionMessage('Falta la fecha de egreso');
        $this->flujo->emitir($expediente, $this->secretaria);
    }

    public function test_numero_con_la_sigla_del_tipo(): void
    {
        $anio = 2031;
        Constancia::fijarSiguiente(816, $anio);
        $this->assertSame(816, Constancia::siguienteCorrelativo($anio));

        $primera = $this->emitida()->constancia;
        $this->assertSame(['CE816', 816], [$primera->numero, $primera->correlativo]);

        // Uno solo para todas: la siguiente, de otro tipo, lleva su sigla y el número que sigue
        $this->egresado->update(['sigla' => 'CPRU']);
        $this->assertSame('CPRU817', $this->emitida()->constancia->numero);

        // Un número usado no se fija, y si se fija uno menor, salta los usados
        try {
            Constancia::fijarSiguiente(816, $anio);
            $this->fail('No debió fijar un número usado.');
        } catch (TramiteException $e) {
            $this->assertStringContainsString('ya lo tiene otra constancia', $e->getMessage());
        }
        Constancia::fijarSiguiente(815, $anio);
        $this->assertSame(815, Constancia::siguienteCorrelativo($anio));
        $this->assertSame('CPRU815', $this->emitida()->constancia->numero);
        $this->assertSame('CPRU818', $this->emitida()->constancia->numero);

        // Sin sigla, una C
        $this->egresado->update(['sigla' => null]);
        $this->assertSame('C819', $this->emitida()->constancia->numero);
        $this->assertSame('constancia-c819.pdf', ConstanciaPdf::nombreArchivo(Constancia::query()->where('numero', 'C819')->firstOrFail()));

        $this->assertSame('001-2026-ABC', ConstanciaPdf::referenciaInforme((new Informe())->forceFill(['numero' => '001/ABC', 'anio' => 2026])));
        $this->assertSame('001-2026-CONT-EPG', ConstanciaPdf::referenciaInforme((new Informe())->forceFill(['numero' => '001-2026-CONT-EPG', 'anio' => 2026])));
    }

    public function test_la_plantilla_pone_los_datos_con_sus_articulos(): void
    {
        $datos = [
            'estudiante' => 'PÉREZ <SOTO>, ANA', 'codigo' => '123', 'femenino' => false, 'semestre' => null, 'admision' => '2025-I',
            'programa' => ['nombre' => 'DOCTORADO EN EDUCACION', 'articulo' => 'el'],
        ];
        $texto = '[ESTUDIANTE], [EX ALUMNO/A] de [PROGRAMA], ingresó a [PROGRAMA] en [ADMISIÓN], es EGRESAD[O/A] y matriculad[O/A] en [SEMESTRE].';

        $html = PlantillaConstancia::html($texto, $datos);
        $this->assertStringContainsString('<strong>PÉREZ &lt;SOTO&gt;, ANA</strong>, ex alumno del <strong>DOCTORADO EN EDUCACION</strong>', $html);
        $this->assertStringContainsString('ingresó al <strong>DOCTORADO EN EDUCACION</strong> en 2025-I', $html);
        $this->assertStringContainsString('es EGRESADO y matriculado en <span class="falta">(semestre sin registrar)</span>', $html);

        $datos['programa'] = ['nombre' => 'MAESTRÍA EN GESTIÓN PÚBLICA', 'articulo' => 'la'];
        $datos['femenino'] = true;
        $html = PlantillaConstancia::html($texto, $datos);
        $this->assertStringContainsString('ex alumna de la <strong>MAESTRÍA EN GESTIÓN PÚBLICA</strong>, ingresó a la <strong>', $html);
        $this->assertStringContainsString('es EGRESADA y matriculada', $html);

        $this->assertSame(['[DNI]', '[Programa]'], PlantillaConstancia::desconocidos('[ESTUDIANTE] con [DNI] de [Programa] y [PROGRAMA]'));
        $this->assertSame('2026-II', ConstanciaPdf::periodo('ADMISION 2026 - 2'));
        $this->assertSame('2025-I', ConstanciaPdf::periodo('ADMISION 2025 - I'));
        $this->assertSame('2024-I', ConstanciaPdf::periodo('2024 - 1'));
        $this->assertNull(ConstanciaPdf::periodo(null));
    }

    public function test_con_el_formato_del_word_de_la_oficina(): void
    {
        $constancia = $this->emitida()->constancia;
        $html = $this->texto($constancia);

        // La hoja del Word sin texto de fondo y el título como imagen, con su texto para quien no ve la imagen
        $this->assertStringContainsString(public_path('assets-tramite/media/constancia/fondo.png'), $html);
        $this->assertMatchesRegularExpression('#<img class="titulo" src="data:image/png;base64,[A-Za-z0-9+/=]+" alt="CONSTANCIA DE EGRESADO N°'.$constancia->numero.'">#', $html);
        $this->assertStringContainsString('font-family: Carlito, sans-serif;', $html);

        // En Carlito, que mide igual que la Calibri Light del Word, aunque la PC tenga Calibri; y lo resaltado engrosado
        // como en Word
        $pdf = app(ConstanciaPdf::class)->pdf($constancia)->output();
        $this->assertMatchesRegularExpression('#/BaseFont /[A-Z]+\+Carlito\b#', $pdf);
        $this->assertMatchesRegularExpression('#/BaseFont /[A-Z]+\+Carlito-BoldItalic\b#', $pdf);
        $this->assertDoesNotMatchRegularExpression('#/BaseFont /[A-Z+]*Calibri#', $pdf);
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flujos);
        $dibujo = implode("\n", array_map(fn (string $flujo) => (string) @gzuncompress($flujo), $flujos[1]));
        $this->assertTrue(str_contains($dibujo, "\n2 Tr"), 'Lo resaltado va con trazo');
        $this->assertTrue(str_contains($dibujo, '0.36 w'), 'El trazo de Word para 12 pt');
    }

    public function test_el_titulo_como_el_wordart_del_word(): void
    {
        $imagen = imagecreatefromstring(TituloConstancia::png(['CONSTANCIA DE NO ADEUDO', 'N°CNA816'], app(FuentesConstancia::class)->impact()));

        // 13 × 3,8 cm a 300 ppp
        $this->assertSame([1535, 449], [imagesx($imagen), imagesy($imagen)]);

        // La primera línea llena los 12 cm del cuadro, centrada en la hoja: el azul empieza a 0,52 cm y termina a
        // 12,47 cm del borde de la imagen; la segunda es más corta y va al centro
        $this->assertEqualsWithDelta([62, 1473], self::azul($imagen, 90), 5);
        [$desde, $hasta] = self::azul($imagen, 364);
        $this->assertGreaterThan(400, $desde);
        $this->assertEqualsWithDelta(767, ($desde + $hasta) / 2, 5);

        // Azul con borde celeste y sombra granate
        $colores = array_map(fn (array $punto) => imagecolorat($imagen, ...$punto), [[$desde + 15, 364], [$desde - 2, 364]]);
        $this->assertSame([0x00, 0x66, 0xCC], self::rgb($colores[0]));
        $this->assertEqualsWithDelta([0x99, 0xCC, 0xFF], self::rgb($colores[1]), 40);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** @return array{int, int} el primer y el último píxel azul de la fila */
    private static function azul(\GdImage $imagen, int $fila): array
    {
        $azules = array_filter(range(0, imagesx($imagen) - 1), function (int $x) use ($imagen, $fila) {
            [$r, $g, $b] = self::rgb(imagecolorat($imagen, $x, $fila));

            return $r < 40 && abs($g - 0x66) < 40 && abs($b - 0xCC) < 40;
        });

        return [min($azules), max($azules)];
    }

    /** @return array{int, int, int} */
    private static function rgb(int $color): array
    {
        return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
    }

    /** Expediente con su constancia en firma del director. */
    private function emitida(): Expediente
    {
        return $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record())->load('constancia');
    }

    private function texto(Constancia $constancia): string
    {
        return app(ConstanciaPdf::class)->vista($constancia)->render();
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }
}
