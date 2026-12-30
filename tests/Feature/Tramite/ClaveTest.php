<?php

namespace Tests\Feature\Tramite;

use App\Http\Livewire\ModuloPlataforma\Auth\Login;
use App\Http\Livewire\Tramite\Cuenta\ClaveNueva;
use App\Http\Livewire\Tramite\Cuenta\Olvide;
use App\Mail\Tramite\ClaveNuevaMail;
use App\Models\Tramite\EnlaceClave;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\ClaveOlvidada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/** Quien olvidó la contraseña de la Plataforma crea otra con un enlace que le llega a su correo. */
class ClaveTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaCuentas;
    use SinNombresRepetidos;

    private UsuarioEstudiante $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cuenta = $this->cuentaNueva();
        Mail::fake();
    }

    public function test_la_pagina_responde_lo_mismo_haya_o_no_una_cuenta(): void
    {
        $this->get(route('plataforma.login'))->assertOk()->assertSee(route('tramite.cuenta.olvide'));
        $this->get(route('tramite.cuenta.olvide'))->assertOk()->assertSee('¿Olvidaste tu contraseña?');

        $con = $this->pedir('Nadia@Registro.test')->assertSee('Revisa tu correo')->assertSee('Si hay una cuenta con');
        $sin = $this->pedir('nadie@registro.test')->assertSee('Revisa tu correo')->assertSee('Si hay una cuenta con');
        $sinId = fn ($pagina, string $correo) => preg_replace('/wire:id="[^"]+"/', '', str_replace($correo, '', $pagina->lastRenderedDom));
        $this->assertSame($sinId($con, 'nadia@registro.test'), $sinId($sin, 'nadie@registro.test'));

        $this->assertCount(1, $this->enlaces());
        $correo = Mail::sent(ClaveNuevaMail::class)->first();
        $correo->assertTo('nadia@registro.test');
        $correo->assertSeeInHtml('Hola, Nadia');

        Livewire::test(Olvide::class)->call('enviar')->assertHasErrors('correo')->set('correo', 'nadia')->call('enviar')->assertHasErrors('correo');
    }

    public function test_crea_otra_e_ingresa_con_ella(): void
    {
        $token = $this->enlace();
        $this->get(route('tramite.cuenta.clave', $token))->assertOk()->assertSee('Crea tu contraseña nueva')->assertSee('nadia@registro.test');

        $pagina = Livewire::test(ClaveNueva::class, ['token' => $token])
            ->set('clave', 'corta')->call('guardar')->assertHasErrors('clave')
            ->set('clave', '41990001')->call('guardar')->assertSee('Elige una que no sea tu número de documento.')
            ->set('clave', 'la-nueva-de-prueba')->call('guardar')->assertRedirect(route('plataforma.login'));

        $this->assertTrue(Hash::check('la-nueva-de-prueba', $this->cuenta->fresh()->usuario_estudiante_password));
        $this->assertGuest('plataforma');   // el enlace por sí solo no abre la cuenta
        Livewire::test(Login::class)
            ->assertSet('usuario', 'nadia@registro.test')
            ->assertSee('Guardaste tu contraseña nueva')
            ->set('password', 'la-nueva-de-prueba')->call('ingresar_plataforma')->assertRedirect(route('tramite.estudiante.inicio'));

        // Se usa una sola vez
        $pagina->set('clave', 'otra-mas-de-prueba')->call('guardar')->assertSee('Este enlace ya no sirve');
        $this->assertTrue(Hash::check('la-nueva-de-prueba', $this->cuenta->fresh()->usuario_estudiante_password));
    }

    public function test_sirve_una_hora_y_el_ultimo_reemplaza_al_anterior(): void
    {
        $primero = $this->enlace();
        // Uno por minuto: el que se acaba de enviar sigue sirviendo
        $this->pedir('nadia@registro.test');
        $this->assertSame([$primero], $this->enlaces());

        $this->travel(2)->minutes();
        $segundo = $this->enlace();
        $this->get(route('tramite.cuenta.clave', $primero))->assertOk()->assertSee('Este enlace ya no sirve');
        $this->get(route('tramite.cuenta.clave', $segundo))->assertOk()->assertSee('Crea tu contraseña nueva');

        $this->travel(ClaveOlvidada::MINUTOS)->minutes();
        $this->get(route('tramite.cuenta.clave', $segundo))->assertOk()->assertSee('Este enlace ya no sirve')->assertSee(route('tramite.cuenta.olvide'));
        // Del enlace solo se guarda su huella
        $this->assertStringNotContainsString($segundo, EnlaceClave::query()->find($this->cuenta->getKey())->huella);
    }

    public function test_una_cuenta_cerrada_no_recibe_nada(): void
    {
        $this->cuenta->delete();

        $this->pedir('nadia@registro.test')->assertSee('Revisa tu correo');
        Mail::assertNothingSent();
    }

    private function pedir(string $correo): TestableLivewire
    {
        $pagina = Livewire::test(Olvide::class)->set('correo', $correo)->call('enviar');
        // El correo sale después de responder
        app()->terminate();

        return $pagina;
    }

    /** Pide uno y devuelve lo que lleva su enlace. */
    private function enlace(): string
    {
        $this->pedir('nadia@registro.test');

        return last($this->enlaces());
    }

    /**
     * Los enlaces distintos que se enviaron. En las pruebas todas las peticiones son de la misma aplicación, y lo que se deja para después
     * de responder se repite en cada una; en el servidor, cada petición tiene la suya.
     *
     * @return list<string>
     */
    private function enlaces(): array
    {
        return Mail::sent(ClaveNuevaMail::class)
            ->map(fn (ClaveNuevaMail $correo) => preg_match('#/cuenta/clave/(\w+)#', $correo->render(), $partes) ? $partes[1] : null)
            ->unique()->values()->all();
    }
}
