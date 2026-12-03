<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\ConstanciaPdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** PDF provisional de la constancia, que Secretaría imprime para la firma del director. */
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
            ->assertOk()->assertSee('Imprimir constancia')->assertSee($ruta, false);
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

        $this->assertStringContainsString('CONSTANCIA DE EGRESADO', $html);
        $this->assertStringContainsString("N° {$constancia->numero}", $html);
        $this->assertStringContainsString(e(mb_strtoupper("{$persona->apellido_paterno} {$persona->apellido_materno}, {$persona->nombre}")), $html);
        $this->assertStringContainsString("N° {$persona->numero_documento} y código de matrícula N° {$this->admitido->admitido_codigo}", $html);
        $this->assertStringContainsString('ha culminado satisfactoriamente su plan de estudios', $html);
        $this->assertStringContainsString('Pucallpa, 14 de mayo de 2031', $html);
        $this->assertStringContainsString("Expediente {$constancia->expediente->codigo}", $html);

        $femenina = (int) $persona->id_genero === 2;
        $this->assertStringContainsString($femenina ? 'identificada con' : 'identificado con', $html);
        $this->assertStringContainsString($femenina ? 'EGRESADA' : 'EGRESADO</strong>', $html);
        $this->assertStringContainsString($femenina ? 'solicitud de la interesada' : 'solicitud del interesado', $html);

        $constancia->expediente->persona->id_genero = $femenina ? 1 : 2;
        $this->assertStringContainsString($femenina ? 'identificado con' : 'identificada con', $this->texto($constancia));

        // Un tipo creado en el mantenedor, sin texto propio, usa el general
        $constancia->expediente->tipo->forceFill(['codigo' => 'ordendemerito', 'nombre' => 'Constancia de orden de mérito']);
        $html = $this->texto($constancia);
        $this->assertStringContainsString('CONSTANCIA DE ORDEN DE MÉRITO', $html);
        $this->assertStringContainsString('es estudiante', $html);
        $this->assertStringNotContainsString('ha culminado', $html);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** Expediente con su constancia en firma del director. */
    private function emitida(): Expediente
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $expediente = $this->flujo->darConformidad($expediente, $this->coordinacion, $this->coordinador);
        $expediente = $this->flujo->darConformidad($expediente, $this->contabilidad, $this->contable);

        return $this->flujo->emitir($expediente, $this->secretaria)->load('constancia');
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
