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
            ->assertViewHas('pestanas', fn (array $p) => array_map(fn (array $pestana) => $pestana[1], $p)
                === ['todas' => 3, 'firma' => 1, 'entregar' => 0, 'entregadas' => 1, 'anuladas' => 1])
            ->assertSeeInOrder([$n3, $n2, $n1])
            ->call('pestana', 'firma')
            ->assertSee($n2)->assertDontSee($n1)->assertDontSee($n3)
            ->call('pestana', 'todas')
            ->set('buscar', $n1)
            ->assertSee($n1)->assertDontSee($n2)
            ->call('limpiar')
            ->set('anio', 2030)
            ->assertSee('No hay constancias emitidas en 2030.');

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
            'tipo' => $this->egresado->nombre, 'registradas' => 3, 'entregadas' => 1, 'en_tramite' => 1, 'anuladas' => 1,
            'recaudado' => 140.0, 'dias_atencion' => 3.0,
        ]], $reporte->porTipo());

        $areas = collect($reporte->porArea())->keyBy('area');
        $this->assertEquals(
            ['area' => $this->coordinacion->nombre, 'revisiones' => 2, 'conformes' => 1, 'observaciones' => 0, 'pendientes' => 1, 'dias_conformidad' => 1.0],
            $areas[$this->coordinacion->nombre]);
        $this->assertEquals(
            ['area' => $this->contabilidad->nombre, 'revisiones' => 2, 'conformes' => 1, 'observaciones' => 1, 'pendientes' => 1, 'dias_conformidad' => 1.0],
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
        $matricula->areas()->syncWithoutDetaching($this->egresado->areas->pluck('id_tramite_area'));

        // Registrada en marzo y emitida en abril: cuenta en abril
        $this->travelTo(CarbonImmutable::parse('2031-03-30 09:00'));
        $expediente = $this->registrar();
        $this->travelTo(CarbonImmutable::parse('2031-04-02 09:00'));
        $this->avanzar($expediente, 'emitido');

        $this->travelTo(CarbonImmutable::parse('2031-04-05 09:00'));
        $this->avanzar($this->registrar(), 'entregado');
        $this->avanzar($this->flujo->registrar($this->estudiante, $matricula, $this->admitido, $this->pago(), $this->archivos(), 'Para mi trámite.'), 'emitido');

        // Anulada después de emitida: no cuenta
        $this->travelTo(CarbonImmutable::parse('2031-05-06 09:00'));
        $anulada = $this->avanzar($this->registrar(), 'emitido');
        $this->flujo->anular($anulada, $this->secretaria, 'El estudiante desistió del trámite.');

        $reporte = new ReporteTramite(CarbonImmutable::parse('2031-03-01'), CarbonImmutable::parse('2031-05-31'));
        $this->assertSame([
            'meses' => ['Mar', 'Abr', 'May'],
            'series' => [
                ['id' => $matricula->id_tramite_tipo, 'nombre' => $matricula->nombre, 'corto' => 'Matrícula', 'tono' => $matricula->tono, 'datos' => [0, 1, 0]],
                ['id' => $this->egresado->id_tramite_tipo, 'nombre' => $this->egresado->nombre, 'corto' => 'Egresado', 'tono' => $this->egresado->tono, 'datos' => [0, 2, 0]],
            ],
        ], $reporte->emitidasPorMes(), 'Una serie por tipo, en el orden de los estudiantes');

        $soloEgresado = new ReporteTramite(CarbonImmutable::parse('2031-03-01'), CarbonImmutable::parse('2031-05-31'), $this->egresado->id_tramite_tipo);
        $this->assertSame([[0, 2, 0]], array_column($soloEgresado->emitidasPorMes()['series'], 'datos'));

        // Con un periodo de dos años, los meses llevan el año
        $largo = new ReporteTramite(CarbonImmutable::parse('2030-12-01'), CarbonImmutable::parse('2031-01-31'));
        $this->assertSame(['Dic 2030', 'Ene 2031'], $largo->emitidasPorMes()['meses']);
    }

    public function test_pantalla_de_reportes(): void
    {
        $this->escenario();
        $this->travelTo(CarbonImmutable::parse('2031-03-31 12:00'));

        $this->en($this->secretaria);
        Livewire::test(Reportes::class)
            ->assertSet('periodo', 'anio')
            ->assertSet('desde', '2031-01-01')
            ->assertSet('hasta', '2031-03-31')
            ->assertSet('grafico.meses', ['Ene', 'Feb', 'Mar'])
            ->assertSet('grafico.series.0.id', $this->egresado->id_tramite_tipo)
            ->assertSet('grafico.series.0.datos', [1, 0, 0])
            ->assertSee('S/ 140.00')
            ->set('periodo', 'mes')
            ->assertSet('desde', '2031-03-01')
            ->assertViewHas('resumen', fn (array $r) => $r['registradas'] === 0)
            ->call('elegirRango', '2031-02-01', '2031-02-28')
            ->assertSet('periodo', 'personalizado')
            ->assertSet('grafico.meses', ['Feb'])
            ->assertSet('grafico.series', [])
            ->assertViewHas('resumen', fn (array $r) => $r['anuladas'] === 1)
            ->call('elegirRango', '2031-01-01', '2031-03-31')
            ->assertSet('periodo', 'anio')
            ->call('elegirRango', '2031-03-01', '2031-01-01')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'anterior'))
            ->assertSet('desde', '2031-01-01')
            ->call('elegirRango', '2029-01-01', '2031-03-31')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], '2 años'))
            ->call('elegirTipo', $otroTipo = Tipo::query()->whereKeyNot($this->egresado->getKey())->value('id_tramite_tipo'))
            ->assertSet('tipo', (string) $otroTipo)
            ->assertViewHas('resumen', fn (array $r) => $r['registradas'] === 0)
            ->assertSet('grafico.series.0.id', $otroTipo)
            ->assertSet('grafico.series.0.datos', [0, 0, 0])
            ->call('elegirTipo', 999999)
            ->assertSet('tipo', '')
            ->call('elegirTipo', $this->egresado->id_tramite_tipo)
            ->call('elegirTipo')
            ->assertSet('tipo', '')
            ->assertSee('Constancias emitidas por mes')
            ->assertSee('1 emitida');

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
     *   enero: registrada el 15, recibida el 16, conforme el 17, firmada el 18 (3 días) y entregada el 20
     *   10 de febrero: Contabilidad la observa; Coordinación aún no la revisa
     *   20 de febrero: anulada sin recibir
     */
    private function escenario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-01-15 09:00'));
        $entregada = $this->registrar();
        $this->travelTo(CarbonImmutable::parse('2031-01-16 09:00'));
        $this->flujo->recibir($entregada, $this->secretaria);
        $this->travelTo(CarbonImmutable::parse('2031-01-17 09:00'));
        $this->flujo->darConformidad($entregada->fresh(), $this->coordinacion, $this->coordinador);
        $this->flujo->darConformidad($entregada->fresh(), $this->contabilidad, $this->contable);
        $this->travelTo(CarbonImmutable::parse('2031-01-18 09:00'));
        $this->flujo->emitir($entregada->fresh(), $this->secretaria);
        $this->flujo->firmar($entregada->fresh(), $this->secretaria);
        $this->travelTo(CarbonImmutable::parse('2031-01-20 09:00'));
        $this->flujo->entregar($entregada->fresh(), $this->secretaria, 'El mismo estudiante');

        $this->travelTo(CarbonImmutable::parse('2031-02-10 09:00'));
        $observada = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $this->flujo->observar($observada, $this->contabilidad, $this->contable, 'El pago no corresponde a este trámite.');

        $this->travelTo(CarbonImmutable::parse('2031-02-20 09:00'));
        $this->flujo->anular($this->registrar(), $this->secretaria, 'Registrada por error del estudiante.');
    }

    /** Lleva el expediente hasta "emitido" (en firma) o "entregado", el mismo día. */
    private function avanzar(Expediente $expediente, string $hasta): Expediente
    {
        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $expediente = $this->flujo->darConformidad($expediente, $this->coordinacion, $this->coordinador);
        $expediente = $this->flujo->darConformidad($expediente, $this->contabilidad, $this->contable);
        $expediente = $this->flujo->emitir($expediente, $this->secretaria);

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
