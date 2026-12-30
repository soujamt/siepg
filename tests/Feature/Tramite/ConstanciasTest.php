<?php

namespace Tests\Feature\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Http\Livewire\Tramite\Personal\Constancias;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Constancia;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** El libro de constancias emitidas: pestañas, filtros, exportación y qué dice cuando no hay ninguna. */
class ConstanciasTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2031-03-12 10:00');
        $this->prepararTramite();
        Event::fake([ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();
        parent::tearDown();
    }

    public function test_cada_constancia_con_su_situacion(): void
    {
        $firma = $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record());
        $anulada = $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record());
        $this->flujo->anular($anulada, $this->secretaria, 'Salió con el nombre mal escrito.');
        [$deFirma, $deAnulada] = [$firma->constancia->numero, $anulada->constancia->numero];

        $this->en($this->secretaria);
        Livewire::test(Constancias::class)
            ->assertViewHas('pestanas', fn (array $p) => $p['todas']['cantidad'] === 2 && $p['firma']['cantidad'] === 1 && $p['anuladas']['cantidad'] === 1)
            ->assertSee("N° {$deFirma}")
            ->assertSee("N° {$deAnulada}")
            ->assertSee('Llevada el')
            ->call('pestana', 'anuladas')
            ->assertSee("N° {$deAnulada}")
            ->assertDontSee("N° {$deFirma}")
            ->call('pestana', 'entregadas')
            ->assertSee('Todavía no se entrega ninguna')
            ->call('pestana', 'todas')
            ->set('buscar', $deFirma)
            ->assertSee("N° {$deFirma}")
            ->assertDontSee("N° {$deAnulada}")
            ->set('buscar', 'nada-coincide')
            ->assertSee('Ninguna constancia coincide')
            ->call('limpiar')
            ->assertSee("N° {$deAnulada}");
    }

    public function test_exporta_lo_que_se_ve(): void
    {
        $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record());
        Excel::fake();

        $this->en($this->secretaria);
        Livewire::test(Constancias::class)->call('pestana', 'firma')->call('exportar');
        Excel::assertDownloaded('constancias-2031-firma.xlsx');
    }

    public function test_sin_ninguna_dice_cual_sera_la_primera(): void
    {
        // En un año nuevo se conservan los filtros: las de años anteriores siguen a la mano
        $this->en($this->secretaria);
        Livewire::test(Constancias::class)
            ->assertSee('Todavía no hay constancias en 2031')
            ->assertSee('Todas las constancias');

        // Si no hay ninguna en ningún año, no hay qué buscar
        Constancia::addGlobalScope('prueba', fn ($consulta) => $consulta->whereRaw('1 = 0'));
        Livewire::test(Constancias::class)
            ->assertSee('Todavía no hay constancias en 2031')
            ->assertDontSee('Todas las constancias')
            ->assertDontSee('Exportar a Excel');
    }

    public function test_solo_secretaria_y_administracion(): void
    {
        $url = route('tramite.personal.constancias');

        foreach ([[$this->secretaria, 200], [$this->administrador(), 200], [$this->contable, 403], [$this->coordinador, 403]] as [$usuario, $codigo]) {
            Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);
            $this->get($url)->assertStatus($codigo);
        }
    }

    private function en(Usuario $usuario): void
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);
        Auth::shouldUse(AccesoPersonal::GUARD);
    }
}
