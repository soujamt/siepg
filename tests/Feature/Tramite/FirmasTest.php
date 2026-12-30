<?php

namespace Tests\Feature\Tramite;

use App\Http\Livewire\Tramite\Personal\Areas;
use App\Http\Livewire\Tramite\Personal\SubirFirma;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\FirmaImagen;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * Firma del responsable de un área: Administración la sube (se le quita el fondo y se recorta), la cambia o la quita.
 * Las imágenes se dibujan aquí mismo: un garabato ficticio sobre papel.
 */
class FirmasTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Storage::fake(AlmacenDocumentos::DISCO);
        $this->contabilidad->update(['id_usuario_responsable' => $this->contable->id_usuario]);
    }

    public function test_solo_administracion_y_solo_areas_que_evaluan(): void
    {
        $secretaria = Area::where('codigo', Area::SECRETARIA)->firstOrFail();

        $this->conSesion($this->administrador())->get(route('tramite.personal.areas.firma', $this->contabilidad))
            ->assertOk()->assertSee('Arrastra aquí la imagen de la firma')->assertSee('Aquí se firma a mano');
        $this->conSesion($this->administrador())->get(route('tramite.personal.areas.firma', $secretaria))->assertNotFound();

        foreach ([$this->secretaria, $this->contable, $this->coordinador] as $usuario) {
            $this->conSesion($usuario)->get(route('tramite.personal.areas.firma', $this->contabilidad))->assertForbidden();
        }

        $this->en($this->contable);
        Livewire::test(SubirFirma::class, ['area' => $this->contabilidad])->assertForbidden();
    }

    public function test_sube_la_firma_sin_fondo_y_la_guarda(): void
    {
        $pantalla = $this->pantalla()
            ->set('imagen', $this->foto())
            ->assertHasNoErrors()
            ->assertSet('datos.fondo', 'quitado')
            ->assertViewHas('vista', fn (?string $vista) => str_starts_with((string) $vista, 'data:image/png;base64,'))
            ->assertViewHas('revision', fn (array $revision) => collect($revision)->every(fn (array $punto) => $punto[0] === true));

        $temporal = $pantalla->get('temporal');
        $this->assertTrue(app(FirmaImagen::class)->existeTemporal($temporal));

        // Recortada a la tinta: más ancha que alta y sin el papel de alrededor
        ['ancho' => $ancho, 'alto' => $alto] = $pantalla->get('datos');
        $this->assertLessThan(1200, $ancho);
        $this->assertGreaterThan($alto * FirmaImagen::BUENA_PROPORCION, $ancho);

        // Sin quitar el fondo, se avisa
        $pantalla->set('quitarFondo', false)
            ->assertSet('datos.fondo', 'conservado')
            ->assertViewHas('revision', fn (array $revision) => $revision[0][0] === false && $revision[0][1] === 'Tiene fondo')
            ->set('quitarFondo', true)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('tramite.personal.areas'));
        $this->assertSame('Se guardó la firma de Carlos Prueba Contabilidad', session('tramite-areas')['titulo']);
        $this->assertSame('Desde ahora, los informes de Contabilidad salen firmados.', session('tramite-areas')['texto']);

        $firma = Firma::query()->where('id_usuario', $this->contable->id_usuario)->firstOrFail();
        $disco = Storage::disk(AlmacenDocumentos::DISCO);
        $disco->assertExists($firma->ruta);
        $this->assertStringStartsWith(FirmaImagen::CARPETA.'/'.$this->contable->id_usuario.'-', $firma->ruta);
        $this->assertSame([], $disco->files(FirmaImagen::TEMPORALES), 'No quedan temporales');

        // PNG con transparencia: la esquina es papel que se quitó
        $png = imagecreatefromstring($disco->get($firma->ruta));
        $this->assertSame(127, (imagecolorat($png, 0, 0) >> 24) & 0x7F);
        $this->assertSame([imagesx($png), imagesy($png)], [$firma->ancho, $firma->alto]);

        $this->pantalla(Areas::class)->assertSee('Firma cargada el')->assertSee('Cambiar firma');

        // Al cambiarla, la anterior se borra
        $this->pantalla()->set('imagen', $this->foto())->call('guardar')->assertHasNoErrors();
        $disco->assertMissing($firma->ruta);
        $this->assertSame(1, Firma::query()->where('id_usuario', $this->contable->id_usuario)->count());
    }

    public function test_rechaza_lo_que_no_sirve(): void
    {
        $this->pantalla()
            ->set('imagen', UploadedFile::fake()->create('firma.pdf', 50, 'application/pdf'))
            ->assertSee('No es PNG ni JPG.')
            ->set('imagen', UploadedFile::fake()->create('firma-escaneada.jpg', 3482, 'image/jpeg'))
            ->assertSee('firma-escaneada.jpg')
            ->assertSee('Pesa 3.4 MB y el máximo es 2 MB.')
            ->assertSee('Recórtala a la firma o guárdala más liviana.')
            ->set('imagen', UploadedFile::fake()->createWithContent('firma.png', 'esto no es una imagen'))
            ->assertSee('No se pudo leer.')
            ->set('imagen', $this->foto(400, 150))
            ->assertSee('400 × 150 px')
            ->assertSee('Es muy pequeña: el mínimo es 600 × 200 px.')
            ->set('imagen', $this->foto(1200, 400, false))
            ->assertSee('No encontramos la firma en la imagen')
            ->assertDontSee('la página entera')
            ->set('imagen', $this->foto(1240, 1754, false))
            ->assertSee('1240 × 1754 px · la página entera')
            ->assertSet('temporal', null)
            ->assertSet('imagen', null)
            // Una que sirve borra el aviso
            ->set('imagen', $this->foto())
            ->assertSet('problema', [])
            ->assertSee('Se quitó el fondo')
            // Y otra que no sirve descarta la preparada: era para reemplazarla
            ->set('imagen', $this->foto(400, 150))
            ->assertSet('temporal', null)
            ->assertSee('Es muy pequeña');

        $this->assertSame([], Storage::disk(AlmacenDocumentos::DISCO)->allFiles());
    }

    public function test_sin_responsable_no_se_guarda(): void
    {
        $pantalla = $this->pantalla()->set('imagen', $this->foto());
        $this->contabilidad->update(['id_usuario_responsable' => null]);

        $pantalla->call('guardar')
            ->assertNoRedirect()
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'warning')
            ->assertSet('temporal', null)
            ->assertSee('aún no tiene responsable');
        $this->assertFalse(Firma::query()->where('id_usuario', $this->contable->id_usuario)->exists());
        $this->assertSame([], Storage::disk(AlmacenDocumentos::DISCO)->allFiles(), 'La imagen preparada se descarta');
    }

    public function test_quita_la_firma_y_solo_administracion_la_ve(): void
    {
        $this->pantalla()->set('imagen', $this->foto())->call('guardar');
        $firma = Firma::query()->where('id_usuario', $this->contable->id_usuario)->firstOrFail();

        $respuesta = $this->conSesion($this->administrador())->get(route('tramite.personal.firma', $firma))->assertOk();
        $this->assertSame('image/png', $respuesta->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        $this->conSesion($this->contable)->get(route('tramite.personal.firma', $firma))->assertForbidden();

        $this->pantalla()
            ->assertSee('Firma actual')->assertSee('Cambiarla por otra')
            ->call('quitarFirma')
            ->assertNoRedirect()
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['mensaje'] === 'Se quitó la firma de Carlos Prueba Contabilidad. Sus informes se firmarán a mano.')
            ->assertDontSee('Firma actual')->assertSee('Aquí se firma a mano');
        $this->assertNull($firma->fresh());
        Storage::disk(AlmacenDocumentos::DISCO)->assertMissing($firma->ruta);

        $this->pantalla()->call('quitarFirma')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'info');
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function pantalla(string $componente = SubirFirma::class): TestableLivewire
    {
        $this->en($this->administrador());

        return $componente === SubirFirma::class
            ? Livewire::test(SubirFirma::class, ['area' => $this->contabilidad])
            : Livewire::test($componente);
    }

    /**
     * Foto de una firma ficticia: un garabato en tinta azul sobre papel crema con una sombra en una esquina.
     * Sin tinta, es una hoja en blanco.
     */
    private function foto(int $ancho = 1200, int $alto = 400, bool $tinta = true): UploadedFile
    {
        $imagen = imagecreatetruecolor($ancho, $alto);

        for ($y = 0; $y < $alto; $y++) {
            // Papel que se oscurece hacia abajo, como en una foto con poca luz
            $tono = (int) round(240 - 30 * $y / $alto);
            imageline($imagen, 0, $y, $ancho - 1, $y, imagecolorallocate($imagen, $tono, $tono - 2, $tono - 8));
        }

        if ($tinta) {
            $azul = imagecolorallocate($imagen, 25, 40, 110);
            imagesetthickness($imagen, 7);
            $centro = (int) ($alto / 2);

            for ($x = (int) ($ancho * .2); $x < $ancho * .8; $x += 4) {
                $y = $centro + (int) (sin($x / 38) * $alto * .18 + cos($x / 17) * $alto * .05);
                imagefilledellipse($imagen, $x, $y, 9, 9, $azul);
            }
            imageline($imagen, (int) ($ancho * .25), $centro + (int) ($alto * .22), (int) ($ancho * .75), $centro + (int) ($alto * .16), $azul);
        }

        ob_start();
        imagejpeg($imagen, null, 90);
        $contenido = ob_get_clean();
        imagedestroy($imagen);

        return UploadedFile::fake()->createWithContent('firma.jpg', $contenido);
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
