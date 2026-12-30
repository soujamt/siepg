<?php

namespace Tests\Feature\Plataforma;

use App\Http\Livewire\ModuloPlataforma\Perfil\Index;
use App\Models\Persona;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Livewire\Exceptions\CannotBindToModelDataWithoutValidationRuleException;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mi perfil: el estudiante cambia su foto, celular, correo, contraseña y dirección. El nombre no: es el que
 * imprimen las constancias, y lo corrige la Escuela desde Estudiantes (módulo administrador).
 */
class PerfilTest extends TestCase
{
    use DatabaseTransactions;

    private UsuarioEstudiante $estudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $this->estudiante = UsuarioEstudiante::query()
            ->whereHas('persona', fn ($q) => $q->has('inscripcion'))
            ->firstOrFail();
        Auth::guard('plataforma')->setUser($this->estudiante);
    }

    public function test_guarda_sus_datos_de_contacto_y_deja_el_nombre_como_estaba(): void
    {
        $antes = $this->nombre();

        Livewire::test(Index::class)
            ->call('cargar_perfil')
            ->set('celular', '900000123')
            ->set('correo_electronico', 'Perfil@Tramite.test')
            ->set('direccion', 'Jirón de prueba 123')
            ->call('actualizar_perfil')
            ->assertHasNoErrors();

        $persona = $this->persona();
        $this->assertSame('900000123', $persona->celular);
        $this->assertSame('perfil@tramite.test', $persona->correo);
        $this->assertSame('JIRÓN DE PRUEBA 123', $persona->direccion);
        $this->assertSame('perfil@tramite.test', $this->estudiante->fresh()->usuario_estudiante);
        $this->assertSame($antes, $this->nombre());
    }

    /** Aunque se envíe el dato sin pasar por el formulario, no hay dónde recibirlo. */
    public function test_no_acepta_un_nombre_enviado_a_mano(): void
    {
        $antes = $this->nombre();
        $casos = [
            'nombre' => PublicPropertyNotFoundException::class,
            'apellido_paterno' => PublicPropertyNotFoundException::class,
            'apellido_materno' => PublicPropertyNotFoundException::class,
            'usuario.persona.nombre' => CannotBindToModelDataWithoutValidationRuleException::class,
        ];

        foreach ($casos as $campo => $excepcion) {
            try {
                Livewire::test(Index::class)->set($campo, 'OTRO NOMBRE')->call('actualizar_perfil');
                $this->fail("Aceptó «{$campo}».");
            } catch (\Exception $e) {
                $this->assertInstanceOf($excepcion, $e, $campo);
            }
        }

        $this->assertSame($antes, $this->nombre());
    }

    public function test_muestra_el_nombre_y_a_quien_pedir_que_lo_corrija(): void
    {
        $persona = $this->persona();

        Livewire::test(Index::class)
            ->assertSee("{$persona->nombre} {$persona->apellido_paterno} {$persona->apellido_materno}")
            ->assertSee('mailto:mesadepartes_epg@unu.edu.pe', false)
            ->assertDontSee('wire:model="nombre"', false)
            ->assertDontSee('wire:model="apellido_paterno"', false)
            ->assertDontSee('wire:model="apellido_materno"', false)
            ->assertSee('foto de perfil, celular, correo electrónico');
    }

    private function persona(): Persona
    {
        return Persona::findOrFail($this->estudiante->id_persona);
    }

    /** @return array<string, string> */
    private function nombre(): array
    {
        return $this->persona()->only(['nombre', 'apellido_paterno', 'apellido_materno', 'nombre_completo']);
    }
}
