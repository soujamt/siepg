<?php

namespace Tests\Feature\Inscripcion;

use App\Http\Livewire\ModuloInscripcion\RegistroAlumnos\Gracias;
use App\Jobs\ProcessEnvioCredenciales;
use App\Models\Admitido;
use App\Models\UsuarioEstudiante;
use App\Services\Inscripcion\RegistroReciente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Página final del registro de alumnos (/posgrado/registro): muestra el usuario y la contraseña inicial,
 * así que solo la ve el navegador que acaba de hacer el registro, y por un rato.
 */
class RegistroAlumnosTest extends TestCase
{
    use DatabaseTransactions;

    private UsuarioEstudiante $estudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $admitido = Admitido::query()
            ->whereIn('id_persona', UsuarioEstudiante::query()->select('id_persona'))
            ->orderBy('id_admitido')
            ->firstOrFail();
        $this->estudiante = UsuarioEstudiante::where('id_persona', $admitido->id_persona)->firstOrFail();
    }

    public function test_sin_haberse_registrado_no_ve_credenciales_ni_las_envia(): void
    {
        Bus::fake();
        $id = $this->estudiante->id_persona;

        $this->get(route('posgrado.gracias', ['id' => $id]))
            ->assertRedirect(route('plataforma.login'));
        $this->get(route('posgrado.credenciales-email', ['id' => $id]))
            ->assertRedirect(route('plataforma.login'));

        Bus::assertNotDispatched(ProcessEnvioCredenciales::class);

        // Con la sesión de la plataforma abierta también va al login, que lo lleva a su inicio
        $this->actingAs($this->estudiante, 'plataforma')
            ->get(route('posgrado.gracias', ['id' => $id]))
            ->assertRedirect(route('plataforma.login'));
        $this->get(route('plataforma.login'))
            ->assertRedirect(route('plataforma.inicio'));
    }

    public function test_quien_se_acaba_de_registrar_ve_sus_credenciales_y_recibe_un_solo_correo(): void
    {
        Bus::fake();
        $id = $this->estudiante->id_persona;
        RegistroReciente::recordar(RegistroReciente::ALUMNO, ['id_persona' => $id]);

        $this->get(route('posgrado.credenciales-email', ['id' => $id]))
            ->assertRedirect(route('posgrado.gracias', ['id' => $id]));
        $this->get(route('posgrado.credenciales-email', ['id' => $id]))
            ->assertRedirect(route('posgrado.gracias', ['id' => $id]));
        Bus::assertDispatchedTimes(ProcessEnvioCredenciales::class, 1);

        $this->get(route('posgrado.gracias', ['id' => $id]))
            ->assertOk()
            ->assertSee($this->estudiante->usuario_estudiante);
    }

    public function test_no_ve_las_credenciales_de_otra_persona_ni_pasado_el_tiempo(): void
    {
        $id = $this->estudiante->id_persona;
        $otro = UsuarioEstudiante::where('id_persona', '!=', $id)->firstOrFail();

        RegistroReciente::recordar(RegistroReciente::ALUMNO, ['id_persona' => $id]);
        $this->get(route('posgrado.gracias', ['id' => $otro->id_persona]))
            ->assertRedirect(route('plataforma.login'));

        $this->travel(RegistroReciente::MINUTOS + 1)->minutes();
        $this->get(route('posgrado.gracias', ['id' => $id]))
            ->assertRedirect(route('plataforma.login'));
    }

    public function test_desde_el_navegador_no_se_cambia_de_quien_es_la_pagina_final(): void
    {
        $otro = UsuarioEstudiante::where('id_persona', '!=', $this->estudiante->id_persona)->firstOrFail();

        Livewire::test(Gracias::class, ['id_persona' => $this->estudiante->id_persona])
            ->assertSee($this->estudiante->usuario_estudiante)
            ->set('id_persona', $otro->id_persona)
            ->assertForbidden();
    }

    /** Es para quien reingresa: la Escuela le da la dirección. Desde el ingreso se llega al registro corto, el de los trámites. */
    public function test_el_registro_de_reingresantes_sigue_abierto_y_el_ingreso_lleva_al_corto(): void
    {
        $this->get(route('posgrado.registro'))->assertOk();
        $this->get(route('plataforma.login'))
            ->assertOk()
            ->assertSee(route('tramite.cuenta.nueva'))
            ->assertDontSee(route('posgrado.registro'));
    }
}
