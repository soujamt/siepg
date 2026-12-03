<?php

namespace Tests\Feature\Login;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Cerrar sesión" con el token vencido (la sesión venció o se salió del trámite en otra pestaña): termina
 * de salir en vez de mostrar "419 Page Expired", pero solo desde una página de SIEPG.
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

    /** Ruta de salir, guard, login y quién está adentro */
    public static function salidas(): array
    {
        return [
            'personal (SIEPG)' => ['salir', 'usuario', 'login', 'personal'],
            'plataforma' => ['plataforma.salir', 'plataforma', 'plataforma.login', 'estudiante'],
            'evaluación' => ['evaluacion.salir', 'evaluacion', 'evaluacion.login', 'personal'],
            'personal del trámite' => ['tramite.personal.salir', 'usuario', 'login', 'personal'],
            'estudiante del trámite' => ['tramite.estudiante.salir', 'plataforma', 'plataforma.login', 'estudiante'],
        ];
    }

    #[DataProvider('salidas')]
    public function test_sale_aunque_el_token_haya_vencido(string $ruta, string $guard, string $login, string $quien): void
    {
        $this->actingAs($this->usuario($quien), $guard)
            ->withHeaders(self::MISMA_PAGINA)
            ->post(route($ruta))
            ->assertRedirect(route($login));

        $this->assertGuest($guard);
    }

    #[DataProvider('salidas')]
    public function test_otra_pagina_no_puede_cerrar_la_sesion(string $ruta, string $guard, string $login, string $quien): void
    {
        $this->actingAs($this->usuario($quien), $guard)
            ->withHeaders(['Sec-Fetch-Site' => 'cross-site'])
            ->post(route($ruta))
            ->assertRedirect(route($login));

        $this->assertAuthenticated($guard);
    }

    public function test_los_demas_formularios_siguen_respondiendo_419(): void
    {
        Route::post('/prueba-token-vencido', fn () => 'ok')->middleware('web');

        $this->withHeaders(self::MISMA_PAGINA)
            ->post('/prueba-token-vencido')
            ->assertStatus(419);
    }

    private function usuario(string $quien): Authenticatable
    {
        return $quien === 'estudiante'
            ? UsuarioEstudiante::query()->firstOrFail()
            : Usuario::where('usuario_correo', 'secretaria@tramite.test')->firstOrFail();
    }
}
