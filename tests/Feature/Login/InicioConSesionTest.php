<?php

namespace Tests\Feature\Login;

use App\Http\Livewire\ModuloAdministrador\Auth\Login;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quien entra al login con la sesión ya abierta va a su inicio. Antes volvía a la página anterior, y si
 * esa página mandaba al login (el botón "Ir al login" del registro) parecía no hacer nada o daba vueltas.
 */
class InicioConSesionTest extends TestCase
{
    use DatabaseTransactions;

    private const CLAVE = 'clave-de-esta-prueba';

    public function test_sin_sesion_se_ven_los_dos_logins(): void
    {
        $this->get(route('login'))->assertOk();
        $this->get(route('plataforma.login'))->assertOk();
    }

    public function test_el_estudiante_con_sesion_va_a_su_inicio(): void
    {
        $this->actingAs(UsuarioEstudiante::query()->firstOrFail(), 'plataforma')
            ->get(route('plataforma.login'))
            ->assertRedirect(route('plataforma.inicio'));
    }

    public function test_el_personal_con_sesion_va_al_inicio_de_su_rol(): void
    {
        $casos = [
            'docente.inicio' => $this->usuarioDe(1),
            'coordinador.inicio' => $this->usuarioDe(2),
            'administrador.dashboard' => $this->usuarioDe(3, 3),
            'contable.inicio' => $this->usuarioDe(3, 1),
            'record.inicio' => $this->usuarioDe(3, 9),
            'tramite.personal.inicio' => Usuario::where('usuario_correo', 'secretaria@tramite.test')->firstOrFail(),
        ];

        foreach ($casos as $ruta => $usuario) {
            $this->assertSame($ruta, $usuario->rutaInicio(), $usuario->usuario_correo);

            $this->actingAs($usuario, 'usuario')
                ->get(route('login'))
                ->assertRedirect(route($ruta));
        }
    }

    public function test_quien_no_tiene_vista_ve_el_login(): void
    {
        $usuario = $this->usuarioSinTrabajador();

        $this->assertNull($usuario->rutaInicio());
        $this->actingAs($usuario, 'usuario')
            ->get(route('login'))
            ->assertOk();
    }

    public function test_el_login_sigue_llevando_a_cada_uno_a_su_vista(): void
    {
        $usuario = Usuario::where('usuario_correo', 'secretaria@tramite.test')->firstOrFail();
        $usuario->forceFill(['usuario_password' => Hash::make(self::CLAVE)])->save();

        Livewire::test(Login::class)
            ->set('email', $usuario->usuario_correo)
            ->set('password', self::CLAVE)
            ->call('ingresar')
            ->assertRedirect(route('tramite.personal.inicio'));

        $this->assertAuthenticatedAs($usuario, 'usuario');
    }

    public function test_el_login_avisa_si_el_usuario_no_tiene_trabajador(): void
    {
        $usuario = $this->usuarioSinTrabajador();

        // Livewire muestra el mensaje en la misma pantalla del login
        Livewire::test(Login::class)
            ->set('email', $usuario->usuario_correo)
            ->set('password', self::CLAVE)
            ->call('ingresar')
            ->assertSee('Usuario no asignado');

        $this->assertGuest('usuario');
    }

    /** Un usuario activo de ese tipo de trabajador (y área, si es administrativo) */
    private function usuarioDe(int $tipo, ?int $area = null): Usuario
    {
        return Usuario::query()
            ->where('usuario_estado', '!=', 0)
            ->whereHas('trabajador_tipo_trabajador', function ($q) use ($tipo, $area) {
                $q->where('id_tipo_trabajador', $tipo)
                    ->when($area, fn ($q) => $q->whereHas('trabajador.administrativo', fn ($q) => $q->where('id_area_administrativo', $area)));
            })
            ->orderBy('id_usuario')
            ->firstOrFail();
    }

    private function usuarioSinTrabajador(): Usuario
    {
        $usuario = new Usuario;
        $usuario->forceFill([
            'usuario_nombre' => 'PRUEBA SIN TRABAJADOR',
            'usuario_correo' => 'sin.trabajador@login.test',
            'usuario_password' => Hash::make(self::CLAVE),
            'usuario_estado' => 1,
        ])->save();

        return $usuario;
    }
}
