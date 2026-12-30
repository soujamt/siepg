<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\DiasHabiles;
use App\Services\Tramite\Ventanilla;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** El buscador de la barra: qué responde en cada estado, a quién y con qué grupos. */
class VentanillaTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    private Ventanilla $ventanilla;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2031-03-12 10:00');   // miércoles
        $this->prepararTramite();
        $this->ventanilla = app(Ventanilla::class);
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    public function test_dice_en_una_frase_quien_la_tiene_en_cada_paso(): void
    {
        $expediente = $this->registrar();
        $corto = $expediente->nombreCorto();

        $this->assertDice('La tienes tú, en «Por recibir», desde hoy a las 10:00.', $expediente, $this->secretaria);

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertDice('La tiene Coordinación Académica desde hoy a las 10:00.', $expediente, $this->secretaria);
        $this->assertDice('La tienes tú, en «Por revisar», desde hoy a las 10:00.', $expediente, $this->coordinador);

        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'Falta la firma', [], ['record']);
        $fila = $this->assertDice("Espera que {$corto} corrija su récord académico.", $expediente, $this->secretaria);
        $this->assertStringContainsString('Coordinación Académica te la pidió hoy a las 10:00: «Falta la firma».', $fila['mensaje']);

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf()]);
        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $expediente = $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(1050));
        $fila = $this->assertDice("Espera que {$corto} pague S/ 1,050.00.", $expediente, $this->secretaria);
        $this->assertSame("El monto, solo a {$corto}.", $fila['nota']);

        $expediente = $this->flujo->avisarPago($expediente, $this->estudiante);
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $expediente = $this->flujo->informar($expediente, $this->coordinador);
        $expediente = $this->flujo->emitir($expediente, $this->secretaria, $this->record());
        $this->assertDice('Está en firma del director desde hoy a las 10:00.', $expediente, $this->secretaria);

        $expediente = $this->flujo->firmar($expediente, $this->secretaria);
        $fila = $this->assertDice('Ya está firmada: puede venir a recogerla.', $expediente, $this->secretaria);
        $this->assertStringContainsString("(N° {$expediente->constancia->numero}) ya está firmada.", $fila['mensaje']);

        $expediente = $this->flujo->entregar($expediente, $this->secretaria, $expediente->nombreEstudiante());
        $fila = $this->assertDice('Ya se entregó, hoy a las 10:00.', $expediente, $this->secretaria);
        $this->assertStringStartsWith('Terminado', $fila['paso']);
    }

    public function test_lo_anulado_dice_el_motivo_y_que_el_pago_sirve(): void
    {
        $expediente = $this->flujo->anular($this->registrar(), $this->secretaria, 'Ya no la necesitas');

        $fila = $this->assertDice('Se anuló hoy a las 10:00: ya no sigue.', $expediente, $this->secretaria);
        $this->assertStringContainsString('El motivo: «Ya no la necesitas». Tu pago quedó libre', $fila['mensaje']);
        $this->assertStringNotContainsString('solo', $fila['mensaje']);
    }

    public function test_encuentra_por_dni_codigo_y_numero_de_constancia(): void
    {
        $expediente = $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record());
        $numero = $expediente->constancia->numero;

        foreach ([$expediente->persona->numero_documento, $expediente->codigo, $numero, "N° {$numero}", $expediente->admitido->admitido_codigo] as $texto) {
            $this->assertContains($expediente->id_tramite_expediente, array_column($this->ventanilla->buscar($texto, $this->secretaria), 'id'), 'No lo encuentra por uno de sus datos.');
        }

        $this->assertSame([], $this->ventanilla->buscar('   ', $this->secretaria));
        $this->assertSame([], $this->ventanilla->buscar('nadie-se-llama-asi', $this->secretaria));
    }

    public function test_cada_oficina_encuentra_solo_lo_que_ya_le_llego(): void
    {
        $expediente = $this->registrar();

        $this->assertNotNull($this->fila($expediente, $this->secretaria));
        $this->assertNull($this->fila($expediente, $this->coordinador));
        $this->assertStringContainsString('Secretaría las ve todas', $this->ventanilla->siNoHayNadie($this->coordinador));
        $this->assertStringNotContainsString('Secretaría', $this->ventanilla->siNoHayNadie($this->secretaria));

        $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertNotNull($this->fila($expediente, $this->coordinador));
    }

    public function test_los_grupos_cuentan_y_listan_lo_mismo(): void
    {
        $antes = $this->cuantos('observados');
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $this->flujo->observar($expediente, $this->coordinador, 'Falta la firma.', [], ['record']);

        $this->assertSame($antes + 1, $this->cuantos('observados'));
        $grupo = $this->ventanilla->grupo('observados', $this->secretaria);
        $this->assertSame('Esperan que el estudiante corrija', $grupo['titulo']);
        $this->assertContains($expediente->id_tramite_expediente, array_column($grupo['filas'], 'id'));
        $this->assertNull($this->ventanilla->grupo('inventado', $this->secretaria));

        // Demorado: tres días hábiles en una oficina. Lo que espera al estudiante no lo es
        $demora = $this->registrar();
        $antes = $this->cuantos('demorados');
        $this->travelTo('2031-03-14 18:00');   // viernes: dos días hábiles
        $this->assertSame($antes, $this->cuantos('demorados'));
        $this->travelTo('2031-03-17 08:00');   // lunes: tres
        $this->assertContains($demora->id_tramite_expediente, array_column($this->ventanilla->grupo('demorados', $this->secretaria)['filas'], 'id'));
        $this->assertNotContains($expediente->id_tramite_expediente, array_column($this->ventanilla->grupo('demorados', $this->secretaria)['filas'], 'id'));
    }

    public function test_hace_tantos_dias_habiles_es_la_vuelta_de_contar(): void
    {
        foreach (['2031-03-12', '2031-03-17', '2031-04-14', '2031-07-30', '2031-01-02'] as $hoy) {
            $this->travelTo("{$hoy} 09:00");
            foreach ([1, 3, 8] as $dias) {
                $desde = DiasHabiles::hace($dias);
                $this->assertSame($dias, DiasHabiles::entre($desde, Carbon::now()), "Desde el {$desde->toDateString()} hasta el {$hoy}.");
            }
        }
    }

    public function test_la_direccion_responde_solo_al_personal(): void
    {
        $url = route('tramite.personal.ventanilla');
        $expediente = $this->registrar();

        $this->getJson($url)->assertUnauthorized();

        $sesion = $this->conSesion($this->secretaria, AccesoPersonal::GUARD);
        $sesion->getJson($url)->assertOk()->assertJsonStructure(['grupos' => ['*' => ['clave', 'texto', 'cantidad']]]);
        $sesion->getJson("{$url}?grupo=inventado")->assertNotFound();
        $sesion->getJson("{$url}?q=".urlencode($expediente->codigo))->assertOk()
            ->assertJsonPath('filas.0.id', $expediente->id_tramite_expediente)
            ->assertJsonPath('filas.0.url', route('tramite.personal.expediente', $expediente));
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** @return array<string, mixed> */
    private function assertDice(string $frase, Expediente $expediente, Usuario $quien): array
    {
        $fila = $this->fila($expediente, $quien);
        $this->assertNotNull($fila, 'La ventanilla no lo encuentra.');
        $this->assertSame($frase, $fila['frase']);
        $this->assertCount(7, $fila['segmentos']);

        return $fila;
    }

    private function fila(Expediente $expediente, Usuario $quien): ?array
    {
        return collect($this->ventanilla->buscar($expediente->codigo, $quien))->firstWhere('id', $expediente->id_tramite_expediente);
    }

    private function cuantos(string $grupo): int
    {
        return collect($this->ventanilla->grupos($this->secretaria))->firstWhere('clave', $grupo)['cantidad'] ?? 0;
    }

    private function conSesion(Usuario $usuario, string $guard): static
    {
        Auth::guard($guard)->setUser($usuario);

        return $this;
    }
}
