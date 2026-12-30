<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Http\Livewire\ModuloPlataforma\Auth\Login;
use App\Http\Livewire\Tramite\Estudiante\NuevaSolicitud;
use App\Http\Livewire\Tramite\Personal\DetalleExpediente;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Mail\Tramite\CuentaCerradaMail;
use App\Mail\Tramite\ExpedienteAnuladoMail;
use App\Models\Admitido;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\ProgramaDeclarado;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\CuentaNueva;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\ProgramasDeLaEscuela;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * La primera solicitud de una cuenta creada con el registro corto: Secretaría compara sus datos con el récord antes de recibirla, los deja
 * como están ahí o, si son de otra persona, cierra la cuenta. Y quien ya tenía una puede agregar un programa que llevó antes de SIEPG.
 */
class CuentaNuevaTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaCuentas;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Mail::fake();
    }

    public function test_se_compara_con_el_record_una_sola_vez(): void
    {
        $cuenta = $this->cuentaNueva();
        $primera = $this->solicitudDe($cuenta);

        $this->ve($primera)
            ->assertSee('Cuenta nueva: comprueba sus datos')
            ->assertSee('Lo que escribió al registrarse')
            ->assertSee('Nadia Prueba Ríos')
            ->assertSee('0009901X')
            ->assertSee('No está en la lista de la Escuela')
            ->call('recibir')
            ->assertSee('Recibiste la solicitud');
        $this->assertSame(EstadoExpediente::RevisionAcademica, $primera->fresh()->estado);
        $declarado = ProgramaDeclarado::query()->where('id_persona', $cuenta->id_persona)->sole();
        $this->assertSame((int) $this->secretaria->id_usuario, (int) $declarado->comprobado_por);
        $this->assertStringContainsString('confirmó los datos de su cuenta nueva', $primera->movimientos()->where('accion', AccionMovimiento::Recibir->value)->sole()->descripcion);

        $this->ve($this->solicitudDe($cuenta))
            ->assertDontSee('Cuenta nueva')
            ->assertSee('Comprueba el pago y los documentos');
    }

    public function test_sigue_hasta_su_constancia_con_el_programa_y_el_codigo_que_declaro(): void
    {
        $expediente = $this->flujo->emitir($this->revisado($this->solicitudDe($this->cuentaNueva())), $this->secretaria, $this->record());

        $constancia = app(ConstanciaPdf::class)->vista($expediente->fresh()->constancia)->render();
        $this->assertStringContainsString('PRUEBA RÍOS, NADIA', $constancia);
        $this->assertStringContainsString('0009901X', $constancia);
        $this->assertNull($expediente->id_admitido);
        // También se le busca por ese código
        $this->assertTrue(Expediente::query()->buscar('0009901X')->whereKey($expediente->getKey())->exists());
    }

    public function test_sin_su_codigo_o_su_programa_no_se_recibe(): void
    {
        $sinCodigo = $this->solicitudDe($this->cuentaNueva(['codigo' => null]));
        $this->ve($sinCodigo)
            ->assertSee('Cuenta nueva: falta su código')
            ->assertSee('Completar sus datos')
            ->assertDontSee('Recibir y enviar a Coordinación');
        $this->rechaza('Falta su código: complétalo antes de recibir la solicitud.', fn () => $this->flujo->recibir($sinCodigo, $this->secretaria));

        $sinNada = $this->solicitudDe($this->cuentaNueva(['numero_documento' => '41990002', 'correo' => 'otra@registro.test', 'codigo' => null, 'programa_escrito' => 'Maestría que ya no existe']));
        $this->ve($sinNada)->assertSee('Cuenta nueva: faltan su programa y su código')->assertSee('Maestría que ya no existe');
        $this->rechaza('Faltan su programa y su código: complétalos antes de recibir la solicitud.', fn () => $this->flujo->recibir($sinNada, $this->secretaria));

        $this->ve($sinNada)
            ->call('abrir', 'corregir-datos')
            ->set('cuenta.programa', (string) array_key_first(ProgramasDeLaEscuela::nombres()))
            ->set('cuenta.codigo', '0009902x')
            ->call('enviar')->assertHasNoErrors()
            ->assertSee('Sus datos ya están completos')
            ->call('recibir')->assertSee('Recibiste la solicitud');
        $this->assertSame('0009902X', $sinNada->fresh()->programaDeclarado->codigo);
    }

    public function test_secretaria_deja_sus_datos_como_en_el_record(): void
    {
        $this->cuentaNueva(['numero_documento' => '41990009', 'correo' => 'otra@registro.test']);
        $cuenta = $this->cuentaNueva(['apellido_materno' => 'Nunez']);
        $expediente = $this->solicitudDe($cuenta);
        $pago = $expediente->pago;

        $pagina = $this->ve($expediente)
            ->call('abrir', 'corregir-datos')
            ->assertSee('Corrige los datos de Nadia')
            ->assertSet('cuenta.materno', 'Nunez')
            ->set('cuenta.numero', '41990009')->set('cuenta.codigo', '')->set('cuenta.nombres', 'N4dia')
            ->call('enviar')
            ->assertHasErrors(['cuenta.numero', 'cuenta.codigo', 'cuenta.nombres'])
            ->assertSee('Ya es el de otra persona en SIEPG.')
            ->set('cuenta.numero', '4199-0003')->set('cuenta.codigo', '0009901X')->set('cuenta.nombres', 'Nadia')->set('cuenta.materno', 'Núñez')
            ->call('enviar')->assertHasNoErrors()
            ->assertSee('Sus datos ya están corregidos')
            ->assertSee('escribió «Nadia Prueba Nunez»');

        $persona = $cuenta->persona->fresh();
        $this->assertSame(['PRUEBA NÚÑEZ NADIA', '41990003'], [$persona->nombre_completo, $persona->numero_documento]);
        // SIEPG busca los pagos por el número: el suyo la sigue
        $this->assertSame('41990003', $pago->fresh()->pago_documento);

        $movimiento = $expediente->movimientos()->where('accion', AccionMovimiento::CorregirDatos->value)->sole();
        $this->assertStringContainsString('el apellido materno decía «Nunez» y el DNI decía «41990001»', $movimiento->descripcion);
        $this->en($cuenta);
        $this->get(route('tramite.estudiante.expediente', $expediente))->assertOk()->assertSee('corrigió tu apellido materno y tu DNI.');

        // Guardar sin cambiar nada no deja otra línea
        $this->ve($expediente)->call('abrir', 'corregir-datos')->call('enviar')->assertHasNoErrors();
        $this->assertSame(1, $expediente->movimientos()->where('accion', AccionMovimiento::CorregirDatos->value)->count());

        $pagina->call('recibir')->assertSee('Recibiste la solicitud');
        $this->rechaza('Sus datos ya se comprobaron.', fn () => $this->flujo->corregirDatos($this->solicitudDe($cuenta), $this->secretaria, []));
    }

    public function test_no_confirma_lo_que_cambio_mientras_lo_comparaba(): void
    {
        $expediente = $this->solicitudDe($this->cuentaNueva());
        $pagina = $this->ve($expediente);

        $this->travel(1)->minutes();
        $this->flujo->corregirDatos($expediente, $this->secretaria, ['codigo' => '0009903X'] + CuentaNueva::de($expediente->fresh())->datos());

        $pagina->call('recibir')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_contains($datos['mensaje'], 'se corrigieron mientras los comparabas'))
            ->assertSee('0009903X');
        $this->assertSame(EstadoExpediente::Registrado, $expediente->fresh()->estado);
        $pagina->call('recibir')->assertSee('Recibiste la solicitud');
    }

    public function test_si_el_record_es_de_otra_persona_se_cierra_la_cuenta(): void
    {
        $codigo = $this->enLaLista('0009901X', 'PRUEBA RIOS NADIA');
        $cuenta = $this->cuentaNueva(['id_codigo_estudiante' => $codigo->getKey(), 'clave' => 'una-clave-de-prueba']);
        $this->assertSame(0, (int) $codigo->fresh()->codigo_estudiante_estado);
        [$primera, $segunda] = [$this->solicitudDe($cuenta), $this->solicitudDe($cuenta)];
        $motivo = 'El récord académico que adjuntaste es de otra persona.';

        $this->ve($primera)
            ->call('abrir', 'cerrar-cuenta')
            ->assertSee('Se cierran también sus dos solicitudes, y no se puede deshacer.')
            ->assertSee('nadia@registro.test')
            ->set('texto', 'Corto')->call('enviar')->assertHasErrors('texto')
            ->set('texto', $motivo)->call('enviar')->assertHasNoErrors()
            ->assertSee('Cerraste la cuenta de Nadia')
            ->assertSee('Sus dos solicitudes quedaron anuladas');

        foreach ([$primera, $segunda] as $solicitud) {
            $this->assertSame([EstadoExpediente::Anulado, $motivo], [$solicitud->fresh()->estado, $solicitud->fresh()->motivo_anulacion]);
        }

        // Un solo correo, con las dos
        Mail::assertNotSent(ExpedienteAnuladoMail::class);
        $correo = Mail::sent(CuentaCerradaMail::class)->sole();
        $correo->assertTo('nadia@registro.test');
        $correo->assertSeeInOrderInHtml(['los expedientes', $primera->codigo, $segunda->codigo, 'se anularon', "«{$motivo}»", 'Tus pagos siguen registrados.']);

        // Ya no puede ingresar; el porqué se le dice solo a quien sabe su contraseña
        $this->assertNull(UsuarioEstudiante::query()->find($cuenta->getKey()));
        $ingresar = fn (string $clave) => Livewire::test(Login::class)->set('usuario', 'nadia@registro.test')->set('password', $clave)->call('ingresar_plataforma');
        $ingresar('otra-cualquiera')->assertDontSee('Esta cuenta se cerró')->assertSee('El correo o la contraseña no son correctos');
        $ingresar('una-clave-de-prueba')->assertSee('Esta cuenta se cerró');
        $this->assertGuest(AccesoEstudiante::GUARD);

        // El número y el código quedan libres para su titular; la ficha y sus expedientes, no se borran
        $this->assertNull(RegistroDeCuenta::conNumero('41990001'));
        $this->assertStringStartsWith('41990001 (cuenta cerrada', $cuenta->persona->fresh()->numero_documento);
        $this->assertSame(1, (int) $codigo->fresh()->codigo_estudiante_estado);
        $this->assertNotSame($cuenta->id_persona, $this->cuentaNueva()->id_persona);
        $this->ve($primera)->assertSee('DNI 41990001')->assertDontSee('(cuenta cerrada');
    }

    public function test_con_una_sola_solicitud_el_correo_habla_de_una(): void
    {
        $expediente = $this->solicitudDe($this->cuentaNueva());

        $this->flujo->cerrarCuenta($expediente, $this->secretaria, 'No encontramos que hayas estudiado en la Escuela con estos datos.');

        Mail::sent(CuentaCerradaMail::class)->sole()->assertSeeInOrderInHtml(['el expediente', $expediente->codigo, 'se anuló', 'Tu pago de S/ 70.00 sigue registrado.']);
    }

    public function test_solo_secretaria_y_solo_mientras_nadie_la_comprueba(): void
    {
        $cuenta = $this->cuentaNueva();
        $expediente = $this->solicitudDe($cuenta);
        $puede = fn (Usuario $usuario, Expediente $e) => [Gate::forUser($usuario)->allows('corregirDatos', $e->fresh()), Gate::forUser($usuario)->allows('cerrarCuenta', $e->fresh())];

        $this->assertSame([true, true], $puede($this->secretaria, $expediente));
        $this->assertSame([false, false], $puede($this->coordinador, $expediente));
        $this->assertSame([false, false], $puede($this->contable, $expediente));

        // Observada al recibir se puede cerrar, pero no corregir: el récord que tiene es el que se le pidió cambiar
        $this->flujo->observarRecepcion($expediente, $this->secretaria, 'El récord está cortado.', ['record']);
        $this->assertSame([false, true], $puede($this->secretaria, $expediente));

        $otra = $this->solicitudDe($cuenta);
        $this->flujo->recibir($otra, $this->secretaria);
        $this->assertSame([false, false], $puede($this->secretaria, $expediente));
        $this->rechaza('Esta cuenta ya se comprobó', fn () => $this->flujo->cerrarCuenta($expediente->fresh(), $this->secretaria, 'El récord es de otra persona.'));

        // La de alguien que ya estaba en SIEPG no se cierra desde aquí
        $this->assertSame([false, false], $puede($this->secretaria, $this->registrar()));
    }

    public function test_quien_ya_tenia_cuenta_agrega_un_programa_que_llevo_antes(): void
    {
        $suyos = Estudios::dePersona($this->estudiante->id_persona);
        $nuevo = collect(ProgramasDeLaEscuela::nombres())->keys()->first(fn (int $id) => $suyos->every(fn (Estudios $uno) => ! ProgramasDeLaEscuela::mismo($uno->programa?->id_programa, $id)));
        $pago = $this->pago();
        $this->en($this->estudiante);

        $pagina = Livewire::test(NuevaSolicitud::class)
            ->call('elegirTipo', $this->egresado->getKey())->call('continuar')
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))->set('archivos.record', $this->pdf('record.pdf'))
            ->assertSee('¿Es de otro programa?')
            ->call('deOtroPrograma')
            ->assertSee('¿De qué programa?')
            ->assertSee('elige tu programa y el año en que ingresaste')
            ->call('continuar')->assertSet('paso', 2)
            ->set('otro.programa', (string) ProgramasDeLaEscuela::enLaLista($suyos->first()->programa->id_programa))->assertSee('Ese ya está en tu cuenta: elígelo arriba.')
            ->set('otro.programa', (string) $nuevo)->set('otro.ingreso', '2012')->set('otro.codigo', '12')
            ->call('continuar')->assertHasErrors('otro.codigo')
            ->set('otro.codigo', '')->call('continuar')->assertHasNoErrors()->assertSet('paso', 3)
            ->call('enviar')->assertHasNoErrors();
        $expediente = Expediente::query()->where('id_pago', $pago->id_pago)->firstOrFail();
        $pagina->assertRedirect(route('tramite.estudiante.expediente', $expediente));
        $this->assertNull($expediente->id_admitido);
        $this->assertFalse($expediente->programaDeclarado->cuenta_nueva);

        // Secretaría comprueba solo el programa: lo demás ya estaba en SIEPG
        $nombre = $this->estudiante->persona->nombre_completo;
        $this->ve($expediente)
            ->assertSee('Programa que agregó: falta su código')
            ->assertDontSee('Cerrar la cuenta')
            ->call('abrir', 'corregir-datos')
            ->assertDontSee('Apellido paterno')
            ->set('cuenta.paterno', 'Otro')->set('cuenta.codigo', '0009904X')
            ->call('enviar')->assertHasNoErrors()
            ->call('recibir')->assertSee('Recibiste la solicitud');
        $this->assertSame($nombre, $this->estudiante->persona->fresh()->nombre_completo);
        $this->assertStringContainsString('confirmó el programa que agregó', $expediente->movimientos()->where('accion', AccionMovimiento::Recibir->value)->sole()->descripcion);

        // La próxima vez tiene más de uno: se le pregunta de cuál, y puede elegir el que agregó
        $agregado = Estudios::dePersona($this->estudiante->id_persona)->first(fn (Estudios $uno) => $uno->declarado !== null);
        $this->pago();
        $this->en($this->estudiante);
        Livewire::test(NuevaSolicitud::class)
            ->call('elegirTipo', $this->egresado->getKey())->call('continuar')
            ->assertSee('¿De qué programa?')
            ->assertSee('Código 0009904X')
            ->set('programa', $agregado->clave())
            ->assertSet('programa', $agregado->clave());
    }

    public function test_con_dos_programas_en_siepg_se_pregunta_de_cual(): void
    {
        $otro = Admitido::query()->where('id_programa_proceso', '!=', $this->admitido->id_programa_proceso)->firstOrFail();
        $segundo = $this->admitido->replicate(['id_admitido'])->fill(['id_programa_proceso' => $otro->id_programa_proceso, 'admitido_codigo' => '0009905X']);
        $segundo->save();
        $this->pago();
        $this->en($this->estudiante);

        Livewire::test(NuevaSolicitud::class)
            ->call('elegirTipo', $this->egresado->getKey())->call('continuar')
            ->assertSee('Tu programa, tu pago y tus documentos')
            ->assertSee('¿De qué programa?')
            ->assertSee('Código 0009905X')
            ->assertSee('Otro que llevé antes')
            ->assertDontSee('¿Es de otro programa?');
    }

    /** Un postulante que estudió antes de SIEPG no figura entre los admitidos, pero también puede necesitar una constancia. */
    public function test_quien_solo_postulo_puede_agregar_el_que_llevo(): void
    {
        $postulante = UsuarioEstudiante::query()->whereHas('persona', fn ($q) => $q->doesntHave('admitido'))->firstOrFail();
        $this->pago(idPersona: $postulante->id_persona);
        $this->en($postulante);

        $this->get(route('tramite.estudiante.nueva'))->assertOk()
            ->assertSee('Podrás pedirlas cuando te admitan')
            ->assertSee(route('tramite.estudiante.nueva', ['programa' => 'otro']), false);
        $this->get(route('tramite.estudiante.nueva', ['programa' => 'otro']))->assertOk()->assertSee('¿Qué constancia necesitas?');

        Livewire::test(NuevaSolicitud::class, ['agrega' => true])
            ->call('elegirTipo', $this->egresado->getKey())->call('continuar')
            ->assertSee('El que llevaste en la Escuela de Posgrado. Lo agregas una vez y queda en tu cuenta.');
    }

    public function test_la_ventanilla_dice_que_su_cuenta_se_cerro(): void
    {
        $expediente = $this->solicitudDe($this->cuentaNueva());
        $this->flujo->cerrarCuenta($expediente, $this->secretaria, 'El récord académico que adjuntaste es de otra persona.');
        $this->actingAs($this->secretaria, AccesoPersonal::GUARD);

        $respuesta = json_encode($this->getJson(route('tramite.personal.ventanilla', ['q' => '41990001']))->assertOk()->json(), JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('Se cerró su cuenta', $respuesta);
        $this->assertStringNotContainsString('(cuenta cerrada', $respuesta);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** El expediente, como lo abre Secretaría. */
    private function ve(Expediente $expediente): TestableLivewire
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($this->secretaria);
        Auth::shouldUse(AccesoPersonal::GUARD);

        return Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh(), 'desde' => 'recepcion']);
    }

    private function en(UsuarioEstudiante $usuario): void
    {
        Auth::guard(AccesoEstudiante::GUARD)->setUser($usuario);
        Auth::shouldUse(AccesoEstudiante::GUARD);
    }

    private function rechaza(string $mensaje, callable $paso): void
    {
        try {
            $paso();
        } catch (TramiteException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());

            return;
        }

        $this->fail("Tenía que rechazarlo: {$mensaje}");
    }
}
