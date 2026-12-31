<?php

namespace Tests\Feature\Reingreso;

use App\Http\Livewire\ModuloAdministrador\GestionReingreso\Individual\Index as Reingresos;
use App\Http\Livewire\ModuloPlataforma\EstadoCuenta\Index as EstadoCuenta;
use App\Http\Livewire\ModuloPlataforma\Matriculas\Index as Matriculas;
use App\Http\Livewire\ModuloPlataforma\Pagos\Index as Pagos;
use App\Http\Livewire\ModuloPlataforma\Perfil\Index as Perfil;
use App\Models\Admitido;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\Matricula\PreMatriculaCurso;
use App\Models\Mensualidad;
use App\Models\Pago;
use App\Services\Reingreso\MatriculaReingreso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

/** El alumno que reingresó paga y se matricula solo, únicamente en lo que le falta del ciclo I. */
class MatriculaReingresoTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaReingreso;

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararReingreso();

        // los vouchers se guardan con rutas relativas a public
        $this->carpeta = getcwd();
        Storage::fake('files_publico');
        chdir(Storage::disk('files_publico')->path(''));
    }

    protected function tearDown(): void
    {
        chdir($this->carpeta);
        parent::tearDown();
    }

    public function test_paga_y_se_matricula_solo_en_lo_que_le_falta(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $this->reingresar($alumno, $this->actual, $this->grupoB, [15, 16, 14]);
        $hasta = now()->addDays(10)->format('d/m/Y');
        $this->assertDeuda(0, 0, $alumno);

        // registra su pago: solo puede elegir el concepto que le toca
        $pagos = $this->entrar($alumno, Pagos::class)
            ->assertSee("Puedes matricularte en el ciclo I hasta el $hasta.")
            ->assertSee('Te falta 1 curso: Seminario de tesis I. Primero registra tu pago de matrícula: S/. 200,00.');
        $this->assertConceptos([5], $pagos);
        $this->registrarPago($pagos, 5, 200);
        $this->assertAlerta($pagos, 'alerta_pago_plataforma', 'Tu pago se registró. Contabilidad lo va a revisar.');
        $pagos->assertSee('Tu pago de matrícula está en revisión.');
        $this->assertConceptos([], $pagos);

        // mientras no lo validen no puede matricularse
        $pago = Pago::where('pago_documento', $alumno->persona->numero_documento)->orderBy('id_pago', 'desc')->first();
        $this->entrar($alumno, Matriculas::class)->assertSee('Tu pago de matrícula está en revisión.')->assertViewHas('pagos', fn ($pagos) => $pagos->isEmpty());

        $pago->update(['pago_verificacion' => 2]);
        $this->entrar($alumno, Pagos::class)->assertSee('Tu pago ya está validado.')->assertSee("matricúlate hasta el $hasta");

        // la ventana ya trae marcado su pago y solo el curso que le falta
        $tesis = $this->cursos($this->actual)[3];
        $matriculas = $this->entrar($alumno, Matriculas::class)
            ->assertSee('Te falta 1 curso: Seminario de tesis I.')
            ->assertDontSee('Recuerde que solo puede generar su matricula') // no se le pide pagar antes su enseñanza anterior
            ->call('abrir_modal')
            ->assertSet('check_pago', [(string) $pago->id_pago])
            ->assertSet('check_cursos', [(string) $tesis])
            ->assertSet('creditosSeleccionados', 4)
            ->assertSeeHtml('value="GRUPO B" disabled')
            ->assertViewHas('cursos_a_matricular', fn ($cursos) => $cursos->pluck('id_curso_programa_plan')->all() == [$tesis])
            ->call('alerta_generar_matricula')->assertDispatchedBrowserEvent('alerta_generar_matricula_2')
            ->call('generar_matricula');
        $this->assertAlerta($matriculas, 'alerta_generar_matricula', 'Se ha generado su matrícula correctamente');
        $matriculas->assertSee('Recuerde que solo puede generar su matricula');

        $matricula = Matricula::where('id_admitido', $alumno->id_admitido)->orderBy('id_matricula', 'desc')->first();
        $curso = $matricula->cursos->sole();
        $this->assertEquals([1, null, $pago->id_pago], [$matricula->ciclo, $matricula->id_matricula_gestion, $matricula->id_pago]);
        $this->assertEquals([$tesis, $this->grupoB->id_programa_proceso_grupo, '2098 - 1', 1], [$curso->id_curso_programa_plan, $curso->id_programa_proceso_grupo, $curso->periodo, $curso->es_acta_reingreso]);
        $this->assertEquals([1, 1], [$curso->fresh()->estado, $curso->fresh()->activo]);
        $this->assertEquals(2, $pago->fresh()->pago_estado);

        // ahora sí debe la enseñanza, solo de ese curso, y ve su matrícula anterior y la nueva, no la convalidada
        $this->assertDeuda(450, 0, $alumno);
        $this->assertSame(['2097 - 1', '2098 - 1'], $this->periodos($this->entrar($alumno, Matriculas::class)));
        $pagos = $this->entrar($alumno, Pagos::class)->assertSee('Ya estás matriculado en lo que te faltaba del ciclo I.')->assertSee('Tu costo por enseñanza es S/. 450,00.');
        $this->assertConceptos([7], $pagos);

        $this->registrarPago($pagos, 7, 450);
        $this->assertDeuda(450, 0, $alumno); // se descuenta cuando Contabilidad lo valida
        Pago::where('pago_documento', $alumno->persona->numero_documento)->where('id_concepto_pago', 7)->update(['pago_verificacion' => 2]);
        $this->assertDeuda(450, 450, $alumno);
        $this->entrar($alumno, Pagos::class)->assertDontSee('Ya estás matriculado en lo que te faltaba del ciclo I.');
        $this->entrar($alumno, EstadoCuenta::class)->assertSee('Es la enseñanza de los 4 créditos que llevas en el ciclo I.');
    }

    public function test_quien_pasa_a_distancia_lleva_todo_el_ciclo_uno_con_matricula_normal(): void
    {
        $alumno = $this->alumno($this->actual);
        $this->reingresar($alumno, $this->aDistancia, $this->grupoDistancia);

        $pagos = $this->entrar($alumno, Pagos::class)
            ->assertSee('Te faltan 4 cursos: Curso uno, Curso dos, Curso tres y Seminario de tesis I. Primero registra tu pago de matrícula: S/. 150,00.');
        $this->assertConceptos([3], $pagos);
        $this->registrarPago($pagos, 3, 150);
        Pago::where('pago_documento', $alumno->persona->numero_documento)->update(['pago_verificacion' => 2]);

        $matriculas = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->call('generar_matricula');
        $this->assertAlerta($matriculas, 'alerta_generar_matricula', 'Se ha generado su matrícula correctamente');
        $this->assertSame(['2098 - 2'], $this->periodos($this->entrar($alumno, Matriculas::class)));
        $this->assertDeuda(1800, 0, $alumno);
    }

    public function test_siempre_es_un_pago_nuevo(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $antiguo = $this->pago($alumno, 5, 200, 2);
        Pago::whereKey($antiguo->id_pago)->update(['created_at' => now()->subMonths(8)]);
        $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16, 14]);

        $this->entrar($alumno, Pagos::class)->assertSee('Primero registra tu pago de matrícula');
        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->assertSet('check_pago', [])
            ->set('check_pago', [(string) $antiguo->id_pago])->call('generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Debe seleccionar un pago para generar la matrícula');

        // ni uno nuevo con la fecha de cuando se matriculó la primera vez
        $pagos = $this->entrar($alumno, Pagos::class);
        $this->registrarPago($pagos, 3, 150, now()->subMonths(8)->toDateString(), false);
        $this->assertAlerta($pagos, 'alerta_pago_plataforma', 'Revisa la fecha de pago: tu matrícula va con un pago nuevo.');
    }

    public function test_vencido_el_plazo_no_puede_pagar_ni_matricularse_hasta_que_lo_amplien(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $reingreso = $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16, 14]);
        $reingreso->update(['reingreso_fecha_limite' => now()->subDay()->toDateString()]);
        $vencio = 'Tu plazo para matricularte venció el ' . now()->subDay()->format('d/m/Y') . '.';

        $pagos = $this->entrar($alumno, Pagos::class)->assertSee($vencio)->assertSee('Comunícate con la Escuela de Posgrado para ampliarlo.');
        $this->assertConceptos([], $pagos);
        $this->registrarPago($pagos, 5, 200, null, false);
        $this->assertAlerta($pagos, 'alerta_pago_plataforma', 'Tu plazo para matricularte ya venció.');

        $this->pago($alumno, 5, 200, 2);
        $pantalla = $this->entrar($alumno, Matriculas::class)->assertSee($vencio)->call('abrir_modal');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', $vencio);
        $pantalla->call('generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', $vencio);

        $reingreso->update(['reingreso_fecha_limite' => now()->toDateString()]);
        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->call('generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Se ha generado su matrícula correctamente');
    }

    public function test_un_pago_observado_se_corrige_y_no_bloquea(): void
    {
        $alumno = $this->alumno($this->actual);
        $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16, 14]);
        $pago = $this->pago($alumno, 5, 200, 0);

        $pagos = $this->entrar($alumno, Pagos::class)->assertSee('Tu pago de matrícula fue observado.');
        $this->assertConceptos([5], $pagos);
        $pagos->call('cargar_pago', $pago->id_pago)->set('monto_operacion', 200)->call('alerta_guardar_pago')->call('guardar_pago');

        $this->assertEquals([1, 1], [$pago->fresh()->pago_verificacion, $pago->fresh()->pago_estado]);
        $this->entrar($alumno, Pagos::class)->assertSee('Tu pago de matrícula está en revisión.');
    }

    public function test_puede_llevar_menos_cursos_pero_no_ninguno(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16]);
        [, , $tres, $cuatro] = $this->cursos($this->actual);
        $this->pago($alumno, 5, 200, 2);

        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->assertSet('check_cursos', [(string) $tres, (string) $cuatro])
            ->set('check_cursos', [])->call('alerta_generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Debe seleccionar un curso para generar la matrícula');

        $pantalla->set('check_cursos', [(string) $cuatro])->call('alerta_generar_matricula')->call('generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Se ha generado su matrícula correctamente');
        $this->assertDeuda(450, 0, $alumno);

        // ya se matriculó: no vuelve a entrar al ciclo I
        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Ya estás matriculado en lo que te faltaba del ciclo I.');

        // el que no marcó le sale en el ciclo II, como a todos; el seminario II no, porque todavía está llevando el I
        $this->pagarEnsenanza($alumno);
        $this->abrirCiclo(2);
        $this->assertOfrecidos([$tres, $this->cursos($this->actual, 2)[0]], $alumno);
    }

    public function test_dos_clics_generan_una_sola_matricula(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($alumno, $this->actual, $this->grupoA, [15, 16, 14]);
        $this->pago($alumno, 5, 200, 2);

        $primera = $this->entrar($alumno, Matriculas::class)->call('abrir_modal');
        $segunda = $this->entrar($alumno, Matriculas::class)->call('abrir_modal');
        $primera->call('generar_matricula');
        $segunda->call('generar_matricula');

        $this->assertAlerta($segunda, 'alerta_generar_matricula', 'Ya estás matriculado en lo que te faltaba del ciclo I.');
        $this->assertSame(2, Matricula::where('id_admitido', $alumno->id_admitido)->whereNotNull('id_pago')->count(), 'La del proceso anterior y la nueva.');
    }

    public function test_lo_que_debia_de_antes_sigue_en_su_estado_de_cuenta(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno, 450);
        $this->reingresar($alumno, $this->actual, $this->grupoB, [15, 16, 14]);

        // aunque le reconozcan cursos, lo que no pagó lo sigue debiendo
        $this->entrar($alumno, EstadoCuenta::class)
            ->assertViewHas('monto_total', 1800)->assertViewHas('monto_pagado', 450)->assertViewHas('deuda', 1350)
            ->assertSee('Debes S/. 1.350,00 de antes de tu reingreso.')
            ->assertSee('Es de la enseñanza del ciclo I. Comunícate con la Escuela de Posgrado para pagarlo.')
            ->assertSee('Pago por enseñanza 001')
            ->assertDontSee('debes nada');

        // no le impide matricularse, y se suma a lo que lleva ahora
        $this->pago($alumno, 5, 200, 2);
        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->call('generar_matricula');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'Se ha generado su matrícula correctamente');
        $this->entrar($alumno, EstadoCuenta::class)
            ->assertViewHas('monto_total', 2250)->assertViewHas('monto_pagado', 450)->assertViewHas('deuda', 1800)
            ->assertSee('Debes S/. 1.350,00 de antes de tu reingreso.')
            ->assertSee('Lo demás es la enseñanza de los 4 créditos que llevas en el ciclo I.');

        // al pagar lo de ahora le queda solo lo de antes
        $this->pagarEnsenanza($alumno);
        $this->entrar($alumno, EstadoCuenta::class)->assertViewHas('deuda', 1350)->assertSee('Debes S/. 1.350,00 de antes de tu reingreso.');
    }

    public function test_un_retirado_puede_pagar_lo_que_debe_antes_de_reingresar(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $cicloDos = $this->matricular($alumno, $this->grupoAnterior, 2);
        $alumno = $this->retirar($alumno);

        // al elegirlo, Posgrado ve lo que debe
        $formulario = Livewire::actingAs($this->posgrado, 'usuario')->test(Reingresos::class)->call('modo')->set('estudiante', $alumno->id_admitido)
            ->assertSee('Debe S/. 900,00 de enseñanza del ciclo II.')->assertDontSee('Ya registró');

        // el alumno lo paga en la plataforma, aunque esté retirado
        $pagos = $this->entrar($alumno, Pagos::class);
        $this->registrarPago($pagos, 7, 900);
        $pago = Pago::where('pago_documento', $alumno->persona->numero_documento)->orderBy('id_pago', 'desc')->first();
        $this->assertEquals($cicloDos->id_matricula, Mensualidad::where('id_pago', $pago->id_pago)->sole()->id_matricula);
        Livewire::actingAs($this->posgrado, 'usuario');
        $formulario->call('$refresh')->assertSee('Debe S/. 900,00 de enseñanza del ciclo II.')->assertSee('Ya registró S/. 900,00, que Contabilidad todavía no valida.');

        // cuando Contabilidad lo valida, ya no debe nada
        $pago->update(['pago_verificacion' => 2]);
        $formulario->call('$refresh')->assertViewHas('aviso_deuda', fn ($aviso) => $aviso === null)->assertDontSee('de enseñanza del ciclo');
    }

    public function test_si_ya_aprobo_todo_espera_el_ciclo_dos_sin_deuda(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $this->reingresar($alumno, $this->actual, $this->grupoB, [15, 16, 14, 17]);

        $this->assertDeuda(0, 0, $alumno);
        $this->entrar($alumno, EstadoCuenta::class)->assertSee('No debes nada: los cursos que ya aprobaste no se cobran de nuevo.');
        $pagos = $this->entrar($alumno, Pagos::class)->assertSee('La matrícula se habilita cuando Posgrado abra el ciclo II.');
        $this->assertConceptos([], $pagos);
        $pantalla = $this->entrar($alumno, Matriculas::class)->call('abrir_modal');
        $this->assertAlerta($pantalla, 'alerta_generar_matricula', 'No existe una matrícula activa en estos momentos.');

        // cuando abre el ciclo II se matricula como todos, en el grupo que le asignó Posgrado
        $gestion = $this->abrirCiclo(2);
        $pago = $this->pago($alumno, 3, 150, 2);
        $this->entrar($alumno, Pagos::class)->assertDontSee('La matrícula se habilita cuando Posgrado abra el ciclo II.');
        [$cicloDos] = $this->cursos($this->actual, 2);
        $pantalla = $this->entrar($alumno, Matriculas::class)->assertSet('id_ciclo', 2)->call('abrir_modal')
            ->set('check_pago', [(string) $pago->id_pago])->set('check_cursos', [(string) $cicloDos])
            ->call('alerta_generar_matricula')->assertHasNoErrors()->call('generar_matricula');

        $matricula = Matricula::where('id_admitido', $alumno->id_admitido)->orderBy('id_matricula', 'desc')->first();
        $this->assertEquals([2, $gestion->id_matricula_gestion], [$matricula->ciclo, $matricula->id_matricula_gestion]);
        $this->assertEquals([$cicloDos, $this->grupoB->id_programa_proceso_grupo, '2098 - 2'], [$matricula->cursos->sole()->id_curso_programa_plan, $matricula->cursos->sole()->id_programa_proceso_grupo, $matricula->cursos->sole()->periodo]);
        $this->assertDeuda(450, 0, $alumno);
    }

    public function test_con_el_ciclo_dos_a_medias_solo_lleva_lo_que_no_aprobo(): void
    {
        [$curso, $seminario] = $this->cursos($this->actual, 2);
        $gestion = $this->abrirCiclo(2);

        // el seminario pide el anterior: con ese aprobado, lleva los dos cursos
        $sinSeminario = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($sinSeminario, $this->actual, $this->grupoB, [15, 16, 14, 17]);
        $this->assertOfrecidos([$curso, $seminario], $sinSeminario);

        // si ya aprobó el seminario no se le vuelve a ofrecer, ni aunque lo tuviera en su lista de antes
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $this->reingresar($alumno, $this->actual, $this->grupoB, [15, 16, 14, 17, null, 15]);
        $this->assertOfrecidos([$curso], $alumno);
        $this->ofrecerAntes($alumno, $seminario);
        $this->assertOfrecidos([$curso], $alumno);

        // se matricula solo en el que le falta, y solo ese se le cobra
        $this->matricularse($alumno, [$curso]);
        $matricula = Matricula::where('id_matricula_gestion', $gestion->id_matricula_gestion)->sole();
        $this->assertEquals([$alumno->id_admitido, 2, [$curso]], [$matricula->id_admitido, $matricula->ciclo, $matricula->cursos->pluck('id_curso_programa_plan')->all()]);
        $this->assertDeuda(450, 0, $alumno);
    }

    public function test_lo_que_dejo_sin_nota_en_su_proceso_anterior_lo_lleva_de_nuevo(): void
    {
        // se retiró a mitad del ciclo II y vuelve a otro proceso del mismo plan
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->pagarEnsenanza($alumno);
        $this->matricular($alumno, $this->grupoAnterior, 2);
        $this->pagarEnsenanza($alumno);
        foreach ($this->cursos($this->anterior, 2) as $curso) {
            $this->ofrecerAntes($alumno, $curso, 0);
        }
        $this->reingresar($alumno, $this->actual, $this->grupoB, [15, 16, 14, 17]);
        $gestion = $this->abrirCiclo(2);

        $cursos = $this->cursos($this->actual, 2);
        $this->assertOfrecidos($cursos, $alumno);

        $this->matricularse($alumno, $cursos);
        $matricula = Matricula::where('id_matricula_gestion', $gestion->id_matricula_gestion)->sole();
        $this->assertEquals([$cursos, [$this->grupoB->id_programa_proceso_grupo]], [$matricula->cursos->pluck('id_curso_programa_plan')->all(), $matricula->cursos->pluck('id_programa_proceso_grupo')->unique()->all()]);
        $this->assertDeuda(900, 0, $alumno);
    }

    public function test_al_pasar_a_distancia_lleva_los_cursos_de_su_plan_nuevo(): void
    {
        // en presencial aprobó los ciclos I y II, y tenía ofrecida una lista que no llegó a llevar
        $alumno = $this->alumno($this->actual, $this->grupoA);
        $cicloDos = $this->matricular($alumno, $this->grupoA, 2);
        MatriculaCurso::whereHas('matricula', fn ($query) => $query->where('id_admitido', $alumno->id_admitido))->update(['estado' => 2, 'nota_promedio_final' => 15, 'activo' => 0]);
        $cicloDos->cursos->each(fn ($curso) => $this->ofrecerAntes($alumno, $curso->id_curso_programa_plan));

        // del ciclo II, Posgrado solo le reconoce el seminario: el otro curso lo tiene que llevar
        $this->reingresar($alumno, $this->aDistancia, $this->grupoDistancia, [15, 16, 14, 17, null, 15]);
        $this->abrirCiclo(2, $this->aDistancia);

        $this->assertOfrecidos([$this->cursos($this->aDistancia, 2)[0]], $alumno);
    }

    public function test_cada_ficha_sale_con_el_proceso_en_que_se_matriculo(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($alumno, $this->aDistancia, $this->grupoDistancia, [15, 16, 14]);
        $this->matricularReingresante($alumno);
        [$antes, $ahora] = Matricula::where('id_admitido', $alumno->id_admitido)->whereNotNull('id_pago')->orderBy('id_matricula')->get();

        Mail::fake();
        $fichas = [];
        View::composer('modulo-plataforma.matriculas.ficha-matricula', function ($ficha) use (&$fichas) {
            $fichas[] = [$ficha->admision, $ficha->modalidad, $ficha->grupo];
        });

        // la que se descarga y la que se envía al correo
        foreach ([$antes, $ahora] as $matricula) {
            $this->actingAs($this->usuario($alumno), 'plataforma')->get(route('plataforma.matriculas-ficha', $matricula->id_matricula))->assertOk();
            $this->entrar($alumno, Matriculas::class)->call('enviarFichaMatricula', $matricula->id_matricula);
        }

        $anterior = [$this->anterior->admision->admision, 'PRESENCIAL', $this->grupoAnterior->grupo_detalle];
        $nueva = [$this->aDistancia->admision->admision, 'DISTANCIA', $this->grupoDistancia->grupo_detalle];
        $this->assertSame([$anterior, $anterior, $nueva, $nueva], $fichas);
    }

    public function test_puede_subir_su_foto_de_perfil(): void
    {
        $alumno = $this->alumno($this->anterior, $this->grupoAnterior);
        $this->reingresar($alumno, $this->aDistancia, $this->grupoDistancia, [15, 16, 14]);

        $this->entrar($alumno, Perfil::class)
            ->set('celular', '999888777')->set('correo_electronico', 'alumno@pruebas.test')->set('direccion', 'JR. PRUEBA 123')
            ->set('perfil', UploadedFile::fake()->image('foto.jpg'))
            ->call('actualizar_perfil')->assertHasNoErrors();

        $foto = $this->usuario($alumno)->fresh()->usuario_estudiante_perfil_url;
        $this->assertNotNull($foto);
        Storage::disk('files_publico')->assertExists($foto);
    }

    public function test_un_alumno_regular_no_ve_nada_de_esto(): void
    {
        $alumno = $this->alumno($this->actual, $this->grupoA);

        $this->assertNull(MatriculaReingreso::de($alumno->fresh()));
        $nada = fn ($dato) => $dato === null;
        $this->entrar($alumno, Pagos::class)->assertViewHas('aviso_reingreso', $nada)->assertViewHas('conceptos_reingreso', $nada)->assertViewHas('nota_concepto', $nada);
        $this->entrar($alumno, Matriculas::class)->assertViewHas('aviso_reingreso', $nada)->assertViewHas('solo_lo_que_falta', false);
        $this->entrar($alumno, EstadoCuenta::class)->assertViewHas('nota_reingreso', $nada)->assertViewHas('aviso_deuda', $nada);
        $this->assertDeuda(1800, 0, $alumno);
    }

    private function entrar(Admitido $alumno, string $pantalla)
    {
        return Livewire::actingAs($this->usuario($alumno), 'plataforma')->test($pantalla);
    }

    private function registrarPago($pantalla, int $concepto, float $monto, ?string $fecha = null, bool $confirma = true): void
    {
        static $operacion = 8800000;

        $pantalla->call('modo')
            ->set('numero_operacion', (string) ++$operacion)->set('monto_operacion', $monto)->set('fecha_pago', $fecha ?? now()->toDateString())
            ->set('canal_pago', 1)->set('concepto_pago', $concepto)->set('voucher', UploadedFile::fake()->image('voucher.jpg'))->set('terminos_condiciones_pagos', true)
            ->call('alerta_guardar_pago')->assertHasNoErrors();

        if ($confirma) {
            $pantalla->assertDispatchedBrowserEvent('alerta_pago_plataforma_2')->call('guardar_pago');
        }
    }

    /** Conceptos que puede elegir al registrar un pago, sin contar la constancia de ingreso. */
    private function assertConceptos(array $conceptos, $pantalla): void
    {
        preg_match('/<select[^>]*id="concepto_pago".*?<\/select>/s', $pantalla->lastRenderedDom, $select);
        preg_match_all('/<option value="(\d+)"([^>]*)>/', $select[0], $opciones, PREG_SET_ORDER);

        $habilitados = collect($opciones)->reject(fn ($opcion) => str_contains($opcion[2], 'disabled'))->map(fn ($opcion) => (int) $opcion[1])->reject(fn ($id) => $id == 2)->values()->all();
        $this->assertSame($conceptos, $habilitados);
    }

    /** Deja un curso en la lista del ciclo II que el alumno ya había abierto: 1 = no llegó a matricularse, 0 = se matriculó. */
    private function ofrecerAntes(Admitido $alumno, int $curso, int $estado = 1): void
    {
        $this->crear(PreMatriculaCurso::class, ['id_admitido' => $alumno->id_admitido, 'id_curso_programa_plan' => $curso, 'id_ciclo' => 2, 'estado' => $estado]);
    }

    /** Se matricula en el ciclo abierto con un pago nuevo, ya validado. */
    private function matricularse(Admitido $alumno, array $cursos): void
    {
        $pago = $this->pago($alumno, 3, 150, 2);
        $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->set('check_pago', [(string) $pago->id_pago])->set('check_cursos', array_map('strval', $cursos))
            ->call('alerta_generar_matricula')->assertHasNoErrors()->call('generar_matricula');
    }

    /** Paga la enseñanza de su última matrícula: toda la que debe, o ese monto. */
    private function pagarEnsenanza(Admitido $alumno, ?float $monto = null): void
    {
        $debe = $monto ?? calcularMontoTotalCostoPorEnsenhanzaEstudiante($alumno->id_admitido) - calcularMontoPagadoCostoPorEnsenhanzaEstudiante($alumno->id_admitido);
        $this->crear(Mensualidad::class, [
            'id_matricula' => Matricula::where('id_admitido', $alumno->id_admitido)->max('id_matricula'), 'id_admitido' => $alumno->id_admitido,
            'id_pago' => $this->pago($alumno, 7, $debe, 2, 2)->id_pago, 'mensualidad_fecha_creacion' => now(), 'mensualidad_estado' => 1,
        ]);
    }

    /** Cursos que puede marcar al abrir su matrícula. */
    private function assertOfrecidos(array $cursos, Admitido $alumno): void
    {
        $ofrecidos = $this->entrar($alumno, Matriculas::class)->call('abrir_modal')->viewData('cursos_a_matricular');
        $this->assertEquals($cursos, $ofrecidos->pluck('id_curso_programa_plan')->sort()->values()->all());
    }

    private function assertDeuda(float $total, float $pagado, Admitido $alumno): void
    {
        $this->assertEquals([$total, $pagado], [calcularMontoTotalCostoPorEnsenhanzaEstudiante($alumno->id_admitido), calcularMontoPagadoCostoPorEnsenhanzaEstudiante($alumno->id_admitido)]);
        $this->entrar($alumno, EstadoCuenta::class)->assertViewHas('monto_total', $total)->assertViewHas('deuda', $total - $pagado);
    }

    /** Proceso académico de cada matrícula que ve el alumno. */
    private function periodos($pantalla): array
    {
        preg_match_all('/Proceso Académico\s*<\/span>.*?fw-bold[^>]*>\s*(.*?)\s*<\/span>/s', $pantalla->lastRenderedDom, $periodos);

        return $periodos[1];
    }
}
