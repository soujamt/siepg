<?php

namespace Tests\Feature\Plataforma;

use App\Http\Livewire\ModuloPlataforma\Auth\Login;
use App\Http\Livewire\ModuloPlataforma\Inicio\Index as Inicio;
use App\Http\Livewire\ModuloPlataforma\Pagos\Index as Pagos;
use App\Http\Livewire\ModuloPlataforma\Perfil\Index as Perfil;
use App\Models\EncuestaDetalle;
use App\Models\Pago;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\EnLaPlataforma;
use App\Services\Tramite\Estudios;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\Feature\Tramite\PreparaCuentas;
use Tests\Feature\Tramite\PreparaTramite;
use Tests\TestCase;

/**
 * Las páginas de siempre de la Plataforma, para quien creó su cuenta con el registro corto: no tiene inscripción ni admisión. Entra a
 * pagar sus constancias y a cambiar su perfil; lo de admisión y matrícula no es para él.
 */
class CuentaNuevaTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaCuentas;
    use PreparaTramite;

    private UsuarioEstudiante $cuenta;

    private string $desde;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        $this->cuenta = $this->cuentaNueva();
        $this->en($this->cuenta);
        // SIEPG crea sus carpetas con rutas relativas a public/: aquí, a un disco de prueba
        $this->desde = getcwd();
        Storage::fake('files_publico');
        chdir(Storage::disk('files_publico')->path(''));
    }

    protected function tearDown(): void
    {
        chdir($this->desde);

        parent::tearDown();
    }

    public function test_sus_paginas_abren_y_las_de_admision_no_son_para_ella(): void
    {
        foreach (['plataforma.inicio', 'plataforma.perfil', 'plataforma.pago'] as $ruta) {
            $this->get(route($ruta))->assertOk()
                ->assertSee('PLATAFORMA DEL ESTUDIANTE')
                ->assertSee('Trámites y constancias')
                ->assertDontSee('Proceso de Admisión');
        }

        $this->get(route('plataforma.perfil'))->assertSee($this->cuenta->persona->nombre)->assertSee(Estudios::dePersona($this->cuenta->id_persona)->first()->nombre());

        foreach (['plataforma.expediente', 'plataforma.admision', 'plataforma.record-academico', 'plataforma.estado-cuenta'] as $ruta) {
            $this->get(route($ruta))->assertForbidden();
        }
    }

    public function test_al_ingresar_va_directo_a_sus_tramites(): void
    {
        Auth::guard('plataforma')->logout();

        Livewire::test(Login::class)
            ->set('usuario', $this->cuenta->usuario_estudiante)->set('password', 'una-clave-de-prueba')
            ->call('ingresar_plataforma')
            ->assertRedirect(route('tramite.estudiante.inicio'));
    }

    public function test_la_encuesta_de_admision_es_solo_para_quien_postulo(): void
    {
        Livewire::test(Inicio::class)->call('open_modal_encuesta')->assertNotDispatchedBrowserEvent('modal_encuesta');

        $postulante = $this->postulante();
        EncuestaDetalle::query()->where('id_persona', $postulante->id_persona)->delete();
        $this->en($postulante);
        Livewire::test(Inicio::class)->call('open_modal_encuesta')->assertDispatchedBrowserEvent('modal_encuesta');
    }

    public function test_registra_el_pago_de_su_constancia(): void
    {
        $this->get(route('plataforma.pago'))->assertSee('Nuevo Pago');

        $this->llenar(['monto_operacion' => 10])->call('alerta_guardar_pago')
            ->assertDispatchedBrowserEvent('alerta_pago_plataforma', fn ($evento, $datos) => str_contains($datos['text'], 'es menor al monto'));
        $this->llenar()->call('alerta_guardar_pago')->assertHasNoErrors()
            ->assertDispatchedBrowserEvent('alerta_pago_plataforma_2')
            ->call('guardar_pago')->assertHasNoErrors()
            ->assertSee('990001');

        $pago = Pago::query()->where('id_persona', $this->cuenta->id_persona)->sole();
        $this->assertSame(['41990001', 1, (int) $this->egresado->id_concepto_pago], [$pago->pago_documento, (int) $pago->pago_verificacion, (int) $pago->id_concepto_pago]);
        $this->assertStringStartsWith('Posgrado/'.EnLaPlataforma::CARPETA.'/41990001/Voucher/', $pago->pago_voucher_url);
        Storage::disk('files_publico')->assertExists($pago->pago_voucher_url);

        // Cuando Contabilidad lo valida, ya puede pedir su constancia con él
        $pago->update(['pago_verificacion' => 2]);
        $this->assertTrue($this->flujo->pagosDisponibles($this->cuenta, $this->egresado)->contains('id_pago', $pago->id_pago));
    }

    public function test_solo_paga_constancias(): void
    {
        $this->assertSame([(int) $this->egresado->id_concepto_pago], array_values(array_intersect($this->conceptos(), [2, 3, 4, 5, 6, 7, (int) $this->egresado->id_concepto_pago])));

        foreach ([2, 3, 7] as $academico) {
            $pagina = $this->llenar(['concepto_pago' => $academico, 'monto_operacion' => 5000])->call('alerta_guardar_pago')
                ->assertDispatchedBrowserEvent('alerta_pago_plataforma')
                ->assertNotDispatchedBrowserEvent('alerta_pago_plataforma_2');
            $pagina->call('guardar_pago');   // ni saltándose la confirmación
        }

        $this->assertSame(0, Pago::query()->where('id_persona', $this->cuenta->id_persona)->count());
    }

    public function test_corrige_un_pago_suyo_y_no_abre_el_de_otra_persona(): void
    {
        $suyo = $this->pago(1, $this->cuenta->id_persona);
        $suyo->update(['pago_documento' => '41990001', 'pago_operacion' => '990002']);
        $ajeno = $this->pago(1, $this->estudiante->id_persona);

        Livewire::test(Pagos::class)
            ->call('cargar_pago', $suyo->id_pago)->assertSet('numero_operacion', '990002')
            ->set('numero_operacion', '990003')->call('alerta_guardar_pago')->call('guardar_pago')->assertHasNoErrors();
        $this->assertSame('990003', $suyo->fresh()->pago_operacion);

        foreach ([
            fn (TestableLivewire $pagina) => $pagina->call('cargar_pago', $ajeno->id_pago),
            fn (TestableLivewire $pagina) => $pagina->call('cargar_pago', $suyo->id_pago)->set('id_pago', $ajeno->id_pago)->set('numero_operacion', '990004')->call('guardar_pago'),
        ] as $intento) {
            try {
                $intento(Livewire::test(Pagos::class));
                $this->fail('Abrió el pago de otra persona.');
            } catch (ModelNotFoundException) {
                $this->assertSame($ajeno->pago_operacion, $ajeno->fresh()->pago_operacion);
            }
        }
    }

    public function test_lo_que_llega_al_guardar_se_vuelve_a_revisar(): void
    {
        $this->llenar(['voucher' => UploadedFile::fake()->create('voucher.php', 5, 'text/x-php')])->call('guardar_pago')->assertHasErrors('voucher');
        $this->llenar(['documento_identidad' => '41990009'])->call('guardar_pago')->assertHasErrors('documento_identidad');

        $this->assertSame(0, Pago::query()->whereIn('pago_documento', ['41990001', '41990009'])->count());
        $this->assertSame([], Storage::disk('files_publico')->allFiles());
    }

    public function test_quien_se_retiro_paga_sus_constancias_y_los_demas_como_siempre(): void
    {
        $this->en($this->estudiante);
        $this->admitido->forceFill(['admitido_estado' => 1])->save();
        $this->assertContains(7, $this->conceptos());

        $this->admitido->forceFill(['admitido_estado' => 2])->save();
        $this->assertNotContains(7, $this->conceptos());
        $this->assertContains((int) $this->egresado->id_concepto_pago, $this->conceptos());
        $this->get(route('plataforma.pago'))->assertOk()->assertSee('Nuevo Pago');
    }

    public function test_quien_solo_postulo_registra_pagos_si_esta_agregando_un_programa(): void
    {
        $this->en($this->postulante());
        $this->get(route('plataforma.pago'))->assertOk()->assertSee('PLATAFORMA DEL POSTULANTE')->assertSee('Proceso de Admisión')->assertDontSee('Nuevo Pago');

        $this->get(route('tramite.estudiante.nueva', ['programa' => 'otro']))->assertOk();
        $this->get(route('plataforma.pago'))->assertOk()->assertSee('Nuevo Pago');
    }

    public function test_guarda_su_foto_sin_un_proceso_de_admision(): void
    {
        Livewire::test(Perfil::class)
            ->call('cargar_perfil')
            ->set('perfil', UploadedFile::fake()->image('foto.png', 200, 200))
            ->call('actualizar_perfil')
            ->assertHasNoErrors();

        $foto = $this->cuenta->fresh()->usuario_estudiante_perfil_url;
        $this->assertStringStartsWith('Posgrado/'.EnLaPlataforma::CARPETA.'/41990001/Perfil/', $foto);
        Storage::disk('files_publico')->assertExists($foto);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function llenar(array $datos = []): TestableLivewire
    {
        $pagina = Livewire::test(Pagos::class)->call('modo');
        $datos += [
            'numero_operacion' => '990001', 'monto_operacion' => 70, 'fecha_pago' => now()->toDateString(), 'canal_pago' => 1,
            'concepto_pago' => $this->egresado->id_concepto_pago, 'voucher' => UploadedFile::fake()->image('voucher.png', 300, 400), 'terminos_condiciones_pagos' => true,
        ];

        foreach ($datos as $campo => $dato) {
            $pagina->set($campo, $dato);
        }

        return $pagina;
    }

    /** @return list<int> los que puede elegir al registrar un pago */
    private function conceptos(): array
    {
        return Livewire::test(Pagos::class)->viewData('conceptos_modal')->pluck('id_concepto_pago')->map(fn ($id) => (int) $id)->values()->all();
    }

    private function postulante(): UsuarioEstudiante
    {
        return UsuarioEstudiante::query()
            ->whereHas('persona', fn ($q) => $q->has('inscripcion')->doesntHave('admitido'))
            ->firstOrFail();
    }

    private function en(UsuarioEstudiante $usuario): void
    {
        Auth::guard('plataforma')->setUser($usuario);
    }
}
