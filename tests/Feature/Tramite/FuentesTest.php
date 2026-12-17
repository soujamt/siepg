<?php

namespace Tests\Feature\Tramite;

use App\Services\Tramite\FuentesConstancia;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * php artisan tramite:fuentes en un servidor como el de Ubuntu: el texto va en Carlito, del proyecto, y el título
 * en Impact, que el servidor instala aparte.
 */
class FuentesTest extends TestCase
{
    private string $carpeta;

    /** @var list<string> las carpetas de fuentes de esta PC, antes de cambiarlas por las del servidor de prueba */
    private array $deEstaPc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = sys_get_temp_dir().'/tramite-fuentes-'.Str::random(8);
        File::ensureDirectoryExists("{$this->carpeta}/sistema");
        File::ensureDirectoryExists("{$this->carpeta}/subidas");
        $this->deEstaPc = config('tramite.fuentes_del_sistema');
        config([
            'tramite.fuentes' => "{$this->carpeta}/app/fuentes",
            'tramite.fuentes_del_sistema' => ["{$this->carpeta}/sistema"],
            'dompdf.options.font_dir' => "{$this->carpeta}/dompdf",
            'dompdf.options.font_cache' => "{$this->carpeta}/dompdf",
        ]);
        FuentesConstancia::releer();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        FuentesConstancia::releer();

        parent::tearDown();
    }

    public function test_sin_impact_el_titulo_sale_con_la_de_respaldo_y_dice_como_instalarla(): void
    {
        $this->artisan('tramite:fuentes')
            ->expectsOutputToContain('✓ Carlito')
            ->expectsOutputToContain('DejaVu Sans negrita, falta Impact')
            ->expectsOutputToContain('sudo apt install ttf-mscorefonts-installer')
            ->assertSuccessful();

        $this->assertSame((new Options())->getRootDir().'/lib/fonts/DejaVuSans-Bold.ttf', app(FuentesConstancia::class)->impact());

        // dompdf ya guardó sus copias de Carlito: el primer PDF no espera
        $this->assertStringContainsString('carlito', (string) file_get_contents("{$this->carpeta}/dompdf/installed-fonts.json"));
    }

    public function test_encuentra_impact_donde_la_deja_ubuntu(): void
    {
        // ttf-mscorefonts-installer: /usr/share/fonts/truetype/msttcorefonts/Impact.ttf
        File::ensureDirectoryExists("{$this->carpeta}/sistema/msttcorefonts");
        copy((new Options())->getRootDir().'/lib/fonts/DejaVuSans-Bold.ttf', "{$this->carpeta}/sistema/msttcorefonts/Impact.ttf");

        $this->artisan('tramite:fuentes')
            ->expectsOutputToContain('✓ Impact')
            ->expectsOutputToContain('La constancia sale con el formato del Word.')
            ->assertSuccessful();
        $this->assertSame("{$this->carpeta}/sistema/msttcorefonts/Impact.ttf", app(FuentesConstancia::class)->impact());
    }

    public function test_no_copia_otra_fuente_con_el_nombre_de_impact(): void
    {
        copy(public_path(FuentesConstancia::CARLITO.'/Carlito-Regular.ttf'), "{$this->carpeta}/subidas/IMPACT.TTF");

        $this->artisan('tramite:fuentes', ['--desde' => "{$this->carpeta}/subidas"])
            ->expectsOutputToContain('no es Impact sino Carlito: no se copió.')
            ->assertFailed();
        $this->assertDirectoryDoesNotExist("{$this->carpeta}/app/fuentes");

        $this->artisan('tramite:fuentes', ['--desde' => "{$this->carpeta}/sistema"])
            ->expectsOutputToContain('no está impact.ttf')
            ->assertFailed();

        $this->artisan('tramite:fuentes', ['--desde' => "{$this->carpeta}/no-existe"])
            ->expectsOutputToContain('No existe la carpeta')
            ->assertFailed();
    }

    public function test_copia_impact_y_el_titulo_la_usa(): void
    {
        // Impact no va en el repositorio: la prueba usa la de esta PC, si la tiene
        config(['tramite.fuentes_del_sistema' => $this->deEstaPc]);
        FuentesConstancia::releer();
        $deEstaPc = app(FuentesConstancia::class)->buscarImpact();
        if ($deEstaPc === null) {
            $this->markTestSkipped('Esta PC no tiene Impact.');
        }
        copy($deEstaPc, "{$this->carpeta}/subidas/impact.ttf");
        config(['tramite.fuentes_del_sistema' => ["{$this->carpeta}/sistema"]]);
        FuentesConstancia::releer();

        $this->artisan('tramite:fuentes', ['--desde' => "{$this->carpeta}/subidas"])
            ->expectsOutputToContain('Copiada Impact')
            ->expectsOutputToContain('La constancia sale con el formato del Word.')
            ->assertSuccessful();

        $this->assertSame("{$this->carpeta}/app/fuentes/impact.ttf", app(FuentesConstancia::class)->impact());
    }
}
