<?php

namespace Tests\Feature\Tramite;

use App\Http\Livewire\Tramite\Personal\Areas;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/** Personal por área: Administración agrega, quita y registra el cargo de quienes trabajan en cada área. */
class AreasTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
    }

    public function test_solo_administracion_entra(): void
    {
        $this->conSesion($this->administrador())->get(route('tramite.personal.areas'))
            ->assertOk()
            ->assertSee('Personal por área')
            ->assertSee('Coordinación Académica')
            ->assertSee('Sara Prueba Secretaría')
            ->assertSee('Coordinadora académica');

        foreach ([$this->secretaria, $this->contable, $this->coordinador] as $usuario) {
            $this->conSesion($usuario)->get(route('tramite.personal.areas'))->assertForbidden();
        }

        $this->conSesion($this->administrador())->get(route('tramite.personal.tipos'))->assertSee(route('tramite.personal.areas'), false);
        $this->conSesion($this->secretaria)->get(route('tramite.personal.recepcion'))->assertDontSee(route('tramite.personal.areas'), false);

        $this->en($this->secretaria);
        Livewire::test(Areas::class)->assertForbidden();
    }

    public function test_agrega_edita_y_quita_a_una_persona(): void
    {
        $docente = $this->docente();
        $this->assertFalse($this->coordinacion->tieneUsuario($docente));

        $this->pantalla()
            ->call('nuevo', $this->coordinacion->id_tramite_area)
            ->assertDispatchedBrowserEvent('modal', fn ($evento, $datos) => $datos === ['id' => 'modalPersonal', 'accion' => 'abrir'])
            ->assertViewHas('candidatos', fn ($candidatos) => $candidatos->contains('id', $docente->id_usuario)
                && ! $candidatos->contains('id', $this->coordinador->id_usuario))
            ->set('idUsuario', (string) $docente->id_usuario)
            ->set('cargo', '  Coordinador de la maestría ')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'ya forma parte de Coordinación Académica'));

        $this->assertTrue($this->coordinacion->tieneUsuario($docente));
        $this->assertSame('Coordinador de la maestría', $this->coordinacion->cargoDe($docente));

        // No se agrega dos veces
        $this->pantalla()
            ->call('nuevo', $this->coordinacion->id_tramite_area)
            ->set('idUsuario', (string) $docente->id_usuario)
            ->call('guardar')
            ->assertHasErrors(['idUsuario' => 'unique']);

        // Editar el cargo; vacío, firma con el nombre del área
        $this->pantalla()
            ->call('editar', $this->coordinacion->id_tramite_area, $docente->id_usuario)
            ->assertSet('cargo', 'Coordinador de la maestría')
            ->assertSet('editando', true)
            ->set('cargo', '')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame('Coordinación Académica', $this->coordinacion->cargoDe($docente));

        $this->pantalla()
            ->call('quitar', $this->coordinacion->id_tramite_area, $docente->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'ya no forma parte de Coordinación Académica'));
        $this->assertFalse($this->coordinacion->tieneUsuario($docente));
    }

    public function test_solo_usuarios_que_pueden_ingresar(): void
    {
        $docente = $this->docente();
        $docente->update(['usuario_estado' => 0]);

        $this->pantalla()
            ->call('nuevo', $this->coordinacion->id_tramite_area)
            ->assertViewHas('candidatos', fn ($candidatos) => ! $candidatos->contains('id', $docente->id_usuario))
            ->set('idUsuario', (string) $docente->id_usuario)
            ->call('guardar')
            ->assertHasErrors(['idUsuario' => 'exists']);

        $this->pantalla()
            ->call('nuevo', $this->coordinacion->id_tramite_area)
            ->call('guardar')
            ->assertHasErrors(['idUsuario' => 'required']);
    }

    public function test_cargo_de_quien_pertenece_por_su_area_de_siepg(): void
    {
        $administracion = Area::where('codigo', Area::ADMINISTRACION)->firstOrFail();
        $administrador = $this->administrador();

        $this->pantalla()->assertSee('Área de SIEPG')->assertSee($administrador->usuario_correo);

        $this->pantalla()
            ->call('editar', $administracion->id_tramite_area, $administrador->id_usuario)
            ->set('cargo', 'Jefe de soporte')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame('Jefe de soporte', $administracion->cargoDe($administrador));

        // Quitarle el cargo no lo saca del área: sigue por SIEPG
        $this->pantalla()
            ->call('quitar', $administracion->id_tramite_area, $administrador->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'Sigue en Administración del módulo'));
        $this->assertTrue($administracion->tieneUsuario($administrador));
        $this->assertSame('Administración del módulo', $administracion->cargoDe($administrador));
    }

    public function test_nadie_se_quita_a_si_mismo_de_administracion(): void
    {
        $administracion = Area::where('codigo', Area::ADMINISTRACION)->firstOrFail();
        $administracion->usuarios()->attach($this->secretaria->id_usuario, ['cargo' => 'Apoyo']);

        $this->en($this->secretaria);
        Livewire::test(Areas::class)
            ->call('quitar', $administracion->id_tramite_area, $this->secretaria->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'warning');
        $this->assertTrue($administracion->tieneUsuario($this->secretaria));

        // A otro sí lo quita
        Livewire::test(Areas::class)
            ->call('quitar', $this->coordinacion->id_tramite_area, $this->coordinador->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'success');
        $this->assertFalse($this->coordinacion->tieneUsuario($this->coordinador));
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function pantalla(): TestableLivewire
    {
        $this->en($this->administrador());

        return Livewire::test(Areas::class);
    }

    /** Docente activo de SIEPG que no está en ningún área del trámite. */
    private function docente(): Usuario
    {
        return Usuario::query()
            ->where('usuario_estado', '!=', 0)
            ->whereHas('trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 1))
            ->whereNotIn('id_usuario', Area::query()->join('tramite_area_usuario', 'tramite_area_usuario.id_tramite_area', '=', 'tramite_area.id_tramite_area')->select('id_usuario'))
            ->orderBy('id_usuario')
            ->firstOrFail();
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }

    private function en(Usuario $usuario): void
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);
        Auth::shouldUse(AccesoPersonal::GUARD);
    }
}
