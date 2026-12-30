<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteObservado;
use App\Exports\Tramite\ConstanciasExport;
use App\Exports\Tramite\ExpedientesExport;
use App\Exports\Tramite\ReporteExport;
use App\Http\Livewire\Tramite\Personal\Constancias;
use App\Http\Livewire\Tramite\Personal\Reportes;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\ReporteTramite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Constancias emitidas y reportes. Corren contra la base local, que puede tener otros expedientes:
 * por eso cada prueba viaja a 2031, un año en el que solo están los expedientes que ella misma crea.
 */
class ReportesTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    public function test_solo_secretaria_y_administracion_entran(): void
    {
        foreach (['tramite.personal.constancias', 'tramite.personal.reportes'] as $ruta) {
            foreach ([$this->secretaria, $this->administrador()] as $usuario) {
                $this->conSesion($usuario)->get(route($ruta))->assertOk()->assertSee('Constancias emitidas')->assertSee('Reportes');
            }
            foreach ([$this->contable, $this->coordinador] as $usuario) {
                $this->conSesion($usuario)->get(route($ruta))->assertForbidden();
            }
        }

        $this->conSesion($this->contable)->get(route('tramite.personal.evaluacion'))->assertOk()->assertDontSee('Constancias emitidas');

        $this->en($this->contable);
        Livewire::test(Constancias::class)->assertForbidden();
        Livewire::test(Reportes::class)->assertForbidden();
    }

    public function test_libro_de_constancias(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-04-01 09:00'));
        $entregada = $this->avanzar($this->registrar(), 'entregado');
        $enFirma = $this->avanzar($this->registrar(), 'emitido');
        $anulada = $this->flujo->anular($this->avanzar($this->registrar(), 'emitido'), $this->secretaria, 'El estudiante desistió del trámite.');
        [$n1, $n2, $n3] = [$entregada->constancia->numero, $enFirma->constancia->numero, $anulada->constancia->numero];

        $this->en($this->secretaria);
        Livewire::test(Constancias::class)
            ->assertSet('anio', 2031)
            ->assertViewHas('pestanas', fn (array $p) => array_map(fn (array $pestana) => $pestana['cantidad'], $p)
                === ['todas' => 3, 'firma' => 1, 'entregar' => 0, 'entregadas' => 1, 'anuladas' => 1])
            ->assertSeeInOrder([$n3, $n2, $n1])
            ->call('pestana', 'firma')
            ->assertSee($n2)->assertDontSee($n1)->assertDontSee($n3)
            ->call('pestana', 'todas')
            ->set('buscar', $n1)
            ->assertSee($n1)->assertDontSee($n2)
            ->call('limpiar')
            ->set('anio', 2030)
            ->assertSee('Todavía no hay constancias en 2030');

        // Desde el libro, el detalle vuelve al libro
        $this->conSesion($this->secretaria)
            ->get(route('tramite.personal.expediente', [$entregada, 'desde' => 'constancias']))
            ->assertOk()->assertSee(route('tramite.personal.constancias'));
    }

    public function test_exporta_lo_que_se_ve(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-04-01 09:00'));
        $entregada = $this->avanzar($this->registrar(), 'entregado');
        $this->avanzar($this->registrar(), 'emitido');
        Excel::fake();

        $this->en($this->secretaria);
        Livewire::test(Constancias::class)->call('exportar')->assertFileDownloaded();
        Excel::assertDownloaded('constancias-2031.xlsx', fn (ConstanciasExport $export) => $export->query()->count() === 2);

        Livewire::test(Constancias::class)->call('pestana', 'entregadas')->call('exportar');
        Excel::assertDownloaded('constancias-2031-entregadas.xlsx',
            fn (ConstanciasExport $export) => $export->query()->pluck('numero')->all() === [$entregada->constancia->numero]);
    }

    public function test_indicadores_del_periodo(): void
    {
        $this->escenario();
        $reporte = new ReporteTramite(CarbonImmutable::parse('2031-01-01'), CarbonImmutable::parse('2031-03-31'));

        $this->assertEquals([
            'registradas' => 3, 'entregadas' => 1, 'en_tramite' => 1, 'anuladas' => 1, 'recaudado' => 140.0, 'dias_atencion' => 3.0,
            'observadas' => 1, 'listas' => 0, 'con_observaciones' => 1, 'monto_anuladas' => 70.0,
        ], $reporte->resumen());

        $this->assertSame([
            ['mes' => 'Ene', 'registradas' => 1, 'entregadas' => 1, 'en_tramite' => 0, 'anuladas' => 0],
            ['mes' => 'Feb', 'registradas' => 2, 'entregadas' => 0, 'en_tramite' => 1, 'anuladas' => 1],
            ['mes' => 'Mar', 'registradas' => 0, 'entregadas' => 0, 'en_tramite' => 0, 'anuladas' => 0],
        ], $reporte->porMes());

        $this->assertEquals([[
            'id' => $this->egresado->id_tramite_tipo, 'tipo' => $this->egresado->nombre, 'registradas' => 3, 'entregadas' => 1, 'en_tramite' => 1, 'anuladas' => 1,
            'recaudado' => 140.0, 'dias_atencion' => 3.0,
        ]], $reporte->porTipo());

        $areas = collect($reporte->porArea())->keyBy('area');
        $this->assertEquals(
            ['area' => $this->coordinacion->nombre, 'revisiones' => 2, 'conformes' => 1, 'observaciones' => 1, 'pendientes' => 1, 'dias_conformidad' => 1.0],
            $areas[$this->coordinacion->nombre]);
        $this->assertEquals(
            ['area' => $this->contabilidad->nombre, 'revisiones' => 2, 'conformes' => 1, 'observaciones' => 0, 'pendientes' => 1, 'dias_conformidad' => 1.0],
            $areas[$this->contabilidad->nombre]);

        // Con otro tipo, o fuera del periodo, no cuenta nada
        $otroTipo = Tipo::query()->whereKeyNot($this->egresado->getKey())->value('id_tramite_tipo');
        $this->assertSame(0, (new ReporteTramite(CarbonImmutable::parse('2031-01-01'), CarbonImmutable::parse('2031-03-31'), $otroTipo))->resumen()['registradas']);
        $this->assertSame(2, (new ReporteTramite(CarbonImmutable::parse('2031-02-10'), CarbonImmutable::parse('2031-02-20')))->resumen()['registradas']);
    }

    public function test_constancias_emitidas_por_mes_y_por_tipo(): void
    {
        $matricula = Tipo::query()->where('codigo', 'matricula')->firstOrFail();
        $matricula->update(['id_concepto_pago' => $this->egresado->id_concepto_pago, 'activo' => true]);
        $matricula->requisitos()->syncWithoutDetaching($this->egresado->requisitos->pluck('id_tramite_requisito'));

        // Registrada en marzo y emitida en abril: cuenta en abril
        $this->travelTo(CarbonImmutable::parse('2031-03-30 09:00'));
        $expediente = $this->registrar();
        $this->travelTo(CarbonImmutable::parse('2031-04-02 09:00'));
        $this->avanzar($expediente, 'emitido');

        $this->travelTo(CarbonImmutable::parse('2031-04-05 09:00'));
        $this->avanzar($this->registrar(), 'entregado');
        $this->avanzar($this->flujo->registrar($this->estudiante, $matricula, Estudios::deAdmitido($this->admitido), $this->pago(), $this->archivos(), 'Para mi trámite.'), 'emitido');

        // Anulada después de emitida: no cuenta
        $this->travelTo(CarbonImmutable::parse('2031-05-06 09:00'));
        $anulada = $this->avanzar($this->registrar(), 'emitido');
        $this->flujo->anular($anulada, $this->secretaria, 'El estudiante desistió del trámite.');

        $reporte = new ReporteTramite(CarbonImmutable::parse('2031-03-01'), CarbonImmutable::parse('2031-05-31'));
        $this->assertSame([
            'meses' => ['Mar', 'Abr', 'May'],
            'nombres' => ['Marzo', 'Abril', 'Mayo'],
            'totales' => [0, 3, 0],
            'series' => [
                ['id' => $matricula->id_tramite_tipo, 'nombre' => $matricula->nombre, 'corto' => 'Matrícula', 'serie' => $matricula->serie, 'datos' => [0, 1, 0]],
                ['id' => $this->egresado->id_tramite_tipo, 'nombre' => $this->egresado->nombre, 'corto' => 'Egresado', 'serie' => $this->egresado->serie, 'datos' => [0, 2, 0]],
            ],
        ], $reporte->emitidasPorMes(), 'Una serie por tipo, en el orden de los estudiantes');

        $soloEgresado = new ReporteTramite(CarbonImmutable::parse('2031-03-01'), CarbonImmutable::parse('2031-05-31'), $this->egresado->id_tramite_tipo);
        $this->assertSame([[0, 2, 0]], array_column($soloEgresado->emitidasPorMes()['series'], 'datos'));

        // Con un periodo de dos años, los meses llevan el año
        $largo = new ReporteTramite(CarbonImmutable::parse('2030-12-01'), CarbonImmutable::parse('2031-01-31'));
        $this->assertSame(['Dic 2030', 'Ene 2031'], $largo->emitidasPorMes()['meses']);
        $this->assertSame(['Diciembre de 2030', 'Enero de 2031'], $largo->emitidasPorMes()['nombres']);
    }

    public function test_el_periodo_en_palabras_y_la_escala_del_grafico(): void
    {
        $enPalabras = fn (string $desde, string $hasta) => (new ReporteTramite(CarbonImmutable::parse($desde), CarbonImmutable::parse($hasta)))->enPalabras();
        $this->assertSame('del 1 de enero al 30 de setiembre de 2031', $enPalabras('2031-01-01', '2031-09-30'));
        $this->assertSame('del 1 al 15 de marzo de 2031', $enPalabras('2031-03-01', '2031-03-15'));
        $this->assertSame('el 4 de marzo de 2031', $enPalabras('2031-03-04', '2031-03-04'));
        $this->assertSame('del 1 de diciembre de 2030 al 31 de enero de 2031', $enPalabras('2030-12-01', '2031-01-31'));

        // [hasta dónde llega, de cuánto en cuánto]: en números redondos, sin pasar de cinco líneas
        foreach ([0 => [2, 1], 1 => [2, 1], 4 => [4, 1], 7 => [8, 2], 14 => [15, 5], 36 => [40, 10], 41 => [60, 20], 190 => [200, 50], 1230 => [1500, 500]] as $maximo => $escala) {
            $this->assertSame($escala, ReporteTramite::escala($maximo), "Con {$maximo}");
        }
    }

    public function test_pantalla_de_reportes(): void
    {
        $this->escenario();
        $this->travelTo(CarbonImmutable::parse('2031-03-31 12:00'));

        $this->en($this->secretaria);
        $grafico = fn (array $meses, array $datos) => fn (array $g) => $g['meses'] === $meses && array_column($g['series'], 'datos') === $datos;
        Livewire::test(Reportes::class)
            ->assertSet('periodo', 'anio')
            ->assertSet('desde', '2031-01-01')
            ->assertSet('hasta', '2031-03-31')
            ->assertViewHas('grafico', $grafico(['Ene', 'Feb', 'Mar'], [[1, 0, 0]]))
            ->assertSeeHtml('<b>3</b> solicitudes registradas del 1 de enero al 31 de marzo de 2031')
            ->assertSeeInOrder(['solicitudes registradas del 1 de enero al 31 de marzo de 2031', 'S/ 140.00',
                'Constancias emitidas por mes', '1 en el periodo, por la fecha en que se generaron.', 'Enero: 1 constancia. Egresado 1', 'Febrero: ninguna constancia',
                'Solicitudes por tipo de constancia', 'Revisión por área', 'Coordinación Académica'])
            ->set('periodo', 'mes')
            ->assertSet('desde', '2031-03-01')
            ->assertViewHas('resumen', fn (array $r) => $r['registradas'] === 0)
            // Sin nada en el periodo, un solo mensaje y sin Excel
            ->assertSee('No hay solicitudes en este periodo')
            ->assertDontSee('Constancias emitidas por mes')->assertDontSee('Revisión por área')->assertDontSee('Exportar a Excel')
            ->set('periodo', 'personalizado')
            ->assertDispatchedBrowserEvent('tramite-rango-abrir')
            ->assertSet('desde', '2031-03-01')
            ->call('elegirRango', '2031-02-01', '2031-02-28')
            ->assertSet('periodo', 'personalizado')
            ->assertViewHas('grafico', $grafico(['Feb'], []))
            ->assertViewHas('resumen', fn (array $r) => $r['anuladas'] === 1)
            ->assertSee('Todavía no se genera ninguna en estas fechas')
            ->call('elegirRango', '2031-01-01', '2031-03-31')
            ->assertSet('periodo', 'anio')
            // Un rango que no sirve: lo dice debajo y los números siguen siendo los de antes
            ->call('elegirRango', '2031-03-01', '2031-01-01')
            ->assertHasErrors('fechas')->assertSee('La fecha de inicio debe ser anterior a la de fin.')
            ->assertSet('desde', '2031-01-01')
            ->call('elegirRango', '2029-01-01', '2031-03-31')
            ->assertSee('Elige un periodo de hasta 2 años.')
            ->assertSee('del 1 de enero al 31 de marzo de 2031')
            ->call('elegirRango', '2031-01-01', '2031-03-31')
            ->assertHasNoErrors()
            ->set('tipo', (string) ($otroTipo = Tipo::query()->whereKeyNot($this->egresado->getKey())->value('id_tramite_tipo')))
            ->assertSet('tipo', (string) $otroTipo)
            ->assertViewHas('resumen', fn (array $r) => $r['registradas'] === 0)
            ->assertViewHas('grafico', $grafico(['Ene', 'Feb', 'Mar'], [[0, 0, 0]]))
            ->set('tipo', '999999')
            ->assertSet('tipo', '')
            ->set('tipo', (string) $this->egresado->id_tramite_tipo)
            ->assertSee('solicitudes de constancia de egresado registradas del');

        // Registradas antes y generadas en el periodo: el gráfico sale, aunque ninguna se haya registrado en él
        Livewire::test(Reportes::class)->call('elegirRango', '2031-01-18', '2031-01-31')
            ->assertSee('solicitudes registradas del 18 al 31 de enero de 2031')
            ->assertSee('Las constancias de abajo son de solicitudes registradas antes.')
            ->assertSee('Enero: 1 constancia. Egresado 1')
            ->assertDontSee('Revisión por área');

        // El periodo personalizado se abre desde la URL; si las fechas no sirven, vuelve a "Este año"
        Livewire::withQueryParams(['periodo' => 'personalizado', 'desde' => '2031-02-01', 'hasta' => '2031-02-28'])
            ->test(Reportes::class)
            ->assertSet('periodo', 'personalizado')
            ->assertViewHas('resumen', fn (array $r) => $r['registradas'] === 2);
        Livewire::withQueryParams(['periodo' => 'personalizado', 'desde' => '2031-02-31', 'hasta' => '2031-02-28'])
            ->test(Reportes::class)
            ->assertSet('periodo', 'anio')
            ->assertSet('desde', '2031-01-01');

        Excel::fake();
        Livewire::test(Reportes::class)->call('exportar');
        Excel::assertDownloaded('reporte-tramite-2031-01-01-al-2031-03-31.xlsx', function (ReporteExport $export) {
            $hojas = $export->sheets();

            return array_map(fn ($hoja) => $hoja->title(), $hojas) === ['Resumen', 'Emitidas por mes', 'Por mes', 'Por tipo', 'Por área', 'Expedientes']
                && $hojas[1]->headings() === ['Mes', $this->egresado->nombre, 'Total']
                && $hojas[1]->array() === [['Ene', 1, 1], ['Feb', 0, 0], ['Mar', 0, 0]]
                && $hojas[5] instanceof ExpedientesExport
                && $hojas[5]->query()->count() === 3;
        });
    }

    /* ------------------------------------------------------------------ Apoyo */

    /**
     * Tres solicitudes de 2031:
     *   enero: registrada el 15, recibida el 16, revisada e informada el 17, firmada el 18 (3 días) y entregada el 20
     *   10 de febrero: Coordinación la observa; Contabilidad aún no la revisa
     *   20 de febrero: anulada sin recibir
     */
    private function escenario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-01-15 09:00'));
        $entregada = $this->registrar();
        $this->travelTo(CarbonImmutable::parse('2031-01-16 09:00'));
        $this->flujo->recibir($entregada, $this->secretaria);
        $this->travelTo(CarbonImmutable::parse('2031-01-17 09:00'));
        $this->flujo->aprobar($entregada->fresh(), $this->coordinador);
        $this->flujo->sinDeuda($entregada->fresh(), $this->contable);
        $this->flujo->informar($entregada->fresh(), $this->coordinador);
        $this->travelTo(CarbonImmutable::parse('2031-01-18 09:00'));
        $this->flujo->emitir($entregada->fresh(), $this->secretaria, $this->record());
        $this->flujo->firmar($entregada->fresh(), $this->secretaria);
        $this->travelTo(CarbonImmutable::parse('2031-01-20 09:00'));
        $this->flujo->entregar($entregada->fresh(), $this->secretaria, 'El mismo estudiante');

        $this->travelTo(CarbonImmutable::parse('2031-02-10 09:00'));
        $observada = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $this->flujo->observar($observada, $this->coordinador, 'El récord no corresponde a este trámite.');

        $this->travelTo(CarbonImmutable::parse('2031-02-20 09:00'));
        $this->flujo->anular($this->registrar(), $this->secretaria, 'Registrada por error del estudiante.');
    }

    /** Lleva el expediente hasta "emitido" (en firma) o "entregado", el mismo día. */
    private function avanzar(Expediente $expediente, string $hasta): Expediente
    {
        $expediente = $this->flujo->emitir($this->revisado($expediente), $this->secretaria, $this->record());

        if ($hasta === 'entregado') {
            $expediente = $this->flujo->firmar($expediente, $this->secretaria);
            $expediente = $this->flujo->entregar($expediente, $this->secretaria, 'El mismo estudiante');
        }

        return $expediente->load('constancia');
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }

    /** Sesión abierta y guard elegido, como los deja AccesoPersonal antes de Livewire. */
    private function en(Usuario $usuario): void
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);
        Auth::shouldUse(AccesoPersonal::GUARD);
    }
}
