<?php

namespace Tests\Feature\Reingreso;

use App\Http\Livewire\ModuloAdministrador\GestionReingreso\Individual\Index;
use App\Models\Admitido;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\Reingreso;
use App\Models\Retiro;
use App\Services\Reingreso\MatriculaReingreso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/** Pantalla de Posgrado: registrar un reingreso y cambiar hasta cuándo puede matricularse el alumno. */
class RegistroReingresoTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaReingreso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararReingreso();
    }

    public function test_pasa_de_presencial_a_distancia_en_el_grupo_elegido(): void
    {
        $alumno = $this->retirar($this->alumno($this->actual));

        $pantalla = $this->pantalla($alumno, $this->aDistancia, $this->grupoDistancia)->call('siguiente_paso')
            ->assertSet('paso', 2)
            ->assertSee('No tiene cursos aprobados.')->assertSee('Llevará los 4 del ciclo I.')
            ->call('siguiente_paso')
            ->assertSet('paso', 3)
            ->assertSet('fecha_limite', now()->addDays(10)->toDateString())
            ->assertSee('GRUPO A de ADMISION 2098 - II')
            ->assertSee('S/. 150,00 hasta el ' . now()->addDays(3)->format('d/m/Y') . '. Después, extemporánea: S/. 200,00.')
            ->assertSee('S/. 1.800,00 por 16 créditos.')
            ->set('resolucion', 'RESOLUCION N° 001')
            ->call('guardar_reingreso');

        $this->assertAlerta($pantalla, 'alerta-basica', 'Reingreso registrado. El alumno ya puede pagar y matricularse hasta el ' . now()->addDays(10)->format('d/m/Y') . '.');
        $alumno->refresh();
        $this->assertEquals($this->aDistancia->id_programa_proceso, $alumno->id_programa_proceso);
        $this->assertEquals($this->actual->id_programa_proceso, $alumno->id_programa_proceso_antiguo);
        $this->assertEquals([1, 0], [$alumno->admitido_estado, $alumno->ingresante]);
        $this->assertEquals(0, Retiro::where('id_admitido', $alumno->id_admitido)->value('retiro_estado'));
        $this->assertEquals($this->grupoDistancia->id_programa_proceso_grupo, $this->ultimo($alumno)->id_programa_proceso_grupo);
        $this->assertSame(0, Matricula::where('id_admitido', $alumno->id_admitido)->count(), 'Sin notas no hay nada que convalidar.');
    }

    public function test_guarda_las_notas_y_avisa_lo_que_le_falta(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));
        [$uno, $dos, $tres, $cuatro] = $this->cursos($this->actual);

        $this->pantalla($alumno, $this->actual, $this->grupoB)->call('siguiente_paso')
            ->set("selects.$uno", ['nota' => '15', 'periodo' => '2097 - 1', 'fecha_nota' => '2025-08-29'])
            ->set("selects.$dos", ['nota' => '16'])
            ->set("selects.$tres", ['nota' => '13'])
            ->set("selects.$cuatro", ['nsp' => $cuatro, 'fecha_nota' => '2025-08-30'])
            ->assertSee('Aprobó 2 de 4 cursos del ciclo I.')->assertSee('Le faltan: Curso tres y Seminario de tesis I.')
            ->set("selects.$tres", ['nota' => '14'])
            ->assertSee('Aprobó 3 de 4 cursos del ciclo I.')->assertSee('Le falta: Seminario de tesis I.')
            ->call('siguiente_paso')
            ->assertSee('S/. 450,00 por 4 créditos.')->assertSee('Extemporánea, S/. 200,00.')
            ->set('resolucion', 'RESOLUCION N° 002')
            ->call('guardar_reingreso');

        $convalidada = Matricula::where('id_admitido', $alumno->id_admitido)->whereNull('id_pago')->sole();
        $notas = $convalidada->cursos->keyBy('id_curso_programa_plan');
        $this->assertEquals(0, $convalidada->ciclo, 'Le falta un curso del ciclo I: no tiene ningún ciclo completo.');
        $this->assertEquals([2, 2, 2, 3], [$notas[$uno]->estado, $notas[$dos]->estado, $notas[$tres]->estado, $notas[$cuatro]->estado]);
        $this->assertSame(['2097 - 1', '2098 - 1'], [$notas[$uno]->periodo, $notas[$dos]->periodo]);
        $this->assertStringStartsWith('2025-08-29', $notas[$uno]->fecha_ingreso_nota);
        $this->assertEquals([$this->grupoB->id_programa_proceso_grupo], $notas->pluck('id_programa_proceso_grupo')->unique()->values()->all());
        $this->assertSame(0, MatriculaCurso::whereHas('matricula', fn ($q) => $q->where('id_admitido', $alumno->id_admitido))->where('activo', 1)->count(), 'Sale de la lista de su docente anterior.');

        $reingreso = MatriculaReingreso::de(Admitido::find($alumno->id_admitido));
        $this->assertSame(MatriculaReingreso::PENDIENTE, $reingreso->estado());
        $this->assertEquals([$cuatro], $reingreso->faltantes()->pluck('id_curso_programa_plan')->all());
    }

    public function test_las_notas_se_guardan_sin_decimales(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));
        [$uno, $dos] = $this->cursos($this->actual);

        $this->pantalla($alumno, $this->actual, $this->grupoB)->call('siguiente_paso')
            ->set("selects.$uno", ['nota' => '13.5'])->set("selects.$dos", ['nota' => '13.4'])
            ->assertSee('Aprobó 1 de 4 cursos del ciclo I.')
            ->call('siguiente_paso')->set('resolucion', 'RESOLUCION N° 006')->call('guardar_reingreso');

        $notas = Matricula::where('id_admitido', $alumno->id_admitido)->whereNull('id_pago')->sole()->cursos->keyBy('id_curso_programa_plan');
        $this->assertEquals([14, 2], [$notas[$uno]->nota_promedio_final, $notas[$uno]->estado]);
        $this->assertEquals([13, 0], [$notas[$dos]->nota_promedio_final, $notas[$dos]->estado]);
    }

    public function test_avisa_lo_que_debe_de_antes_y_no_impide_el_reingreso(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));

        $this->pantalla($alumno, $this->actual, $this->grupoB)
            ->assertSee('Debe S/. 1.800,00 de enseñanza del ciclo I.')
            ->assertSee('Para reingresar no debe tener pagos pendientes: pídele que lo pague antes de registrar su reingreso.')
            ->call('siguiente_paso')->call('siguiente_paso')->set('resolucion', 'RESOLUCION N° 007')->call('guardar_reingreso');
        $this->assertEquals([1, $this->actual->id_programa_proceso], [$alumno->fresh()->admitido_estado, $alumno->fresh()->id_programa_proceso]);

        // el que nunca se matriculó no debe enseñanza
        $this->pantalla($this->retirar($this->alumno($this->actual)), $this->actual, $this->grupoA)
            ->assertViewHas('aviso_deuda', fn ($aviso) => $aviso === null);
    }

    public function test_si_no_le_falta_nada_no_pide_fecha(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));
        $pantalla = $this->pantalla($alumno, $this->actual, $this->grupoA)->call('siguiente_paso');
        foreach ($this->cursos($this->actual) as $curso) {
            $pantalla->set("selects.$curso", ['nota' => '15']);
        }
        $pantalla->assertSee('Aprobó los 4 cursos del ciclo I.')->assertSee('No le falta nada. Se matricula cuando abras el ciclo II, como siempre.')
            ->call('siguiente_paso')
            ->assertSee('No le falta nada del ciclo I.')->assertDontSeeHtml('id="fecha_limite"')
            ->set('resolucion', 'RESOLUCION N° 003')
            ->call('guardar_reingreso');

        $this->assertAlerta($pantalla, 'alerta-basica', 'Reingreso registrado. No le falta nada del ciclo I.');
        $this->assertNull($this->ultimo($alumno)->reingreso_fecha_limite);
        $this->assertEquals(1, Matricula::where('id_admitido', $alumno->id_admitido)->whereNull('id_pago')->sole()->ciclo);
        $this->assertSame(2, MatriculaReingreso::de($alumno->fresh())->siguienteCiclo());
    }

    public function test_la_fecha_es_obligatoria_y_no_puede_haber_pasado(): void
    {
        $alumno = $this->retirar($this->alumno($this->actual));
        $pantalla = $this->pantalla($alumno, $this->actual, $this->grupoA)->call('siguiente_paso')->call('siguiente_paso')->set('resolucion', 'RESOLUCION N° 004');

        $pantalla->set('fecha_limite', '')->call('guardar_reingreso')->assertHasErrors(['fecha_limite' => 'required'])->assertSee('Elige hasta cuándo puede matricularse.');
        $pantalla->set('fecha_limite', now()->subDay()->toDateString())->call('guardar_reingreso')->assertHasErrors('fecha_limite')->assertSee('La fecha no puede ser anterior a hoy.');
        $this->assertEquals(2, $alumno->fresh()->admitido_estado);

        $pantalla->set('fecha_limite', now()->addDays(3)->toDateString())->call('guardar_reingreso')->assertHasNoErrors();
        $this->assertSame(now()->addDays(3)->toDateString(), $this->ultimo($alumno)->reingreso_fecha_limite);
    }

    public function test_no_deja_registrar_en_un_grupo_lleno(): void
    {
        $this->grupoA->update(['grupo_cantidad' => 1]);
        $this->alumno($this->actual, $this->grupoA);
        $alumno = $this->retirar($this->alumno($this->actual));

        $pantalla = $this->pantalla($alumno, $this->actual, $this->grupoA)->assertSee('GRUPO A - LLENO')->assertSee('GRUPO B - CUPOS: 30')
            ->call('siguiente_paso')->call('siguiente_paso')->set('resolucion', 'RESOLUCION N° 005')->call('guardar_reingreso');

        $this->assertAlerta($pantalla, 'alerta-basica', 'El GRUPO A ya no tiene cupos.');
        $this->assertEquals(2, $alumno->fresh()->admitido_estado);
        $this->assertNull($this->ultimo($alumno));
    }

    public function test_pide_la_nota_si_solo_se_escribio_el_periodo_o_la_fecha(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));
        [$uno, $dos] = $this->cursos($this->actual);
        $pantalla = $this->pantalla($alumno, $this->actual, $this->grupoA)->call('siguiente_paso');

        $pantalla->set("selects.$uno", ['nota' => '', 'periodo' => '2097 - 1'])->call('siguiente_paso')->assertSet('paso', 2);
        $this->assertAlerta($pantalla, 'alerta-basica', 'Escribe la nota de Curso uno o marca NSP.');

        $pantalla->set("selects.$uno", ['nota' => ''])->set("selects.$dos", ['nsp' => $dos])->call('siguiente_paso')->assertSet('paso', 2);
        $this->assertAlerta($pantalla, 'alerta-basica', 'Debe ingresar la fecha de la nota de NSP, para continuar con el proceso de reingreso.');

        // una nota que se escribió y se borró no se guarda como desaprobado
        $pantalla->call('eliminar_curso', $dos)->call('siguiente_paso')->assertSet('paso', 3)->set('resolucion', 'RESOLUCION N° 006')->call('guardar_reingreso');
        $this->assertSame(0, Matricula::where('id_admitido', $alumno->id_admitido)->whereNull('id_pago')->count());
    }

    public function test_al_cambiar_de_proceso_se_vuelve_a_elegir_el_grupo_y_las_notas(): void
    {
        $alumno = $this->retirar($this->alumno($this->anterior, $this->grupoAnterior));
        [$uno] = $this->cursos($this->actual);

        $this->pantalla($alumno, $this->actual, $this->grupoA)->call('siguiente_paso')->set("selects.$uno", ['nota' => '15'])->call('atras_paso')
            ->set('proceso', $this->aDistancia->id_programa_proceso)
            ->assertSet('grupo', null)->assertSet('selects', [])
            ->call('siguiente_paso')->assertHasErrors(['grupo' => 'required']);
    }

    public function test_solo_ofrece_procesos_del_mismo_programa(): void
    {
        $alumno = $this->retirar($this->alumno($this->actual));

        $procesos = $this->pantalla($alumno, $this->actual, $this->grupoA)->viewData('procesos');

        $this->assertEqualsCanonicalizing(
            [$this->anterior->id_programa_proceso, $this->actual->id_programa_proceso, $this->aDistancia->id_programa_proceso],
            $procesos->pluck('id_programa_proceso')->all()
        );
    }

    public function test_si_vuelve_al_mismo_proceso_sigue_con_los_cursos_que_llevaba(): void
    {
        $alumno = $this->alumno($this->actual, $this->grupoA);
        [$uno, $dos] = $this->cursos($this->actual);
        $this->retirar($alumno);

        $pantalla = $this->pantalla($alumno, $this->actual, $this->grupoB)->call('siguiente_paso')
            ->set("selects.$uno", ['nota' => '15'])
            ->assertSee('Aprobó 1 de 4 cursos del ciclo I.')->assertSee('Los otros 3 ya los está llevando.')
            ->set("selects.$dos", ['nota' => '10'])
            ->assertSee('Le falta: Curso dos. Los otros 2 ya los está llevando.')
            ->call('siguiente_paso')->set('resolucion', 'RESOLUCION N° 007')->call('guardar_reingreso');
        $this->assertAlerta($pantalla, 'alerta-basica', 'Reingreso registrado. El alumno ya puede pagar y matricularse hasta el ' . now()->addDays(10)->format('d/m/Y') . '.');

        $activos = MatriculaCurso::whereHas('matricula', fn ($q) => $q->where('id_admitido', $alumno->id_admitido))->where('activo', 1)->get();
        $this->assertCount(2, $activos);
        $this->assertEquals([$this->grupoB->id_programa_proceso_grupo], $activos->pluck('id_programa_proceso_grupo')->unique()->values()->all());
    }

    public function test_la_lista_muestra_el_estado_y_deja_cambiar_la_fecha(): void
    {
        $alumno = $this->alumno($this->actual);
        $reingreso = $this->reingresar($alumno, $this->actual, $this->grupoA, [15]);
        $lista = Livewire::actingAs($this->posgrado, 'usuario')->test(Index::class)->set('search', $reingreso->reingreso_codigo);

        $lista->assertSee('Pendiente')->assertSee('Hasta el ' . now()->addDays(10)->format('d/m/Y'))->assertSeeHtml("abrirModalFecha($reingreso->id_reingreso)");

        $reingreso->update(['reingreso_fecha_limite' => now()->subDays(2)->toDateString()]);
        $lista->call('$refresh')->assertSee('Venció')->assertSee('El ' . now()->subDays(2)->format('d/m/Y'));

        $lista->call('abrirModalFecha', $reingreso->id_reingreso)
            ->assertSet('fecha_limite', now()->addDays(10)->toDateString())
            ->set('fecha_limite', now()->subDay()->toDateString())->call('guardarFecha')->assertHasErrors('fecha_limite')
            ->set('fecha_limite', now()->addMonth()->toDateString())->call('guardarFecha')->assertHasNoErrors()
            ->assertSee('Hasta el ' . now()->addMonth()->format('d/m/Y'));
        $this->assertAlerta($lista, 'alerta-basica', 'La fecha se cambió correctamente.');
        $this->assertSame(now()->addMonth()->toDateString(), $reingreso->fresh()->reingreso_fecha_limite);
    }

    public function test_los_reingresos_anteriores_siguen_como_estaban(): void
    {
        $alumno = $this->alumno($this->actual);
        $reingreso = $this->reingresar($alumno, $this->actual, $this->grupoA, [15]);
        $reingreso->update(['id_programa_proceso_grupo' => null, 'reingreso_fecha_limite' => null]);

        $this->assertNull(MatriculaReingreso::de($alumno->fresh()));
        Livewire::actingAs($this->posgrado, 'usuario')->test(Index::class)->set('search', $reingreso->reingreso_codigo)
            ->assertSee($alumno->admitido_codigo)->assertDontSeeHtml('abrirModalFecha(');
    }

    /** Formulario con el primer paso lleno. */
    private function pantalla(Admitido $alumno, $proceso, $grupo)
    {
        return Livewire::actingAs($this->posgrado, 'usuario')->test(Index::class)
            ->call('modo')
            ->set('estudiante', $alumno->id_admitido)
            ->set('plan', $proceso->programa_plan->id_plan)
            ->set('proceso', $proceso->id_programa_proceso)
            ->set('grupo', $grupo->id_programa_proceso_grupo);
    }

    private function ultimo(Admitido $alumno): ?Reingreso
    {
        return Reingreso::where('id_admitido', $alumno->id_admitido)->orderBy('id_reingreso', 'desc')->first();
    }
}
