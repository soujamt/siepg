<?php

namespace Tests\Feature\Reingreso;

use App\Http\Livewire\ModuloCoordinador\ReportePagos\Matriculados;
use App\Models\ProgramaProceso;
use App\Models\ProgramaProcesoGrupo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

/** Reporte de pagos del director de unidad: cada alumno una sola vez y con lo que de verdad debe. */
class ReporteDirectorTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaReingreso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararReingreso();
    }

    public function test_el_reingresante_sale_una_sola_vez_y_con_su_costo(): void
    {
        $regular = $this->alumno($this->actual, $this->grupoB);
        $reingresante = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($reingresante, $this->actual, $this->grupoB, [15, 16, 14]);

        // mientras no se matricula no aparece, ni con S/ 0,00
        $this->assertReporte([$regular], $this->actual, $this->grupoB);

        $this->matricularReingresante($reingresante);
        $this->assertReporte([$regular, $reingresante], $this->actual, $this->grupoB)
            ->assertSeeInOrder([$regular->admitido_codigo, 'S/. 1.800,00', 'S/. 0,00', 'S/. 1.800,00', $reingresante->admitido_codigo, 'S/. 450,00', 'S/. 0,00', 'S/. 450,00']);

        // no sale en otro grupo ni en el proceso del que vino
        $this->assertReporte([], $this->actual, $this->grupoA);
        $this->assertReporte([], $this->anterior, $this->grupoAnterior);
    }

    public function test_junta_a_todos_los_del_ciclo_uno(): void
    {
        $gestion = $this->abrirCiclo(1);
        $ingresante = $this->alumno($this->actual, $this->grupoA);
        $porGestion = $this->alumno($this->actual);
        $this->matricular($porGestion, $this->grupoA, 1, $gestion->id_matricula_gestion);

        // volvió a su mismo proceso a repetir un curso: tiene dos matrículas del ciclo I y sale con la última
        $repite = $this->alumno($this->actual, $this->grupoA);
        $this->reingresar($repite, $this->actual, $this->grupoA, [15, 16, 14, 8]);
        $ultima = $this->matricularReingresante($repite);

        $reporte = $this->assertReporte([$ingresante, $porGestion, $repite], $this->actual, $this->grupoA);
        $this->assertEquals($gestion->id_matricula_gestion, $reporte->get('gestionMatricula'));
        $this->assertEquals($ultima->id_matricula, $reporte->get('matriculados')->firstWhere('id_admitido', $repite->id_admitido)->id_matricula);
    }

    public function test_no_mezcla_los_ciclos(): void
    {
        $gestion = $this->abrirCiclo(2);
        $alumno = $this->alumno($this->actual, $this->grupoA);
        $soloCicloUno = $this->alumno($this->actual, $this->grupoA);
        $cicloDos = $this->matricular($alumno, $this->grupoA, 2, $gestion->id_matricula_gestion);

        $reporte = $this->assertReporte([$alumno], $this->actual, $this->grupoA)->assertSee('S/. 900,00');
        $this->assertEquals($cicloDos->id_matricula, $reporte->get('matriculados')->sole()->id_matricula);

        $reporte->set('gestionMatricula', '0');
        $this->assertEquals([$alumno->id_admitido, $soloCicloUno->id_admitido], $reporte->get('matriculados')->pluck('id_admitido')->all());
    }

    public function test_el_buscador_filtra_en_el_ciclo_uno(): void
    {
        $uno = $this->alumno($this->actual, $this->grupoA);
        $dos = $this->alumno($this->actual, $this->grupoA);

        $reporte = $this->assertReporte([$uno, $dos], $this->actual, $this->grupoA);
        foreach ([$dos->admitido_codigo, $dos->persona->numero_documento, $dos->persona->nombre_completo] as $texto) {
            $reporte->set('search', $texto)->assertSee($dos->admitido_codigo)->assertDontSee($uno->admitido_codigo);
        }
        $reporte->set('search', 'nadie con este nombre')->assertSee('No se encontraron resultados');
    }

    /** La pantalla y el PDF muestran a los mismos alumnos. */
    private function assertReporte(array $alumnos, ProgramaProceso $proceso, ProgramaProcesoGrupo $grupo)
    {
        $esperados = collect($alumnos)->pluck('id_admitido')->all();
        $pantalla = Livewire::actingAs($this->posgrado, 'usuario')->test(Matriculados::class, ['id_programa_proceso' => $proceso->id_programa_proceso, 'id_grupo' => $grupo->id_programa_proceso_grupo]);
        $this->assertEquals($esperados, $pantalla->get('matriculados')->pluck('id_admitido')->all());

        View::composer('modulo-coordinador.reporte-pagos.reporte_pagos_pdf', function ($vista) use (&$pdf) {
            $pdf = $vista->getData()['matriculados']->pluck('id_admitido')->all();
        });
        $this->withoutMiddleware()->get(route('coordinador.reporte-pagos-pdf', [$proceso->id_programa_proceso, $grupo->id_programa_proceso_grupo, $pantalla->get('gestionMatricula') ?: 0]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertEquals($esperados, $pdf);

        return $pantalla;
    }
}
