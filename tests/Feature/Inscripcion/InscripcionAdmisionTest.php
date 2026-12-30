<?php

namespace Tests\Feature\Inscripcion;

use App\Http\Livewire\ModuloInscripcion\Gracias;
use App\Http\Livewire\ModuloInscripcion\Registro;
use App\Jobs\ProcessRegistroFichaInscripcion2;
use App\Models\Admision;
use App\Models\CanalPago;
use App\Models\ConceptoPago;
use App\Models\Discapacidad;
use App\Models\EstadoCivil;
use App\Models\Genero;
use App\Models\GradoAcademico;
use App\Models\Inscripcion;
use App\Models\Persona;
use App\Models\ProgramaProceso;
use App\Models\Ubigeo;
use App\Models\Universidad;
use App\Models\UsuarioEstudiante;
use App\Services\Inscripcion\RegistroReciente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * Inscripción a la admisión (/inscripcion/registro). No pide contraseña: con solo un documento no se ven ni se
 * cambian los datos de quien ya está registrado, y la ficha del final (trae sus datos, su usuario y su contraseña
 * inicial) solo la ve quien se acaba de inscribir.
 */
class InscripcionAdmisionTest extends TestCase
{
    use DatabaseTransactions;

    private string $carpeta;

    private ProgramaProceso $programa;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();
        $this->withoutVite();

        // Los archivos se guardan con rutas relativas a public/: aquí van a una carpeta de prueba
        Storage::fake('files_publico');
        $publica = rtrim(Storage::disk('files_publico')->path(''), '/');
        $this->app->usePublicPath($publica);
        $this->carpeta = getcwd();
        chdir($publica);

        $admision = Admision::where('admision_estado', 1)->firstOrFail();
        $admision->forceFill([
            'admision_fecha_inicio_inscripcion' => now()->subDay()->toDateString(),
            'admision_fecha_fin_inscripcion' => now()->addDay()->toDateString(),
        ])->save();
        $this->programa = ProgramaProceso::where('id_admision', $admision->id_admision)
            ->where('programa_proceso_estado', 1)
            ->whereHas('programa_plan', fn ($q) => $q->where('programa_plan_estado', 1))
            ->firstOrFail();
    }

    protected function tearDown(): void
    {
        chdir($this->carpeta);

        parent::tearDown();
    }

    public function test_con_solo_el_documento_no_se_ve_ningun_dato_de_quien_ya_esta_registrado(): void
    {
        [$persona] = $this->registrada();

        $formulario = $this->hastaElPaso3($persona->numero_documento)
            ->assertSee("El documento {$persona->numero_documento} ya está registrado en la Escuela")
            ->assertDontSee('Apellidos Paterno');

        // Ni en la página ni en lo que Livewire manda al navegador
        $enviado = json_encode($formulario->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['apellido_paterno', 'nombre', 'correo', 'celular', 'direccion', 'fecha_nacimiento', 'centro_trabajo'] as $dato) {
            $this->assertStringNotContainsString($persona->$dato, $enviado, $dato);
        }
        $this->assertFalse(method_exists(Registro::class, 'buscar_persona'), 'La búsqueda por documento no vuelve');
    }

    public function test_volver_a_inscribirse_no_cambia_a_la_persona_ni_su_cuenta(): void
    {
        [$persona, $cuenta] = $this->registrada();
        $antes = $persona->fresh()->getAttributes();
        $cuentaAntes = $cuenta->fresh()->getAttributes();

        // Aunque alguien mande otros datos a mano
        $this->hastaElPaso5($this->hastaElPaso3($persona->numero_documento))
            ->assertSee('Ya registrado en la Escuela')
            ->set('paterno', 'OTRO')->set('nombres', 'NOMBRE')->set('email', 'otro@inscripcion.test')->set('celular', '911111111')
            ->set('id_persona', Persona::where('id_persona', '!=', $persona->id_persona)->value('id_persona'))
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion');

        $inscripcion = Inscripcion::where('id_persona', $persona->id_persona)->sole();
        $this->assertSame($this->programa->id_programa_proceso, $inscripcion->id_programa_proceso);
        $this->assertSame($antes, $persona->fresh()->getAttributes());
        $this->assertSame($cuentaAntes, UsuarioEstudiante::where('id_persona', $persona->id_persona)->sole()->getAttributes());
        $this->assertFalse(UsuarioEstudiante::where('usuario_estudiante', 'otro@inscripcion.test')->exists());

        // La ficha trae sus datos y aquí no se sabe si es esa persona: va a su correo y no a la pantalla
        $this->get(route('inscripcion.pdf-email', ['id' => $inscripcion->id_inscripcion]))
            ->assertRedirect(route('inscripcion.gracias', ['id' => $inscripcion->id_inscripcion]));
        Bus::assertDispatchedTimes(ProcessRegistroFichaInscripcion2::class, 1);
        $this->get(route('inscripcion.gracias', ['id' => $inscripcion->id_inscripcion]))
            ->assertOk()
            ->assertSee('ha sido enviada al correo que tiene registrado en la Escuela')
            ->assertSee(route('plataforma.admision'))
            ->assertDontSee('ficha-inscripcion-')
            ->assertDontSee('Descargar ficha de inscripción');
        Livewire::test(Gracias::class, ['id_inscripcion' => $inscripcion->id_inscripcion, 'ver_ficha' => false])
            ->call('descargar_pdf')
            ->assertForbidden();
    }

    public function test_quien_es_nuevo_queda_registrado_y_ve_su_ficha(): void
    {
        $documento = $this->documentoLibre();
        $this->hastaElPaso5($this->hastaElPaso3($documento, $this->susDatos())->assertSee('Apellidos Paterno'))
            ->assertSeeInOrder(['Postulante Nueva,', 'Rosa', 'nueva@inscripcion.test'])
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion');

        $persona = Persona::where('numero_documento', $documento)->sole();
        $this->assertSame('POSTULANTE NUEVA ROSA', $persona->nombre_completo);
        $this->assertSame('nueva@inscripcion.test', $persona->correo);
        $cuenta = UsuarioEstudiante::where('id_persona', $persona->id_persona)->sole();
        $this->assertSame('nueva@inscripcion.test', $cuenta->usuario_estudiante);
        $this->assertTrue(Hash::check($documento, $cuenta->usuario_estudiante_password));

        $id = Inscripcion::where('id_persona', $persona->id_persona)->sole()->id_inscripcion;
        // El correo sale una sola vez aunque recargue
        $this->get(route('inscripcion.pdf-email', ['id' => $id]))->assertRedirect(route('inscripcion.gracias', ['id' => $id]));
        $this->get(route('inscripcion.pdf-email', ['id' => $id]))->assertRedirect(route('inscripcion.gracias', ['id' => $id]));
        Bus::assertDispatchedTimes(ProcessRegistroFichaInscripcion2::class, 1);
        $this->get(route('inscripcion.gracias', ['id' => $id]))
            ->assertOk()
            ->assertSee(Inscripcion::find($id)->inscripcion_ficha_url)
            ->assertSee('Descargar ficha de inscripción');
        Livewire::test(Gracias::class, ['id_inscripcion' => $id, 'ver_ficha' => true])
            ->call('descargar_pdf')
            ->assertFileDownloaded('ficha-inscripcion-postulante-nueva-rosa.pdf');
    }

    public function test_un_correo_que_ya_tiene_cuenta_no_sirve_para_otra_persona(): void
    {
        [, $cuenta] = $this->registrada();
        $documento = $this->documentoLibre();

        $formulario = $this->hastaElPaso3($documento, ['email' => $cuenta->usuario_estudiante] + $this->susDatos())
            ->call('paso_4')
            ->assertSet('paso', 3)
            ->assertHasErrors('email')
            ->assertSee('Este correo ya tiene una cuenta en la Escuela');

        // Ni cambiándolo a mano al final
        $this->hastaElPaso5($formulario->set('email', 'nueva@inscripcion.test'))
            ->set('email', $cuenta->usuario_estudiante)
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion')
            ->assertDispatchedBrowserEvent('registro_inscripcion');

        $this->assertFalse(Persona::where('numero_documento', $documento)->exists());
        $this->assertSame($cuenta->usuario_estudiante_password, $cuenta->fresh()->usuario_estudiante_password);
    }

    public function test_la_ficha_de_otra_persona_no_se_abre_cambiando_el_numero(): void
    {
        $ajena = Inscripcion::whereNotNull('inscripcion_ficha_url')->orderBy('id_inscripcion')->firstOrFail()->id_inscripcion;
        $propia = Inscripcion::whereNotNull('inscripcion_ficha_url')->orderByDesc('id_inscripcion')->firstOrFail()->id_inscripcion;

        foreach ([false, true] as $acabaDeInscribirse) {
            if ($acabaDeInscribirse) {
                RegistroReciente::recordar(RegistroReciente::INSCRIPCION, ['id_inscripcion' => $propia, 'ver_ficha' => true]);
            }
            $this->get(route('inscripcion.gracias', ['id' => $ajena]))->assertRedirect(route('plataforma.login'));
            $this->get(route('inscripcion.pdf-email', ['id' => $ajena]))->assertRedirect(route('plataforma.login'));
        }
        Bus::assertNotDispatched(ProcessRegistroFichaInscripcion2::class);

        // La suya la ve por un rato
        $this->get(route('inscripcion.gracias', ['id' => $propia]))->assertOk();
        $this->travel(RegistroReciente::MINUTOS + 1)->minutes();
        $this->get(route('inscripcion.gracias', ['id' => $propia]))->assertRedirect(route('plataforma.login'));

        // Y desde la página no se cambia de quién es
        foreach (['id_inscripcion' => $ajena, 'ver_ficha' => true] as $campo => $valor) {
            Livewire::test(Gracias::class, ['id_inscripcion' => $propia, 'ver_ficha' => false])
                ->set($campo, $valor)
                ->assertForbidden();
        }
    }

    public function test_una_persona_se_inscribe_una_sola_vez_en_el_proceso(): void
    {
        [$persona] = $this->registrada();
        $this->hastaElPaso5($this->hastaElPaso3($persona->numero_documento))
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion');
        $voucher = Inscripcion::where('id_persona', $persona->id_persona)->sole()->pago->pago_voucher_url;
        $guardado = Storage::disk('files_publico')->get($voucher);
        $this->assertNotEmpty($guardado);

        // Se lo dice en el paso 1, antes de que vuelva a subir todo
        $this->paso1($persona->numero_documento)
            ->call('paso_2')
            ->assertSet('paso', 1)
            ->assertDispatchedBrowserEvent('registro_inscripcion', fn ($evento, $datos) => str_contains($datos['text'], 'ya tiene una inscripción en este proceso'));

        // Y tampoco entra poniendo ese documento al final: los archivos de la primera siguen siendo los suyos
        $this->hastaElPaso5($this->hastaElPaso3($this->documentoLibre(), $this->susDatos()))
            ->set('documento_identidad', $persona->numero_documento)
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion')
            ->assertDispatchedBrowserEvent('registro_inscripcion');
        $this->assertSame(1, Inscripcion::where('id_persona', $persona->id_persona)->count());
        $this->assertSame($guardado, Storage::disk('files_publico')->get($voucher));
    }

    public function test_al_enviar_el_voucher_tiene_que_seguir_siendo_una_imagen(): void
    {
        $documento = $this->documentoLibre();
        $formulario = $this->hastaElPaso5($this->hastaElPaso3($documento, $this->susDatos()))
            ->set('voucher', UploadedFile::fake()->createWithContent('voucher.php', '<?php echo 1;'))
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion')
            ->assertHasErrors('voucher');

        $this->assertFalse(Persona::where('numero_documento', $documento)->exists());
        $this->assertSame([], Storage::disk('files_publico')->allFiles());

        // Una imagen con otro nombre se guarda con la extensión de una imagen
        $formulario->set('voucher', UploadedFile::fake()->createWithContent('voucher.html', UploadedFile::fake()->image('voucher.jpg')->get()))
            ->call('registrar_inscripcion')
            ->assertHasNoErrors();
        $voucher = Inscripcion::whereHas('persona', fn ($q) => $q->where('numero_documento', $documento))->sole()->pago->pago_voucher_url;
        $this->assertSame('voucher-pago.jpg', basename($voucher));
        Storage::disk('files_publico')->assertExists($voucher);
    }

    public function test_la_ficha_dice_su_documento_como_contrasena_solo_si_no_la_ha_cambiado(): void
    {
        [$persona, $cuenta] = $this->registrada();
        $this->hastaElPaso5($this->hastaElPaso3($persona->numero_documento))
            ->set('declaracion_jurada', true)
            ->call('registrar_inscripcion');

        view()->composer('modulo-inscripcion.ficha-inscripcion', function ($vista) use (&$datos) {
            $datos = $vista->getData();
        });
        $this->get(route('inscripcion.pdf-email', ['id' => Inscripcion::where('id_persona', $persona->id_persona)->sole()->id_inscripcion]));
        $ficha = fn () => view('modulo-inscripcion.ficha-inscripcion', $datos)->render();

        $this->assertStringContainsString('La que usted creó', $ficha());

        $cuenta->forceFill(['usuario_estudiante_password' => Hash::make($persona->numero_documento)])->save();
        $this->assertStringNotContainsString('La que usted creó', $ficha());
    }

    /** Alguien que ya está registrado, con su cuenta y una contraseña que cambió. @return array{Persona, UsuarioEstudiante} */
    private function registrada(): array
    {
        $persona = new Persona;
        $persona->forceFill([
            'numero_documento' => $this->documentoLibre(),
            'apellido_paterno' => 'ZUTANILLA',
            'apellido_materno' => 'MENGANO',
            'nombre' => 'FULANITA',
            'nombre_completo' => 'ZUTANILLA MENGANO FULANITA',
            'id_genero' => Genero::value('id_genero'),
            'fecha_nacimiento' => '1987-06-05',
            'direccion' => 'JR. DE PRUEBA 123',
            'celular' => '987600321',
            'correo' => 'fulanita@inscripcion.test',
            'año_egreso' => 2010,
            'especialidad_carrera' => 'CARRERA DE PRUEBA',
            'centro_trabajo' => 'TRABAJO DE PRUEBA',
            'id_tipo_documento' => 1,
            'id_discapacidad' => Discapacidad::value('id_discapacidad'),
            'id_estado_civil' => EstadoCivil::value('id_estado_civil'),
            'id_grado_academico' => GradoAcademico::value('id_grado_academico'),
            'id_universidad' => Universidad::value('id_universidad'),
            'ubigeo_direccion' => Ubigeo::value('id_ubigeo'),
            'pais_direccion' => 'PERU',
            'ubigeo_nacimiento' => Ubigeo::value('id_ubigeo'),
            'pais_nacimiento' => 'PERU',
        ])->save();

        $cuenta = new UsuarioEstudiante;
        $cuenta->forceFill([
            'usuario_estudiante' => $persona->correo,
            'usuario_estudiante_password' => Hash::make('una-que-ya-cambio'),
            'usuario_estudiante_creacion' => now(),
            'usuario_estudiante_estado' => 1,
            'id_persona' => $persona->id_persona,
        ])->save();

        return [$persona, $cuenta->fresh()];
    }

    private function documentoLibre(): string
    {
        do {
            $documento = (string) random_int(90000000, 99999999);
        } while (Persona::withTrashed()->where('numero_documento', $documento)->exists());

        return $documento;
    }

    private function paso1(string $documento, array $datos = []): TestableLivewire
    {
        $concepto = ConceptoPago::whereIn('id_concepto_pago', getIdConceptoPagoInscripcion())->where('concepto_pago_estado', 1)->firstOrFail();

        return Livewire::test(Registro::class, $datos + [
            'tipo_documento' => 1,
            'documento_identidad' => $documento,
            'numero_operacion' => (string) random_int(900000000, 999999999),
            'monto_operacion' => $concepto->concepto_pago_monto,
            'fecha_pago' => now()->toDateString(),
            'canal_pago' => CanalPago::where('canal_pago_estado', 1)->value('id_canal_pago'),
            'concepto_pago' => $concepto->id_concepto_pago,
        ])->set('voucher', UploadedFile::fake()->image('voucher.jpg'));
    }

    private function hastaElPaso3(string $documento, array $datos = []): TestableLivewire
    {
        return $this->paso1($documento, $datos)
            ->call('paso_2')->assertHasNoErrors()->assertSet('paso', 2)
            ->set('modalidad', $this->programa->programa_plan->programa->id_modalidad)
            ->set('programa', $this->programa->id_programa_proceso)
            ->call('paso_3')->assertHasNoErrors()->assertSet('paso', 3);
    }

    /** Lo que escribe alguien nuevo en el paso 3 */
    private function susDatos(): array
    {
        return [
            'paterno' => 'Postulante',
            'materno' => 'Nueva',
            'nombres' => 'Rosa',
            'fecha_nacimiento' => '1990-01-02',
            'genero' => Genero::value('id_genero'),
            'estado_civil' => EstadoCivil::value('id_estado_civil'),
            'grado_academico' => GradoAcademico::value('id_grado_academico'),
            'especialidad_carrera' => 'Educación',
            'discapacidad' => Discapacidad::value('id_discapacidad'),
            'direccion' => 'Jr. Nuevo 456',
            'celular' => '900000111',
            'año_egreso' => 2015,
            'email' => 'nueva@inscripcion.test',
            'universidad' => Universidad::value('id_universidad'),
            'centro_trabajo' => 'Trabajo nuevo',
            'ubigeo_direccion' => Ubigeo::value('id_ubigeo'),
            'ubigeo_nacimiento' => Ubigeo::value('id_ubigeo'),
        ];
    }

    private function hastaElPaso5(TestableLivewire $formulario): TestableLivewire
    {
        $formulario->call('paso_4')->assertHasNoErrors()->assertSet('paso', 4);
        foreach ($formulario->get('expediente_array') as $expediente) {
            $formulario->set("expedientes.{$expediente->id_expediente_admision}", UploadedFile::fake()->create('expediente.pdf', 10, 'application/pdf'));
        }

        return $formulario->call('paso_5')->assertHasNoErrors()->assertSet('paso', 5);
    }
}
