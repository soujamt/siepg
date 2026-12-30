<?php

namespace Tests\Feature\Tramite;

use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Lo que se ve en el módulo cuando una página no existe o no es para quien la abre. */
class PaginasDeErrorTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
    }

    public function test_un_expediente_que_no_hay_lleva_a_buscarlo(): void
    {
        $ajeno = $this->registrar();   // Secretaría aún no lo recibe: Contabilidad no lo ve

        foreach ([99999999, $ajeno->id_tramite_expediente] as $id) {
            $this->conSesion($this->contable, AccesoPersonal::GUARD)->get(route('tramite.personal.expediente', $id))
                ->assertNotFound()
                ->assertSee('No encontramos ese expediente')
                ->assertSee('o el expediente todavía no llega a Contabilidad')
                ->assertSee('Buscar un expediente')
                ->assertSee(route('tramite.personal.evaluacion'), false);
        }

        // Secretaría los ve todos: si no está, no existe
        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)->get(route('tramite.personal.expediente', 99999999))
            ->assertNotFound()->assertDontSee('todavía no llega');
    }

    public function test_la_pagina_de_otra_oficina_dice_de_cual_es_su_usuario(): void
    {
        $this->conSesion($this->contable, AccesoPersonal::GUARD)->get(route('tramite.personal.recepcion'))
            ->assertForbidden()
            ->assertSee('Esta página es de otra oficina')
            ->assertSee('Tu usuario es de Contabilidad.');
        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)->get(route('tramite.personal.tipos'))
            ->assertForbidden()
            ->assertSee('Tu usuario es de Secretaría Académica.');
    }

    public function test_quien_no_tiene_area_ve_a_quien_pedirsela(): void
    {
        $docente = Usuario::query()
            ->whereHas('trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 1)->where('trabajador_tipo_trabajador_estado', 1))
            ->whereNotIn('id_usuario', DB::table('tramite_area_usuario')->select('id_usuario'))
            ->firstOrFail();

        $this->conSesion($docente, AccesoPersonal::GUARD)->get(route('tramite.personal.inicio'))
            ->assertForbidden()
            ->assertSee('Todavía no perteneces a un área del trámite')
            ->assertSee('Volver a SIEPG');
    }

    public function test_al_estudiante_lo_lleva_a_mis_tramites(): void
    {
        $this->conSesion($this->otroEstudiante, AccesoEstudiante::GUARD)->get(route('tramite.estudiante.expediente', $this->registrar()))
            ->assertNotFound()
            ->assertSee('No encontramos esa solicitud')
            ->assertSee(route('tramite.estudiante.inicio'), false);
    }

    public function test_no_se_ocupa_de_lo_demas(): void
    {
        // Una respuesta JSON sigue siendo JSON
        $this->conSesion($this->contable, AccesoPersonal::GUARD)->getJson(route('tramite.personal.expediente', 99999999))
            ->assertNotFound()->assertJsonStructure(['message']);

        // Las demás páginas de SIEPG muestran el error de siempre
        $this->get('/una-pagina-que-no-existe')->assertNotFound()->assertDontSee('No encontramos esa página');
    }

    private function conSesion(Usuario|UsuarioEstudiante $usuario, string $guard): static
    {
        Auth::guard($guard)->setUser($usuario);

        return $this;
    }
}
