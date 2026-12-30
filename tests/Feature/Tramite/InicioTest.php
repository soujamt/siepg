<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\Inicio;
use App\Services\Tramite\Preparacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** El inicio de cada oficina, el de Administración y lo que Administración ve antes de la primera solicitud. */
class InicioTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2031-03-12 10:00');   // miércoles
        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();   // los alcances que agrega sinSolicitudes()
        parent::tearDown();
    }

    public function test_cada_oficina_ve_cuantos_hay_en_cada_paso_y_por_donde_empezar(): void
    {
        $antes = $this->pasos($this->secretaria);
        $porRecibir = $this->registrar();
        $enRevision = $this->flujo->recibir($this->registrar(), $this->secretaria);

        // Secretaría: lo suyo en azul, con su cola; lo de otra oficina, solo el número
        $ahora = $this->pasos($this->secretaria);
        $this->assertSame($antes['Recepción']['cuantos'] + 1, $ahora['Recepción']['cuantos']);
        $this->assertSame($antes['Revisión académica']['cuantos'] + 1, $ahora['Revisión académica']['cuantos']);
        $this->assertSame('tuyo', $ahora['Recepción']['clase']);
        $this->assertSame('otro', $ahora['Revisión académica']['clase']);
        $this->assertSame([], $ahora['Revisión académica']['colas']);

        $this->conSesion($this->secretaria)->get(route('tramite.personal.inicio'))->assertOk()
            ->assertSee('Hola, ')
            ->assertSee(route('tramite.personal.recepcion', ['pestana' => 'recibir']), false)
            ->assertSee('Te esperan')
            ->assertSee('Actividad reciente');

        // Coordinación: lo que Secretaría aún no recibe no lo ve, y no se le pone un número que sería falso
        $ahora = $this->pasos($this->coordinador);
        $this->assertNull($ahora['Recepción']['cuantos']);
        $this->assertSame('tuyo', $ahora['Revisión académica']['clase']);
        $this->conSesion($this->coordinador)->get(route('tramite.personal.inicio'))->assertOk()
            ->assertSee(route('tramite.personal.evaluacion', ['pestana' => 'revisar']), false)
            ->assertDontSee($porRecibir->codigo)
            ->assertSee($enRevision->codigo);
    }

    public function test_lo_que_devolvio_al_estudiante_se_sigue_aparte(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $antes = $this->pasos($this->coordinador)['Revisión académica'];
        $this->flujo->observar($expediente, $this->coordinador, 'La solicitud no indica el semestre de egreso.');

        $ahora = $this->pasos($this->coordinador)['Revisión académica'];
        $this->assertSame($antes['cuantos'] - 1, $ahora['cuantos'], 'Lo observado ya no le toca.');
        $cola = collect($ahora['colas'])->firstWhere('nombre', 'Esperan corrección');
        $this->assertTrue($cola['ajena']);
        $this->assertStringContainsString('por corregir', $cola['texto']);
        $this->assertSame(route('tramite.personal.evaluacion', ['pestana' => 'observados']), $cola['url']);
    }

    public function test_administracion_ve_todo_y_a_quien_espera(): void
    {
        $observado = $this->flujo->observar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador, 'Falta la firma.');
        $this->registrar();
        $administrador = $this->administrador();
        $datos = app(Inicio::class)->deAdministracion($administrador);

        $this->assertStringContainsString('por corregir', collect($datos['pasos'])->firstWhere('titulo', 'Revisión académica')['nota']);
        $this->assertSame(Expediente::query()->abiertos()->count(), $datos['enTramite']);

        $this->conSesion($administrador)->get(route('tramite.personal.inicio'))->assertOk()
            ->assertSee('Dónde están los')
            ->assertSee($observado->codigo);
    }

    public function test_antes_de_la_primera_solicitud_dice_que_falta_para_abrir(): void
    {
        $administrador = $this->administrador();
        $this->assertNull(app(Preparacion::class)->pendiente(), 'Con solicitudes, el trámite ya está abierto.');

        $this->sinSolicitudes();
        Tipo::query()->update(['activo' => false]);
        $pendiente = app(Preparacion::class)->pendiente();
        $this->assertCount(4, $pendiente['cosas']);
        $this->assertGreaterThanOrEqual(1, $pendiente['faltan']);
        $this->assertFalse($pendiente['cosas'][3]['lista'], 'No hay ninguna constancia publicada.');
        $this->assertCount(6, $pendiente['pasos']);

        $this->conSesion($administrador)->get(route('tramite.personal.inicio'))->assertOk()
            ->assertSee('Para abrir el trámite')
            ->assertSee('Quién atenderá cada paso');

        // Las oficinas ven su inicio de siempre, en cero
        $this->conSesion($this->secretaria)->get(route('tramite.personal.inicio'))->assertOk()
            ->assertSee('Estás al día')
            ->assertDontSee('Para abrir el trámite');
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** @return array<string, array<string, mixed>> título del paso => lo que muestra */
    private function pasos(Usuario $usuario): array
    {
        return array_column(app(Inicio::class)->deUnaOficina($usuario)['pasos'], null, 'titulo');
    }

    /** Como si nadie hubiera pedido nada todavía, sin tocar los expedientes de la base local. */
    private function sinSolicitudes(): void
    {
        Expediente::addGlobalScope('prueba', fn ($consulta) => $consulta->whereRaw('1 = 0'));
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }
}
