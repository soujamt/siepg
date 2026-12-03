<?php

namespace Tests\Feature\Login;

use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * "Cerrar sesión" del personal, la plataforma y la evaluación: un formulario a su ruta de salir, que solo
 * cierra la sesión de ese lado.
 */
class SalirTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_estudiante_sale_y_el_personal_sigue_adentro(): void
    {
        $this->actingAs($this->personal(), 'usuario')
            ->actingAs($this->estudiante(), 'plataforma')
            ->post(route('plataforma.salir'))
            ->assertRedirect(route('plataforma.login'));

        $this->assertGuest('plataforma');
        $this->assertAuthenticated('usuario');
    }

    public function test_el_personal_sale_y_el_estudiante_sigue_adentro(): void
    {
        $this->actingAs($this->estudiante(), 'plataforma')
            ->actingAs($this->personal(), 'usuario')
            ->post(route('salir'))
            ->assertRedirect(route('login'));

        $this->assertGuest('usuario');
        $this->assertAuthenticated('plataforma');
    }

    public function test_el_evaluador_sale(): void
    {
        $this->actingAs($this->personal(), 'evaluacion')
            ->post(route('evaluacion.salir'))
            ->assertRedirect(route('evaluacion.login'));

        $this->assertGuest('evaluacion');
    }

    public function test_salir_no_se_hace_con_un_enlace(): void
    {
        $this->actingAs($this->estudiante(), 'plataforma')
            ->get('/plataforma/salir')
            ->assertStatus(405);

        $this->assertAuthenticated('plataforma');
    }

    public function test_la_plataforma_cierra_sesion_con_un_formulario(): void
    {
        $this->actingAs($this->estudiante(), 'plataforma')
            ->get(route('plataforma.inicio'))
            ->assertOk()
            ->assertSee('action="'.route('plataforma.salir').'"', false)
            ->assertDontSee('cerrar_sesion');
    }

    private function personal(): Usuario
    {
        return Usuario::where('usuario_correo', 'secretaria@tramite.test')->firstOrFail();
    }

    private function estudiante(): UsuarioEstudiante
    {
        return UsuarioEstudiante::where('usuario_estudiante', 'estudiante@tramite.test')->firstOrFail();
    }
}
