<?php

namespace Tests\Feature\Login;

use App\Http\Livewire\ModuloAdministrador\Auth\Login as LoginPersonal;
use App\Http\Livewire\ModuloPlataforma\Auth\Login as LoginPlataforma;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pantalla de los dos logins (layouts.acceso): cada uno dice de quién es, enlaza al otro y
 * muestra los errores con nombres que se entienden.
 */
class PantallaLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cada_login_dice_de_quien_es_y_enlaza_al_otro(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Ingreso del personal')
            ->assertSee('data-login="personal"', false)
            ->assertSee(route('plataforma.login'));

        $this->get(route('plataforma.login'))
            ->assertOk()
            ->assertSee('Plataforma del Estudiante')
            ->assertSee('data-login="estudiantes"', false)
            ->assertSee(route('login'))
            ->assertSee(route('tramite.cuenta.nueva'))
            ->assertSee(route('tramite.cuenta.olvide'));
    }

    public function test_los_campos_vacios_se_nombran_como_en_la_pantalla(): void
    {
        Livewire::test(LoginPersonal::class)
            ->call('ingresar')
            ->assertSee('El campo correo electrónico es requerido.')
            ->assertSee('El campo contraseña es requerido.');

        Livewire::test(LoginPlataforma::class)
            ->call('ingresar_plataforma')
            ->assertSee('El campo correo electrónico es requerido.')
            ->assertSee('El campo contraseña es requerido.');
    }

    public function test_con_la_contrasena_equivocada_lo_dice_claro(): void
    {
        $estudiante = UsuarioEstudiante::query()->firstOrFail();
        $estudiante->forceFill(['usuario_estudiante_password' => Hash::make('la-de-verdad')])->save();

        // El login espera 3 segundos antes de responder
        Livewire::test(LoginPlataforma::class)
            ->set('usuario', $estudiante->usuario_estudiante)
            ->set('password', 'otra-cualquiera')
            ->call('ingresar_plataforma')
            ->assertSee('El correo o la contraseña no son correctos')
            ->assertSee('Revisa que la contraseña esté escrita tal cual, con sus mayúsculas.');

        $this->assertGuest('plataforma');
    }
}
