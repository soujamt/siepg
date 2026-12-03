<?php

namespace Tests\Feature\Tramite;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * "Salir" con el token vencido (la sesión venció o se salió del otro lado en otra pestaña):
 * termina de salir en vez de mostrar "419 Page Expired", pero solo desde una página de SIEPG.
 */
class SalidaSinTokenTest extends TestCase
{
    use DatabaseTransactions;

    private const MISMA_PAGINA = ['Sec-Fetch-Site' => 'same-origin'];

    protected function setUp(): void
    {
        parent::setUp();

        // En las pruebas Laravel no revisa el token: aquí siempre falla, como con la sesión vencida
        $this->app->instance(VerifyCsrfToken::class, new class
        {
            public function handle(Request $request, Closure $next)
            {
                throw new TokenMismatchException('CSRF token mismatch.');
            }
        });
    }

    public function test_el_estudiante_sale_aunque_el_token_haya_vencido(): void
    {
        $this->actingAs(UsuarioEstudiante::query()->firstOrFail(), 'plataforma')
            ->withHeaders(self::MISMA_PAGINA)
            ->post(route('tramite.estudiante.salir'))
            ->assertRedirect(route('plataforma.login'));

        $this->assertGuest('plataforma');
    }

    public function test_el_personal_sale_aunque_el_token_haya_vencido(): void
    {
        $this->actingAs(Usuario::where('usuario_correo', 'secretaria@tramite.test')->firstOrFail(), 'usuario')
            ->withHeaders(self::MISMA_PAGINA)
            ->post(route('tramite.personal.salir'))
            ->assertRedirect(route('login'));

        $this->assertGuest('usuario');
    }

    public function test_otra_pagina_no_puede_cerrar_la_sesion(): void
    {
        $this->actingAs(UsuarioEstudiante::query()->firstOrFail(), 'plataforma')
            ->withHeaders(['Sec-Fetch-Site' => 'cross-site'])
            ->post(route('tramite.estudiante.salir'))
            ->assertRedirect(route('plataforma.login'));

        $this->assertAuthenticated('plataforma');
    }

    public function test_los_demas_formularios_siguen_respondiendo_419(): void
    {
        Route::post('/prueba-token-vencido', fn () => 'ok')->middleware('web');

        $this->withHeaders(self::MISMA_PAGINA)
            ->post('/prueba-token-vencido')
            ->assertStatus(419);
    }
}
