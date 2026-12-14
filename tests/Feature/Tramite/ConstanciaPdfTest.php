<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\PlantillaConstancia;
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
        $html = $this->texto($constancia);

        $this->assertMatchesRegularExpression('/^C2031-\d{4}$/', $constancia->numero);
        $this->assertStringContainsString('CONSTANCIA DE EGRESADO', $html);
        $this->assertStringContainsString('HACE CONSTAR QUE:', $html);
        $this->assertStringContainsString("<div class=\"codigo\">{$constancia->numero}</div>", $html);
        $this->assertStringContainsString('<strong>'.e(mb_strtoupper("{$persona->apellido_paterno} {$persona->apellido_materno}, {$persona->nombre}")).'</strong>', $html);
        $this->assertStringContainsString("con código de matrícula N°&nbsp;{$this->admitido->admitido_codigo}", $html);
        $this->assertStringContainsString('ha culminado satisfactoriamente su plan de estudios', $html);
        $this->assertStringContainsString('Pucallpa, 14 de mayo del 2031', $html);

        $femenina = (int) $persona->id_genero === 2;
        $this->assertStringContainsString($femenina ? '<strong class="subrayado">EGRESADA</strong>' : '<strong class="subrayado">EGRESADO</strong>', $html);
        $this->assertStringContainsString($femenina ? 'solicitud de la interesada' : 'solicitud del interesado', $html);

        $constancia->expediente->persona->id_genero = $femenina ? 1 : 2;
        $this->assertStringContainsString($femenina ? 'EGRESADO' : 'EGRESADA', $this->texto($constancia));

        // Firma el director que registró Administración
        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, 'Director de Prueba', $this->administrador());
        $this->assertStringContainsString('<div class="firma-linea">Director de Prueba</div>', $this->texto($constancia));

        // Un tipo creado en el mantenedor, sin texto propio, usa el general
        $constancia->expediente->tipo->forceFill(['codigo' => 'ordendemerito', 'nombre' => 'Constancia de orden de mérito']);
        $html = $this->texto($constancia);
        $this->assertStringContainsString('CONSTANCIA DE ORDEN DE MÉRITO', $html);
        $this->assertStringContainsString('es estudiante', $html);
        $this->assertStringNotContainsString('ha culminado', $html);

        // Con el texto que escribió Administración
        $constancia->expediente->tipo->forceFill(['plantilla' => '[ESTUDIANTE] tiene _primer puesto_ en [PROGRAMA].']);
        $this->assertStringContainsString('tiene <strong class="subrayado">primer puesto</strong> en', $this->texto($constancia));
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

    /* ------------------------------------------------------------------ Apoyo */

    /** Expediente con su constancia en firma del director. */
    private function emitida(): Expediente
    {
        return $this->flujo->emitir($this->revisado(), $this->secretaria)->load('constancia');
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
