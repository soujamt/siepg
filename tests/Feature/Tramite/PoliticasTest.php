<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Políticas de acceso del módulo: quién ve cada expediente y sus PDF, qué paso puede dar cada área
 * según el estado, qué secciones ve el personal, y las rutas protegidas por guard.
 */
class PoliticasTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    /** @var array<string, Usuario|UsuarioEstudiante> */
    private array $usuarios;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);

        $this->usuarios = [
            'estudiante' => $this->estudiante,
            'otro estudiante' => $this->otroEstudiante,
            'secretaria' => $this->secretaria,
            'contable' => $this->contable,
            'coordinador' => $this->coordinador,
            'administrador' => $this->administrador(),
            'docente' => $this->docenteSinArea(),
        ];
    }

    public function test_quien_ve_un_expediente_segun_su_avance(): void
    {
        $expediente = $this->registrar();

        $this->assertVen($expediente, ['estudiante', 'secretaria', 'administrador'], 'Por recibir: nadie más');

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertVen($expediente, ['estudiante', 'secretaria', 'administrador', 'coordinador', 'contable'], 'Recibido: lo ven las áreas de la ruta');

        $expediente = $this->flujo->informar($this->flujo->sinDeuda($this->flujo->aprobar($expediente, $this->coordinador), $this->contable), $this->coordinador);
        $this->assertVen($expediente, ['estudiante', 'secretaria', 'administrador', 'coordinador', 'contable'], 'Lo siguen viendo después de revisarlo');

        $documento = $expediente->documentos->first();
        $this->assertTrue(Gate::forUser($this->coordinador)->allows('view', $documento));
        $this->assertTrue(Gate::forUser($this->contable)->allows('view', $documento));
        $this->assertSame(404, Gate::forUser($this->otroEstudiante)->inspect('view', $documento)->status());
    }

    public function test_cada_paso_solo_para_quien_le_toca_y_en_su_momento(): void
    {
        $this->assertPueden('create', Expediente::class, ['estudiante', 'otro estudiante']);
        $pasos = ['recibir', 'revisar', 'revisarPagos', 'informar', 'emitir', 'firmar', 'entregar', 'subsanar', 'avisarPago'];
        $soloPuede = function (Expediente $expediente, array $quienes, string $caso) use ($pasos) {
            foreach ($pasos as $paso) {
                $this->assertPueden($paso, $expediente, $quienes[$paso] ?? [], $caso);
            }
        };

        $expediente = $this->registrar();
        $soloPuede($expediente, ['recibir' => ['secretaria']], 'Por recibir');
        $this->assertPueden('anular', $expediente, ['secretaria', 'administrador']);

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $soloPuede($expediente, ['revisar' => ['coordinador']], 'Revisión académica');

        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'Falta el récord actualizado.');
        $soloPuede($expediente, ['subsanar' => ['estudiante']], 'Espera la corrección del estudiante');

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf()]);
        $soloPuede($expediente, ['revisar' => ['coordinador']], 'Vuelve a Coordinación');

        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $soloPuede($expediente, ['revisarPagos' => ['contable']], 'Revisión de pagos');

        $expediente = $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(80, 'Matrícula del ciclo 2026-I.'));
        $soloPuede($expediente, ['revisarPagos' => ['contable'], 'avisarPago' => ['estudiante']], 'Con deuda: Contabilidad puede darla por pagada');

        $expediente = $this->flujo->avisarPago($expediente, $this->estudiante);
        $soloPuede($expediente, ['revisarPagos' => ['contable']], 'Contabilidad vuelve a revisar');

        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $soloPuede($expediente, ['informar' => ['coordinador']], 'Informe');

        $expediente = $this->flujo->informar($expediente, $this->coordinador);
        $soloPuede($expediente, ['emitir' => ['secretaria']], 'Por emitir');

        $expediente = $this->flujo->emitir($expediente, $this->secretaria, $this->record());
        $this->assertPueden('firmar', $expediente, ['secretaria']);

        $expediente = $this->flujo->firmar($expediente, $this->secretaria);
        $this->assertPueden('entregar', $expediente, ['secretaria']);
        $this->assertPueden('anular', $expediente, ['secretaria', 'administrador']);

        $expediente = $this->flujo->entregar($expediente, $this->secretaria, 'El mismo estudiante');
        $this->assertPueden('entregar', $expediente, []);
        $this->assertPueden('anular', $expediente, [], 'Un expediente entregado ya no se anula');
    }

    public function test_secciones_del_personal(): void
    {
        $esperado = [
            'tramite.personal' => ['secretaria', 'contable', 'coordinador', 'administrador'],
            'tramite.recepcion' => ['secretaria'],
            'tramite.evaluacion' => ['contable', 'coordinador'],
            'tramite.reportes' => ['secretaria', 'administrador'],
            'tramite.administrar' => ['administrador'],
        ];

        foreach ($esperado as $seccion => $quienes) {
            $this->assertPueden($seccion, null, $quienes);
        }

        $this->assertPueden('viewAny', Expediente::class, ['estudiante', 'otro estudiante', 'secretaria', 'contable', 'coordinador', 'administrador']);
        $this->assertPueden('create', Tipo::class, ['administrador']);
        $this->assertPueden('update', $this->egresado, ['administrador']);
    }

    public function test_el_personal_ve_los_pdf_de_lo_que_le_toca(): void
    {
        $documento = $this->registrar()->documentos->first();
        $url = route('tramite.personal.documento', $documento);

        $this->get($url)->assertRedirect(route('login'));
        $this->getJson($url)->assertUnauthorized();

        $this->conSesion($this->usuarios['docente'], AccesoPersonal::GUARD)->get($url)
            ->assertForbidden()->assertSee('No perteneces a ninguna área del trámite documentario.');
        $this->conSesion($this->contable, AccesoPersonal::GUARD)->get($url)->assertNotFound();

        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)->get($url)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->flujo->recibir($documento->expediente, $this->secretaria);
        $this->conSesion($this->contable, AccesoPersonal::GUARD)->get($url)->assertOk();
    }

    public function test_el_estudiante_ve_solo_sus_pdf(): void
    {
        $documento = $this->registrar()->documentos->first();
        $url = route('tramite.estudiante.documento', $documento);

        $this->get($url)->assertRedirect(route('plataforma.login'));

        $this->conSesion($this->otroEstudiante, AccesoEstudiante::GUARD)->get($url)->assertNotFound();
        $this->conSesion($this->estudiante, AccesoEstudiante::GUARD)->get($url)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // La sesión de estudiante no abre las rutas del personal
        $this->get(route('tramite.personal.documento', $documento))->assertRedirect(route('login'));
    }

    public function test_livewire_repite_el_middleware_del_modulo(): void
    {
        $persistentes = Livewire::getPersistentMiddleware();

        $this->assertContains(AccesoPersonal::class, $persistentes);
        $this->assertContains(AccesoEstudiante::class, $persistentes);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /**
     * Compara la política con el scope de los listados: los dos deben dejar ver lo mismo.
     *
     * @param  list<string>  $quienes
     */
    private function assertVen(Expediente $expediente, array $quienes, string $caso): void
    {
        $expediente = $expediente->fresh();

        foreach ($this->usuarios as $nombre => $usuario) {
            $debe = in_array($nombre, $quienes, true);

            $this->assertSame($debe, Gate::forUser($usuario)->allows('view', $expediente), "{$caso}: política para {$nombre}");
            $this->assertSame($debe, Expediente::visiblesPara($usuario)->whereKey($expediente->getKey())->exists(), "{$caso}: listado para {$nombre}");
        }
    }

    /**
     * @param  Expediente|class-string|Tipo|null  $modelo
     * @param  list<string>  $quienes
     */
    private function assertPueden(string $accion, mixed $modelo, array $quienes, string $caso = ''): void
    {
        $argumentos = match (true) {
            $modelo === null => [],
            $modelo instanceof Expediente => [$modelo->fresh()],
            default => [$modelo],
        };

        foreach ($this->usuarios as $nombre => $usuario) {
            $this->assertSame(in_array($nombre, $quienes, true), Gate::forUser($usuario)->allows($accion, $argumentos),
                trim("{$accion} para {$nombre}. {$caso}"));
        }
    }

    /**
     * Sesión iniciada en ese guard, como la deja el login de SIEPG o de la plataforma. A diferencia de
     * actingAs(), no cambia el guard por defecto: eso le toca al middleware del módulo.
     */
    private function conSesion(Usuario|UsuarioEstudiante $usuario, string $guard): static
    {
        Auth::guard($guard)->setUser($usuario);

        return $this;
    }

    /** Docente activo de SIEPG que no pertenece a ninguna área del trámite. */
    private function docenteSinArea(): Usuario
    {
        $docente = Usuario::query()
            ->whereHas('trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 1)->where('trabajador_tipo_trabajador_estado', 1))
            ->whereNotIn('id_usuario', DB::table('tramite_area_usuario')->select('id_usuario'))
            ->firstOrFail();

        $this->assertFalse(Area::query()->delUsuario($docente)->exists());

        return $docente;
    }
}
