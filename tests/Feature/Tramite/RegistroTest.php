<?php

namespace Tests\Feature\Tramite;

use App\Http\Livewire\ModuloPlataforma\Auth\Login;
use App\Http\Livewire\Tramite\Cuenta\Confirmar;
use App\Http\Livewire\Tramite\Cuenta\Crear;
use App\Mail\Tramite\CodigoDeRegistroMail;
use App\Models\Admitido;
use App\Models\Persona;
use App\Models\Tramite\ProgramaDeclarado;
use App\Models\Tramite\Registro;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\ProgramasDeLaEscuela;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use RuntimeException;
use Tests\TestCase;

/**
 * El registro corto de quien estudió antes de SIEPG: tres pasos y un código a su correo. Hasta que lo confirma no hay nada suyo en las
 * tablas de SIEPG.
 */
class RegistroTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaCuentas;
    use SinNombresRepetidos;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_la_cuenta_existe_recien_cuando_confirma_su_correo(): void
    {
        $this->llenar(['codigo' => '0009901x'])
            ->call('continuar')->assertSet('paso', 2)->assertSee('¿Qué estudiaste?')
            ->call('continuar')->assertSet('paso', 3)->assertSee('¿Cómo te avisamos?')
            ->call('crear')->assertRedirect(route('tramite.cuenta.confirmar'));

        $this->assertNull($this->conNumero('41990001'));
        $this->assertDatabaseMissing('usuario_estudiante', ['usuario_estudiante' => 'nadia@registro.test']);
        $registro = Registro::query()->where('numero_documento', '41990001')->sole();
        $this->assertTrue(Hash::check('una-clave-de-prueba', $registro->clave));
        $this->assertStringNotContainsString($this->codigo(), (string) $registro->verificacion);

        $correo = Mail::sent(CodigoDeRegistroMail::class)->sole();
        $correo->assertTo('nadia@registro.test');
        $correo->assertSeeInHtml(substr($this->codigo(), 0, 3).' '.substr($this->codigo(), 3));

        $this->get(route('tramite.cuenta.confirmar'))->assertOk()->assertSee('nadia@registro.test');
        Livewire::test(Confirmar::class)
            ->set('codigo', $this->codigo())
            ->call('confirmar')
            ->assertRedirect(route('tramite.estudiante.inicio'));

        $persona = $this->conNumero('41990001');
        $this->assertSame('PRUEBA RÍOS NADIA', $persona->nombre_completo);
        $this->assertSame('900000101', $persona->celular);
        $cuenta = UsuarioEstudiante::query()->where('id_persona', $persona->id_persona)->sole();
        $this->assertAuthenticatedAs($cuenta, 'plataforma');
        $declarado = ProgramaDeclarado::query()->where('id_persona', $persona->id_persona)->sole();
        $this->assertSame(['0009901X', 2014, true, null], [$declarado->codigo, $declarado->anio, $declarado->cuenta_nueva, $declarado->comprobado_at]);
        // No pasa por admisión: no sale entre los admitidos ni en sus matrículas
        $this->assertSame(0, Admitido::query()->where('id_persona', $persona->id_persona)->count());
        $this->assertSame(0, Registro::query()->where('numero_documento', '41990001')->count());

        session()->ageFlashData();   // lo que pasa al terminar la petición que confirmó
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertSee('Hola, Nadia.')->assertSee('nadia@registro.test');
        // Solo la primera vez
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertDontSee('nadia@registro.test');
    }

    public function test_cada_campo_dice_que_le_falta(): void
    {
        $this->llenar(['numero' => '4199 000', 'paterno' => '', 'materno' => 'R1os', 'nombres' => '  ', 'sexo' => ''])
            ->call('continuar')
            ->assertSet('paso', 1)
            ->assertSee('Le falta un número: el DNI tiene 8.')
            ->assertSee('Solo lleva letras.')
            ->assertSee('Escríbelos.')
            ->assertSee('Elige una de las dos.')
            ->set('numero', '41.990-001')->set('paterno', 'Prueba')->call('soloUnApellido')->set('nombres', 'Nadia')->set('sexo', '2')
            ->call('continuar')->assertHasNoErrors()->assertSet('numero', '41990001')->assertSet('paso', 2)
            ->set('programa', '')->set('ingreso', '1800')->set('codigo', '12')
            ->call('continuar')->assertSet('paso', 2)->assertHasErrors(['programa', 'ingreso', 'codigo'])
            ->call('escribirPrograma', true)->call('continuar')->assertHasErrors('escrito')
            ->set('escrito', 'Maestría que ya no existe')->set('ingreso', ProgramasDeLaEscuela::ANTES)->set('codigo', '')
            ->call('continuar')->assertHasNoErrors()->assertSet('paso', 3)
            ->set('correo', 'nadia')->set('celular', '90000010')->set('clave', '41990001')
            ->call('crear')->assertHasErrors(['correo', 'celular', 'clave'])
            ->assertSee('Le falta un número: el celular tiene 9.')
            ->assertSee('Elige una que no sea tu número de documento.')
            ->set('correo', ' Nadia@Registro.test ')->set('celular', '+51 900 000 101')->set('clave', 'una-clave-de-prueba')
            ->call('crear')->assertHasNoErrors()->assertRedirect(route('tramite.cuenta.confirmar'));

        $registro = Registro::query()->where('numero_documento', '41990001')->sole();
        $this->assertSame(['', null, 'Maestría que ya no existe', null, null, 'nadia@registro.test', '900000101'], [
            $registro->apellido_materno, $registro->id_programa, $registro->programa_escrito, $registro->anio, $registro->codigo, $registro->correo, $registro->celular,
        ]);
    }

    public function test_quien_tiene_carne_lo_escribe_con_sus_nueve_numeros(): void
    {
        $this->llenar(['numero' => '41990001'])
            ->call('conDocumento', Identidad::CARNE)
            ->call('continuar')->assertSee('Le falta un número: son 9, con los ceros del comienzo.')
            ->set('numero', '000419901')->call('continuar')->assertSet('paso', 2);
    }

    public function test_encuentra_su_codigo_con_su_nombre_y_solo_ve_el_suyo(): void
    {
        $suyo = $this->enLaLista('0009901X', 'PRUEBA RIOS, NADIA');
        $this->enLaLista('0009902X', 'PRUEBA RIOS, NADIA ELENA');

        // Con otras tildes y mayúsculas, y con los apellidos delante, es el mismo
        $this->llenar(['paterno' => 'prueba', 'nombres' => 'NADIA'])
            ->call('continuar')
            ->assertSee('Encontrado')->assertSee('0009901X')->assertDontSee('0009902X')
            ->call('continuar')->call('crear')->assertRedirect();
        $this->confirmar();

        $this->assertSame(0, (int) $suyo->fresh()->codigo_estudiante_estado);
        $this->assertSame($suyo->getKey(), ProgramaDeclarado::query()->where('codigo', '0009901X')->sole()->id_codigo_estudiante);

        // Usado una vez, ya no se le ofrece a nadie más
        $this->llenar(['numero' => '41990002'])->call('continuar')->assertDontSee('Encontrado')->assertSee('No lo encontramos con tu nombre.');
    }

    public function test_con_varios_codigos_a_su_nombre_elige_o_dice_que_no_sabe(): void
    {
        $this->enLaLista('0009901X', 'PRUEBA RIOS NADIA');
        $this->enLaLista('0009902X', 'PRUEBA RIOS NADIA');

        $this->llenar()
            ->call('continuar')->assertSee('Hay dos códigos a tu nombre')
            ->call('continuar')->assertHasErrors('elegido')
            ->set('elegido', '0009999X')->call('continuar')->assertHasErrors('elegido')
            ->set('elegido', Crear::NO_SE)->call('continuar')->assertHasNoErrors()
            ->call('crear')->assertRedirect();
        $this->assertNull(Registro::query()->where('numero_documento', '41990001')->sole()->codigo);
    }

    public function test_si_su_numero_ya_esta_en_siepg_no_crea_otra(): void
    {
        $cuenta = $this->cuentaNueva(['correo' => 'elena.larga@registro.test']);

        $this->llenar()
            ->call('continuar')
            ->assertSee('Ya tienes una cuenta')
            ->assertSee('e•••••@registro.test')
            ->assertDontSee('elena.larga')
            ->assertSee(route('tramite.cuenta.olvide'))
            ->call('corregirNumero')->set('numero', '41990002')->call('continuar')->assertSet('paso', 2);

        // Está en SIEPG, pero sin cuenta: tampoco se crea otra ficha
        $cuenta->delete();
        $this->llenar()->call('continuar')->assertSee('Ya figuras en la Escuela')->assertSee('mesadepartes_epg@unu.edu.pe');

        // Ni saltándose los pasos
        $this->llenar(['correo' => 'otra@registro.test'])->call('crear')->assertNoRedirect();
        $this->assertSame(0, Registro::query()->where('numero_documento', '41990001')->count());
    }

    public function test_un_correo_que_ya_tiene_cuenta_no_sirve(): void
    {
        $this->cuentaNueva(['numero_documento' => '41990009', 'correo' => 'nadia@registro.test']);

        $this->llenar()->call('continuar')->call('continuar')->call('crear')
            ->assertHasErrors('correo')
            ->assertSee(Crear::CORREO_USADO)
            ->assertNoRedirect();
        Mail::assertNothingSent();
    }

    public function test_el_codigo_vence_y_solo_admite_cinco_intentos(): void
    {
        $this->registrarse();
        $bueno = $this->codigo();
        $malo = $bueno === '000000' ? '111111' : '000000';

        $pagina = Livewire::test(Confirmar::class)
            ->call('confirmar')->assertSee('Escribe el código que te enviamos.')
            ->set('codigo', '123')->call('confirmar')->assertSee('Son 6 números.');

        for ($i = 0; $i < RegistroDeCuenta::INTENTOS; $i++) {
            $pagina->set('codigo', $malo)->call('confirmar')->assertHasErrors('codigo');
        }

        $pagina->assertSee('Ya probaste cinco veces')->set('codigo', $bueno)->call('confirmar')->assertHasErrors('codigo');
        $this->assertNull($this->conNumero('41990001'));

        // El siguiente sirve media hora
        $this->travel(2)->minutes();
        $pagina->call('otraVez')->assertSee('Te enviamos otro código.');
        $this->travel(RegistroDeCuenta::MINUTOS)->minutes();
        $pagina->set('codigo', $this->codigo())->call('confirmar')->assertSee('Este código no es correcto o ya venció.');
        $this->travel(2)->minutes();
        $pagina->call('otraVez')->set('codigo', $this->codigo())->call('confirmar')->assertRedirect(route('tramite.estudiante.inicio'));
    }

    public function test_pide_uno_por_minuto_y_corrige_su_correo(): void
    {
        $this->registrarse();
        $primero = $this->codigo();

        $pagina = Livewire::test(Confirmar::class)
            ->call('otraVez')->assertSee('Espera un minuto antes de pedir otro.');
        Mail::assertSent(CodigoDeRegistroMail::class, 1);

        // A la dirección corregida va enseguida, y el de la otra deja de servir
        $pagina->call('corregir', true)->set('correo', 'nadia')->call('guardarCorreo')->assertHasErrors('correo')
            ->set('correo', 'nadia.rios@registro.test')->call('guardarCorreo')->assertHasNoErrors()->assertSet('corrige', false);
        Mail::sent(CodigoDeRegistroMail::class)->last()->assertTo('nadia.rios@registro.test');

        if ($this->codigo() !== $primero) {
            $pagina->set('codigo', $primero)->call('confirmar')->assertHasErrors('codigo');
        }

        $pagina->set('codigo', $this->codigo())->call('confirmar')->assertRedirect();
        $this->assertSame('nadia.rios@registro.test', $this->conNumero('41990001')->correo);
    }

    /** Dos personas pueden empezar con el mismo número; la cuenta es de quien confirma su correo primero. */
    public function test_si_otro_confirma_antes_con_su_numero_se_lo_dice(): void
    {
        $this->registrarse();
        $this->cuentaNueva(['correo' => 'otra@registro.test']);

        Livewire::test(Confirmar::class)
            ->set('codigo', $this->codigo())
            ->call('confirmar')
            ->assertRedirect(route('tramite.cuenta.nueva'));
        $this->assertSame(1, Persona::query()->where('numero_documento', '41990001')->count());
        Livewire::test(Crear::class)->assertSee('Ya tienes una cuenta')->assertSee('o•••••@registro.test');
    }

    public function test_quien_no_confirmo_lo_hace_al_ingresar(): void
    {
        $this->registrarse();
        RegistroDeCuenta::olvidar();
        $this->travel(1)->days();
        $ingresar = fn (string $clave) => Livewire::test(Login::class)->set('usuario', 'nadia@registro.test')->set('password', $clave)->call('ingresar_plataforma');

        // Con otra contraseña no se dice nada de su registro
        $ingresar('otra-cualquiera')->assertSee('El correo o la contraseña no son correctos');
        Mail::assertSent(CodigoDeRegistroMail::class, 1);

        $ingresar('una-clave-de-prueba')->assertRedirect(route('tramite.cuenta.confirmar'));
        Mail::assertSent(CodigoDeRegistroMail::class, 2);
        $this->assertGuest('plataforma');

        Livewire::test(Confirmar::class)
            ->assertSee('Te falta confirmar tu correo')
            ->set('codigo', $this->codigo())->call('confirmar')->assertRedirect(route('tramite.estudiante.inicio'));
    }

    public function test_si_el_correo_no_sale_no_queda_nada(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('sin conexión'));

        $this->llenar()->call('continuar')->call('continuar')->call('crear')
            ->assertNoRedirect()
            ->assertSee('No pudimos enviarte el código.')
            ->assertSet('correo', 'nadia@registro.test');
        $this->assertSame(0, Registro::query()->where('numero_documento', '41990001')->count());
    }

    public function test_las_paginas_son_para_quien_no_ingreso(): void
    {
        $this->get(route('tramite.cuenta.nueva'))->assertOk()->assertSee('Crea tu cuenta');
        // Sin un registro empezado no hay qué confirmar
        $this->get(route('tramite.cuenta.confirmar'))->assertRedirect(route('tramite.cuenta.nueva'));

        $this->actingAs($this->cuentaNueva(), 'plataforma');
        $this->get(route('tramite.cuenta.nueva'))->assertRedirect();
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function llenar(array $datos = []): TestableLivewire
    {
        $datos += [
            'numero' => '41990001', 'paterno' => 'Prueba', 'materno' => 'Ríos', 'nombres' => 'Nadia', 'sexo' => '2',
            'programa' => (string) array_key_first(ProgramasDeLaEscuela::nombres()), 'ingreso' => '2014', 'codigo' => '',
            'correo' => 'nadia@registro.test', 'celular' => '900 000 101', 'clave' => 'una-clave-de-prueba',
        ];
        $pagina = Livewire::test(Crear::class);

        foreach ($datos as $campo => $dato) {
            $pagina->set($campo, $dato);
        }

        return $pagina;
    }

    /** Hasta la página del código. */
    private function registrarse(): void
    {
        $this->llenar()->call('continuar')->call('continuar')->call('crear')->assertRedirect(route('tramite.cuenta.confirmar'));
    }

    private function confirmar(): void
    {
        Livewire::test(Confirmar::class)->set('codigo', $this->codigo())->call('confirmar')->assertRedirect(route('tramite.estudiante.inicio'));
        auth('plataforma')->logout();
    }

    /** El del último correo: va en el asunto ("482 016 es el código…"). */
    private function codigo(): string
    {
        return str_replace(' ', '', substr(Mail::sent(CodigoDeRegistroMail::class)->last()->envelope()->subject, 0, 7));
    }
}
