<?php

namespace Tests\Feature\Tramite;

use App\Http\Livewire\Tramite\Personal\AgregarPersona;
use App\Http\Livewire\Tramite\Personal\Areas;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Usuario;
use App\Services\Tramite\Informes;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/** Personal por área: Administración agrega, quita y registra el cargo de quienes trabajan en cada área y su responsable. */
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
            ->assertSee('Coordinadora académica')
            ->assertSee('Solo pertenecen quienes agregues aquí.')
            ->assertSee('Quienes trabajan en el Área Contable según SIEPG entran sin agregarlos')
            ->assertSee('Dirección de la Escuela')
            ->assertSee(route('tramite.personal.areas.agregar'));
        $this->conSesion($this->administrador())->get(route('tramite.personal.areas.agregar', ['area' => Area::COORDINACION]))
            ->assertOk()->assertSee('Agregar persona');

        foreach ([$this->secretaria, $this->contable, $this->coordinador] as $usuario) {
            $this->conSesion($usuario)->get(route('tramite.personal.areas'))->assertForbidden();
            $this->conSesion($usuario)->get(route('tramite.personal.areas.agregar'))->assertForbidden();
        }

        $this->conSesion($this->administrador())->get(route('tramite.personal.tipos'))->assertSee(route('tramite.personal.areas'), false);
        $this->conSesion($this->secretaria)->get(route('tramite.personal.recepcion'))->assertDontSee(route('tramite.personal.areas'), false);

        $this->en($this->secretaria);
        Livewire::test(Areas::class)->assertForbidden();
        Livewire::test(AgregarPersona::class)->assertForbidden();
    }

    public function test_agrega_edita_y_quita_a_una_persona(): void
    {
        $docente = $this->docente();
        $this->assertFalse($this->coordinacion->tieneUsuario($docente));

        $this->agregar(Area::COORDINACION)
            ->assertSet('area', Area::COORDINACION)
            ->set('buscar', 'a')
            ->assertViewHas('resultados', fn ($resultados) => $resultados === null)
            ->set('buscar', $docente->usuario_correo)
            ->assertViewHas('resultados', fn (Collection $resultados) => $resultados->pluck('id')->all() === [(int) $docente->id_usuario])
            ->call('elegirPersona', $docente->id_usuario)
            ->set('cargo', '  Coordinador de la maestría ')
            ->assertViewHas('persona', fn (array $persona) => $persona['id'] === (int) $docente->id_usuario)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('tramite.personal.areas'));
        $this->assertStringEndsWith('ya pertenece a Coordinación Académica', session('tramite-areas')['titulo']);
        $this->assertSame('Entra con su mismo correo y contraseña de SIEPG.', session('tramite-areas')['texto']);
        $this->conSesion($this->administrador())->get(route('tramite.personal.areas'))->assertSee('ya pertenece a Coordinación Académica');

        $this->assertTrue($this->coordinacion->tieneUsuario($docente));
        $this->assertSame('Coordinador de la maestría', $this->coordinacion->cargoDe($docente));

        // En la búsqueda se ve en qué áreas está, y no se agrega dos veces
        $this->agregar(Area::COORDINACION)
            ->set('buscar', $docente->usuario_correo)
            ->assertViewHas('resultados', fn (Collection $resultados) => $resultados->first()['en'] === [Area::COORDINACION => 'Coordinación Académica'])
            ->call('elegirPersona', $docente->id_usuario)
            ->call('guardar')
            ->assertHasErrors('idUsuario')
            ->assertNoRedirect();

        // Al elegir un área en la que ya está, hay que elegir a otra persona
        $this->agregar(Area::CONTABILIDAD)
            ->call('elegirPersona', $docente->id_usuario)
            ->call('elegirArea', Area::COORDINACION)
            ->assertSet('idUsuario', null);

        // Editar el cargo; vacío, firma con el nombre del área
        $this->pantalla()
            ->call('editar', $this->coordinacion->id_tramite_area, $docente->id_usuario)
            ->assertSet('cargo', 'Coordinador de la maestría')
            ->assertSet('responsable', false)
            ->assertDispatchedBrowserEvent('tramite-enfocar', ['id' => "cargo-{$this->coordinacion->id_tramite_area}-{$docente->id_usuario}"])
            ->set('cargo', '')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', '')
            ->assertDispatchedBrowserEvent('tramite-enfocar', ['id' => "editar-{$this->coordinacion->id_tramite_area}-{$docente->id_usuario}"])
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_starts_with($datos['mensaje'], 'Se guardaron los datos de'));
        $this->assertSame('Coordinación Académica', $this->coordinacion->cargoDe($docente));
        $this->assertTrue($this->coordinacion->tieneUsuario($docente), 'Sin cargo sigue en el área: se la asignó aquí');

        $this->pantalla()
            ->call('quitar', $this->coordinacion->id_tramite_area, $docente->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_ends_with($datos['mensaje'], 'ya no pertenece a Coordinación Académica.'));
        $this->assertFalse($this->coordinacion->tieneUsuario($docente));
    }

    public function test_se_cambia_una_cosa_a_la_vez(): void
    {
        $this->pantalla()
            ->call('editar', $this->coordinacion->id_tramite_area, $this->coordinador->id_usuario)
            ->assertSet('editando', 'persona')->assertSet('cargo', 'Coordinadora académica')
            ->call('editarDireccion')
            ->assertSet('editando', 'direccion')->assertSet('cargo', '')->assertSet('idUsuario', null)
            ->call('editarNumeracion', $this->contabilidad->id_tramite_area)
            ->assertSet('editando', 'numero')->assertSet('directorCargo', '')
            ->call('cerrar')
            ->assertSet('editando', '')
            ->assertDispatchedBrowserEvent('tramite-enfocar', ['id' => "cambiar-numero-{$this->contabilidad->id_tramite_area}"]);
    }

    public function test_un_area_sin_nadie(): void
    {
        DB::table('tramite_area_usuario')->where('id_tramite_area', $this->coordinacion->id_tramite_area)->delete();

        $this->pantalla()->assertSee('Aún no hay nadie en esta área')->assertSee('Las solicitudes quedarían esperando en su etapa.');
    }

    public function test_solo_usuarios_que_pueden_ingresar(): void
    {
        $docente = $this->docente();
        $docente->update(['usuario_estado' => 0]);

        $this->agregar(Area::COORDINACION)
            ->set('buscar', $docente->usuario_correo)
            ->assertViewHas('resultados', fn (Collection $resultados) => $resultados->isEmpty())
            ->call('elegirPersona', $docente->id_usuario)
            ->call('guardar')
            ->assertHasErrors(['idUsuario' => 'exists']);

        $this->agregar()
            ->call('guardar')
            ->assertHasErrors(['area' => 'required', 'idUsuario' => 'required']);

        // Un área que no existe en la URL no se elige
        $this->agregar('noexiste')->assertSet('area', '');
    }

    public function test_responsable_que_firma_los_informes(): void
    {
        $docente = $this->docente();
        $secretaria = Area::where('codigo', Area::SECRETARIA)->firstOrFail();

        // Marcar a alguien del área como responsable
        $this->pantalla()
            ->call('editar', $this->contabilidad->id_tramite_area, $this->contable->id_usuario)
            ->set('responsable', true)
            ->call('guardar')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_ends_with($datos['mensaje'], 'es ahora responsable de Contabilidad: sus informes saldrán a su nombre.'))
            ->assertSee('Sin firma cargada: firma a mano')
            ->assertSee(route('tramite.personal.areas.firma', $this->contabilidad));
        $this->assertSame((int) $this->contable->id_usuario, (int) $this->contabilidad->fresh()->id_usuario_responsable);

        // Agregar a otra persona como responsable la reemplaza
        $this->agregar(Area::CONTABILIDAD)
            ->assertViewHas('responsableActual', fn ($nombre) => $nombre !== null)
            ->call('elegirPersona', $docente->id_usuario)
            ->set('responsable', true)
            ->assertSee('dejará de ser responsable, y los informes llevarán el nombre de')
            ->assertSee('Firmar los informes del área, como responsable')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertStringContainsString('Es su responsable: los informes del área salen a su nombre y los firma a mano', session('tramite-areas')['texto']);
        $this->assertSame((int) $docente->id_usuario, (int) $this->contabilidad->fresh()->id_usuario_responsable);

        $this->pantalla()
            ->call('editar', $this->contabilidad->id_tramite_area, $docente->id_usuario)
            ->assertSet('responsable', true)
            ->assertSee('Es responsable del área');

        // Si deja el área, el área queda sin responsable
        $this->pantalla()
            ->call('quitar', $this->contabilidad->id_tramite_area, $docente->id_usuario)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'queda sin responsable'))
            ->assertSee('Falta el responsable.');
        $this->assertNull($this->contabilidad->fresh()->id_usuario_responsable);

        // Secretaría no evalúa: no tiene responsable
        $this->agregar(Area::SECRETARIA)
            ->call('elegirPersona', $docente->id_usuario)
            ->set('responsable', true)
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertTrue($secretaria->tieneUsuario($docente));
        $this->assertNull($secretaria->fresh()->id_usuario_responsable);
    }

    public function test_cargo_de_quien_pertenece_por_su_area_de_siepg(): void
    {
        $administracion = Area::where('codigo', Area::ADMINISTRACION)->firstOrFail();
        $administrador = $this->administrador();

        $this->pantalla()->assertSee('Quienes trabajan en el Área de Soporte Informático según SIEPG')->assertSee($administrador->usuario_correo);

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

    /** Tener un cargo escrito aquí no lo asigna: al cambiarlo de área en SIEPG, deja la del trámite. */
    public function test_quien_viene_de_siepg_sale_cuando_lo_cambian_alla(): void
    {
        $administrador = $this->administrador();
        $contable = $this->docente();
        $this->contabilidad->update(['id_usuario_responsable' => null]);
        $enSiepg = fn (int $area) => DB::table('administrativo')->where('id_administrativo', $administrador->trabajador_tipo_trabajador->trabajador->administrativo->id_administrativo)->update(['id_area_administrativo' => $area]);

        // Pasa a ser de Contabilidad en SIEPG; en el trámite le ponen cargo y lo hacen responsable
        $enSiepg((int) $this->contabilidad->id_area_administrativo);
        $administrador = $administrador->fresh();
        $this->assertTrue($this->contabilidad->tieneUsuario($administrador));

        $administracion = Area::where('codigo', Area::ADMINISTRACION)->firstOrFail();
        $administracion->usuarios()->attach($contable->id_usuario);
        $this->en($contable);
        Livewire::test(Areas::class)
            ->call('editar', $this->contabilidad->id_tramite_area, $administrador->id_usuario)
            ->set('cargo', 'Jefe de Contabilidad')->set('responsable', true)
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame('Jefe de Contabilidad', $this->contabilidad->cargoDe($administrador));
        $this->assertTrue($administrador->is($this->contabilidad->fresh()->quienFirma()));

        // En SIEPG lo cambian de área: ya no está en Contabilidad, ni en la lista ni para firmar
        $enSiepg(10);
        $administrador = $administrador->fresh();
        $this->assertFalse($this->contabilidad->tieneUsuario($administrador));
        $this->assertNull($this->contabilidad->fresh()->quienFirma());
        Livewire::test(Areas::class)
            ->assertViewHas('equipos', fn (Collection $equipos) => ! $equipos[$this->contabilidad->id_tramite_area]->contains('id', (int) $administrador->id_usuario))
            ->assertSee('Falta el responsable.');

        // Si lo agregan a mano, conserva su cargo y sí se le asigna
        $this->agregarComo($contable, Area::CONTABILIDAD)
            ->call('elegirPersona', $administrador->id_usuario)->set('cargo', 'Apoyo')->call('guardar')->assertHasNoErrors();
        $this->assertTrue($this->contabilidad->tieneUsuario($administrador));
        $this->assertSame('Apoyo', $this->contabilidad->cargoDe($administrador));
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

    public function test_fija_con_que_numero_sigue_el_informe_de_un_area(): void
    {
        $this->en($this->administrador());
        $contabilidad = Area::where('codigo', Area::CONTABILIDAD)->firstOrFail();
        $informes = app(Informes::class);

        Livewire::test(Areas::class)
            ->assertSee('Próximo informe')
            ->assertSee('y las iniciales de quien lo genere')
            ->call('editarNumeracion', $contabilidad->id_tramite_area)
            ->assertSet('siguienteNumero', (string) $informes->siguienteDelArea($contabilidad))
            ->set('siguienteNumero', 'abc')
            ->call('guardarNumeracion')
            ->assertHasErrors(['siguienteNumero' => 'integer'])
            ->set('siguienteNumero', ' 9271 ')
            ->call('guardarNumeracion')
            ->assertHasNoErrors()
            ->assertSet('editando', '')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['mensaje'] === 'El próximo informe de Contabilidad será el N° 9271.')
            ->assertSee('N° 9271');
        $this->assertSame(9271, $informes->siguienteDelArea($contabilidad));

        // Administración no numera nada
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(Areas::class)->call('editarNumeracion', Area::where('codigo', Area::ADMINISTRACION)->value('id_tramite_area'));
    }

    public function test_fija_con_que_numero_sigue_la_constancia(): void
    {
        $this->en($this->administrador());
        $secretaria = Area::where('codigo', Area::SECRETARIA)->firstOrFail();
        $siguiente = Constancia::siguienteCorrelativo();

        Livewire::test(Areas::class)
            ->assertSee('Próxima constancia')
            ->assertSee('con la sigla de su tipo')
            ->assertSee(sprintf('N° %03d', $siguiente))
            ->call('editarNumeracion', $secretaria->id_tramite_area)
            ->assertSet('siguienteNumero', (string) $siguiente)
            ->assertSee('Para continuar la que llevaban en Word.')
            ->set('siguienteNumero', '0')
            ->call('guardarNumeracion')
            ->assertHasErrors(['siguienteNumero' => 'between'])
            ->set('siguienteNumero', ' 817 ')
            ->call('guardarNumeracion')
            ->assertHasNoErrors()
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['mensaje'] === 'La próxima constancia será la N° 817, con la sigla de su tipo.')
            ->assertSee('N° 817');
        $this->assertSame(817, Constancia::siguienteCorrelativo());
    }

    public function test_registra_al_director_y_el_nombre_del_anio(): void
    {
        $anio = (int) now()->year;
        $this->en($this->administrador());

        Livewire::test(Areas::class)
            ->assertSee('Falta registrarlo')
            ->call('editarDireccion')
            ->assertSet('directorCargo', Ajuste::CARGO_DIRECTOR)
            ->set('directorNombre', '  Dr. Daniel Prueba Director ')
            ->set('directorCargo', '')
            ->call('guardarDireccion')
            ->assertHasErrors(['directorCargo' => 'required'])
            ->set('directorCargo', Ajuste::CARGO_DIRECTOR)
            ->set('nombreAnio', '  “Año de   Prueba del Trámite” ')
            ->call('guardarDireccion')
            ->assertHasNoErrors()
            ->assertSet('editando', '')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['mensaje'] === 'Los informes nuevos saldrán con estos datos.')
            ->assertSee('Dr. Daniel Prueba Director')
            ->assertSee('Año de Prueba del Trámite')
            ->assertDontSee('Falta registrarlo');

        $this->assertSame('Dr. Daniel Prueba Director', Ajuste::valor(Ajuste::DIRECTOR_NOMBRE));
        $this->assertSame('Año de Prueba del Trámite', Ajuste::nombreDelAnio($anio), 'Sin comillas ni espacios de más');
        $this->assertNull(Ajuste::valor(Ajuste::DIRECTOR_CARGO), 'El cargo de siempre no se guarda');

        // Vacío, se borra
        Livewire::test(Areas::class)->call('editarDireccion')->set('directorNombre', '')->call('guardarDireccion');
        $this->assertNull(Ajuste::valor(Ajuste::DIRECTOR_NOMBRE));

        // Solo Administración
        $this->en($this->contable);
        Livewire::test(Areas::class)->assertForbidden();
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function pantalla(): TestableLivewire
    {
        $this->en($this->administrador());

        return Livewire::test(Areas::class);
    }

    /** Agregar persona, con el área de la URL (?area=). */
    private function agregar(?string $area = null): TestableLivewire
    {
        return $this->agregarComo($this->administrador(), $area);
    }

    private function agregarComo(Usuario $usuario, ?string $area = null): TestableLivewire
    {
        $this->en($usuario);

        // Siempre con withQueryParams: Livewire conserva los de la llamada anterior
        return Livewire::withQueryParams($area !== null ? ['area' => $area] : [])->test(AgregarPersona::class);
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
