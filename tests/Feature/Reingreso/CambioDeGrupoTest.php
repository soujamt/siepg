<?php

namespace Tests\Feature\Reingreso;

use App\Http\Livewire\ModuloAdministrador\Estudiante\Index;
use App\Models\Admitido;
use App\Models\Matricula\MatriculaCurso;
use App\Models\Pago;
use App\Models\ProgramaProcesoGrupo;
use App\Services\Matricula\MatriculadosDelGrupo;
use App\Services\Reingreso\MatriculaReingreso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/** Posgrado cambia de grupo a un alumno desde Estudiantes. */
class CambioDeGrupoTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaReingreso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararReingreso();
    }

    public function test_pasa_al_grupo_nuevo_sin_tocar_sus_pagos(): void
    {
        $alumno = $this->alumno($this->actual, $this->grupoA);
        $companero = $this->alumno($this->actual, $this->grupoA);
        $pagos = $this->pagos($alumno);

        $pantalla = $this->pantalla($alumno)
            ->assertSee('Curso uno, Curso dos, Curso tres y Seminario de tesis I')
            ->assertSee('GRUPO A - ACTUAL')->assertSee('GRUPO B - CUPOS: 30')
            ->call('alerta_cambiar_grupo')->assertHasErrors('grupo')->assertSee('Elige el grupo nuevo.')
            ->set('grupo', $this->grupoB->id_programa_proceso_grupo)
            ->call('alerta_cambiar_grupo')->assertHasNoErrors()->assertDispatchedBrowserEvent('alertaConfirmacion')
            ->call('cambiar_grupo', $alumno->id_admitido);

        $this->assertAlerta($pantalla, 'alerta-estudiante', 'El grupo del estudiante se cambió correctamente. En el reporte ya sale en el GRUPO B.');
        $this->assertGrupos([$this->grupoB], $alumno);
        $this->assertGrupos([$this->grupoA], $companero);
        $this->assertSame([[$companero->id_admitido], [$alumno->id_admitido]], [$this->reporte($this->grupoA), $this->reporte($this->grupoB)]);
        $this->assertSame($pagos, $this->pagos($alumno));
    }

    public function test_con_notas_registradas_no_se_puede(): void
    {
        $alumno = $this->alumno($this->actual, $this->grupoA);
        MatriculaCurso::whereHas('matricula', fn ($query) => $query->where('id_admitido', $alumno->id_admitido))->first()->update(['nota_evaluacion_permanente' => 15]);

        $pantalla = $this->pantalla($alumno)->assertSee('Ya tiene notas registradas en el GRUPO A, por eso no se puede cambiar.')->assertDontSeeHtml('wire:click="alerta_cambiar_grupo"')
            ->set('grupo', $this->grupoB->id_programa_proceso_grupo)->call('cambiar_grupo', $alumno->id_admitido);

        $this->assertAlerta($pantalla, 'alerta-estudiante', 'Ya tiene notas registradas en el GRUPO A, por eso no se puede cambiar.');
        $this->assertGrupos([$this->grupoA], $alumno);
    }

    public function test_no_pasa_a_un_grupo_lleno_ni_de_otro_proceso(): void
    {
        $this->grupoB->update(['grupo_cantidad' => 1]);
        $this->alumno($this->actual, $this->grupoB);
        $alumno = $this->alumno($this->actual, $this->grupoA);
        $pantalla = $this->pantalla($alumno)->assertSee('GRUPO B - LLENO');

        foreach ([[$this->grupoB, 'El GRUPO B ya no tiene cupos.'], [$this->grupoA, 'El estudiante ya está en el GRUPO A.'], [$this->grupoDistancia, 'Elige un grupo de su proceso.']] as [$grupo, $mensaje]) {
            $pantalla->set('grupo', $grupo->id_programa_proceso_grupo)->call('cambiar_grupo', $alumno->id_admitido);
            $this->assertAlerta($pantalla, 'alerta-estudiante', $mensaje);
        }
        $this->assertGrupos([$this->grupoA], $alumno);
    }

    public function test_avisa_cuando_no_hay_a_donde_pasarlo(): void
    {
        $this->pantalla($this->alumno($this->aDistancia, $this->grupoDistancia))->assertSee('ADMISION 2098 - II solo tiene el GRUPO A. No hay otro grupo al que pasarlo.');
        $this->pantalla($this->retirar($this->alumno($this->actual, $this->grupoA)))->assertSee('Está retirado. Para cambiarlo de grupo, primero registra su reingreso.');
    }

    public function test_el_boton_sale_solo_a_quien_tiene_grupo(): void
    {
        $sinMatricula = $this->alumno($this->actual);
        $this->lista($sinMatricula)->assertDontSeeHtml('cargar_cambiar_grupo(');

        $matriculado = $this->alumno($this->actual, $this->grupoA);
        $this->lista($matriculado)->assertSeeHtml("cargar_cambiar_grupo($matriculado->id_admitido)");

        $this->reingresar($sinMatricula, $this->actual, $this->grupoA);
        $this->lista($sinMatricula)->assertSeeHtml("cargar_cambiar_grupo($sinMatricula->id_admitido)");
    }

    public function test_si_reingreso_y_no_se_matricula_cambia_el_grupo_asignado(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16, 14]);

        $pantalla = $this->pantalla($alumno)->assertSee('Los elegirá en su próxima matrícula')
            ->set('grupo', $this->grupoB->id_programa_proceso_grupo)->call('cambiar_grupo', $alumno->id_admitido);
        $this->assertAlerta($pantalla, 'alerta-estudiante', 'El grupo del estudiante se cambió correctamente. Se matriculará en el GRUPO B.');
        $this->assertEquals($this->grupoB->id_programa_proceso_grupo, MatriculaReingreso::de($alumno->fresh())->reingreso->id_programa_proceso_grupo);

        $matricula = $this->matricularReingresante($alumno);
        $this->assertEquals($this->grupoB->id_programa_proceso_grupo, $matricula->cursos->sole()->id_programa_proceso_grupo);

        // y ya matriculado también se puede, mientras no tenga notas
        $pantalla = $this->pantalla($alumno)->set('grupo', $this->grupoA->id_programa_proceso_grupo)->call('cambiar_grupo', $alumno->id_admitido);
        $this->assertAlerta($pantalla, 'alerta-estudiante', 'El grupo del estudiante se cambió correctamente. En el reporte ya sale en el GRUPO A.');
        $this->assertGrupos([$this->grupoA], $alumno);
        $this->assertSame([[$alumno->id_admitido], []], [$this->reporte($this->grupoA), $this->reporte($this->grupoB)]);
    }

    private function lista(Admitido $alumno)
    {
        return Livewire::actingAs($this->posgrado, 'usuario')->test(Index::class)
            ->set('procesoFiltro', $alumno->fresh()->programa_proceso->id_admision)
            ->set('search', $alumno->persona->numero_documento)
            ->assertSee($alumno->admitido_codigo);
    }

    private function pantalla(Admitido $alumno)
    {
        return $this->lista($alumno)->call('cargar_cambiar_grupo', $alumno->id_admitido);
    }

    /** Grupos de los cursos que está llevando. */
    private function assertGrupos(array $grupos, Admitido $alumno): void
    {
        $this->assertEquals(collect($grupos)->pluck('id_programa_proceso_grupo')->all(), MatriculaCurso::query()
            ->whereHas('matricula', fn ($query) => $query->where('id_admitido', $alumno->id_admitido))
            ->where('activo', 1)->distinct()->pluck('id_programa_proceso_grupo')->all());
    }

    private function reporte(ProgramaProcesoGrupo $grupo): array
    {
        return MatriculadosDelGrupo::lista($this->actual->id_programa_proceso, $grupo->id_programa_proceso_grupo, null)->pluck('id_admitido')->all();
    }

    private function pagos(Admitido $alumno): array
    {
        return Pago::where('pago_documento', $alumno->persona->numero_documento)->get()->toArray();
    }
}
