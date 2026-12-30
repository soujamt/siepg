<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Livewire\Tramite\Estudiante\DetalleExpediente;
use App\Http\Livewire\Tramite\Estudiante\MisTramites;
use App\Http\Livewire\Tramite\Estudiante\NuevaSolicitud;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Admitido;
use App\Models\Persona;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\Pendientes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * El trámite visto por el estudiante: la primera vez, la solicitud en tres pasos, lo que le espera en Mis trámites y su expediente en
 * cada estado, con lo que puede hacer ahí mismo.
 */
class EstudianteTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Tipo::query()->whereKeyNot($this->egresado->getKey())->update(['activo' => false]);
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    /* ------------------------------------------------------------------ Páginas */

    public function test_las_paginas_son_solo_de_su_dueno(): void
    {
        $expediente = $this->registrar();

        $this->conSesion($this->estudiante);
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertSee($expediente->codigo);
        $this->get(route('tramite.estudiante.nueva'))->assertOk()->assertSee('Constancia de egresado');
        $this->get(route('tramite.estudiante.expediente', $expediente))->assertOk()->assertSee('Secretaría Académica está revisando tu solicitud');

        $this->conSesion($this->otroEstudiante);
        $this->get(route('tramite.estudiante.expediente', $expediente))->assertNotFound();
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertDontSee($expediente->codigo);
        $this->ve($expediente, $this->otroEstudiante)->assertNotFound();
        $this->misTramites($this->otroEstudiante)->call('corregir', $expediente->getKey())->assertSet('corrigiendo', null);
    }

    public function test_la_primera_vez_ve_lo_que_puede_pedir_y_como_sigue(): void
    {
        $this->sinSolicitudes($this->otroEstudiante);
        Admitido::query()->where('id_persona', $this->otroEstudiante->id_persona)->existsOr(
            fn () => $this->markTestSkipped('El otro estudiante de prueba no tiene un programa en la base local.'));

        $this->misTramites($this->otroEstudiante)
            ->assertSee('¿Qué constancia necesitas?')
            ->assertSee('Constancias que puedes pedir')
            ->assertSee(route('tramite.estudiante.nueva', ['tipo' => $this->egresado->id_tramite_tipo]), false)
            ->assertSee($this->egresado->nombre)
            ->assertSee('S/ 70.00')
            ->assertSeeInOrder(['La pides aquí', 'La revisan tres oficinas', 'La firma el director', 'La recoges']);

        // Si la Escuela no ofrece ninguna, se lo dice y a quién escribir
        $this->egresado->update(['activo' => false]);
        $this->misTramites($this->otroEstudiante)
            ->assertSee('Todavía no se pueden pedir constancias en línea')
            ->assertSee('mesadepartes_epg@unu.edu.pe')
            ->assertDontSee('Constancias que puedes pedir');
        $this->solicitud($this->otroEstudiante)
            ->assertSee('Todavía no se pueden pedir constancias en línea')
            ->assertDontSee('Continuar');
    }

    public function test_quien_no_ingreso_a_un_programa_no_puede_pedir(): void
    {
        $sinPrograma = UsuarioEstudiante::query()->whereNotIn('id_persona', Admitido::query()->select('id_persona'))->firstOrFail();

        $this->misTramites($sinPrograma)->assertSee('Podrás pedirlas cuando te admitan')->assertDontSee('Constancias que puedes pedir');
        $this->solicitud($sinPrograma)->assertSee('Podrás pedirlas cuando te admitan')->assertDontSee('Continuar');
    }

    /* ------------------------------------------------------------------ Nueva solicitud */

    public function test_registra_su_solicitud_paso_a_paso(): void
    {
        $pago = $this->pago();

        // 1. Con una sola constancia, ya viene elegida y dice lo que va a necesitar
        $solicitud = $this->solicitud()
            ->assertSet('idTipo', $this->egresado->id_tramite_tipo)
            ->assertSee('Lo que necesitas para la constancia de egresado')
            ->assertSee('Tienes 1 disponible')
            ->call('continuar')
            ->assertSet('paso', 2)
            ->assertDispatchedBrowserEvent('tramite-enfocar', fn ($evento, $datos) => $datos['id'] === 'paso-titulo');

        // 2. Dice qué falta y no avanza sin eso
        $solicitud->assertSee('Operación '.$pago->pago_operacion)
            ->assertSee('1 de 3 listos')
            ->assertSee('faltan la solicitud simple y el récord académico')
            ->assertSee('Para continuar, adjunta tu solicitud simple y tu récord académico.')
            ->call('continuar')
            ->assertSet('paso', 2)
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))
            ->assertSee('2 de 3 listos')
            ->assertSee('falta el récord académico')
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->assertSee('3 de 3 listos')
            ->call('continuar')
            ->assertSet('paso', 3);

        // 3. Revisa todo; atrás conserva lo que adjuntó
        $solicitud->assertSee('Revisa y envía')
            ->assertSee('record.pdf')
            // El nombre lo corrige la Escuela; en Mi perfil solo cambia su correo y su celular
            ->assertSee('mailto:mesadepartes_epg@unu.edu.pe', false)
            ->assertSee('Tu correo y tu celular los cambias en')
            ->call('atras')
            ->assertSet('paso', 2)
            ->assertSee('3 de 3 listos')
            ->call('continuar')
            ->set('finalidad', str_repeat('x', 151))
            ->call('enviar')
            ->assertHasErrors(['finalidad' => 'max'])
            ->set('finalidad', 'Para mi trámite de examen de subsanación.')
            ->call('enviar')
            ->assertHasNoErrors();

        $expediente = Expediente::query()->where('id_pago', $pago->id_pago)->firstOrFail();
        $solicitud->assertRedirect(route('tramite.estudiante.expediente', $expediente));
        $this->assertTrue(session()->has('tramite-enviada'));
        $this->assertSame('Examen de subsanación', $expediente->finalidad);
        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado);
        $this->assertSame(['record', 'solicitud'], $expediente->documentos->map->requisito->pluck('codigo')->sort()->values()->all());

        // El pago ya se usó: no queda otro para una nueva solicitud
        $this->solicitud()->assertSee('Aún no tienes uno')->call('continuar')->assertSee('Primero, tu pago')->assertSee('Ir a Mis pagos')
            ->call('continuar')->assertSet('paso', 2);
    }

    public function test_el_archivo_que_no_sirve_dice_por_que_en_su_fila(): void
    {
        $this->pago();
        $this->solicitud()->call('continuar')
            ->set('archivos.record', UploadedFile::fake()->create('foto del record.jpg', 300, 'image/jpeg'))
            ->assertSet('archivos.record', null)
            ->assertSee('foto del record.jpg')
            ->assertSee('No es un PDF.')
            ->assertSee('el récord académico no es un PDF')
            ->assertSee('cambia el récord académico')
            ->set('archivos.record', $this->pdf('record.pdf', 7400))
            ->assertSee('Pesa 7.2 MB y el máximo es 5 MB.')
            ->assertDontSee('No es un PDF.')
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->assertDontSee('el máximo es')
            ->assertSee('2 de 3 listos')
            // Lo que no pide la constancia no se guarda
            ->set('archivos.otro', $this->pdf('otro.pdf'))
            ->assertSet('archivos.otro', null)
            // Al volver, lo que servía sigue ahí
            ->call('atras')
            ->call('elegirTipo', $this->egresado->id_tramite_tipo)
            ->call('continuar')
            ->assertSee('2 de 3 listos');
    }

    public function test_un_pago_que_todavia_no_puede_usar_no_se_pide_otra_vez(): void
    {
        $this->pago(verificacion: 1);
        $this->solicitud()
            ->assertSee('El tuyo está por validar')
            ->call('continuar')
            ->assertSee('Falta que Contabilidad valide tu pago')
            ->assertSee('Registraste uno de S/ 70.00')
            ->assertDontSee('Primero, tu pago');

        // Pagó cuando costaba menos
        $corto = $this->pago(monto: 50);
        $this->assertTrue($corto->is($this->flujo->pagoSinPoderUsar($this->estudiante, $this->egresado)));
        $this->solicitud()
            ->assertSee('El tuyo ya no alcanza')
            ->call('continuar')
            ->assertSee('Tu pago ya no alcanza')
            ->assertSee('Pagaste S/ 50.00')
            ->assertSee('contabilidad_epg@unu.edu.pe');
    }

    public function test_con_varios_pagos_elige_cual_usa(): void
    {
        $primero = $this->pago();
        $segundo = $this->pago();

        $solicitud = $this->solicitud()
            ->assertSee('Tienes 2 disponibles')
            ->call('continuar')
            ->assertSee('¿Con qué pago?')
            ->assertSee('El otro te queda para la próxima.')
            ->assertSet('idPago', $segundo->id_pago)
            ->set('idPago', $primero->id_pago)
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->call('continuar')
            ->assertSee('Operación '.$primero->pago_operacion);

        // Mientras la revisaba, usó ese pago en otra pestaña: no se envía con otro sin que lo vea
        $this->registrar($primero);
        $solicitud->call('enviar')
            ->assertNoRedirect()
            ->assertSet('paso', 2)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_starts_with($datos['mensaje'], 'Algo cambió desde que la llenaste.'))
            ->assertSet('idPago', $segundo->id_pago);
        $this->assertFalse(Expediente::query()->where('id_pago', $segundo->id_pago)->exists());
    }

    public function test_antes_de_enviar_ve_el_nombre_que_imprimira_la_constancia(): void
    {
        $this->pago();
        // Así quedó quien cambió su nombre en Mi perfil: esa pantalla nunca tocó «nombre_completo»
        $this->estudiante->persona->forceFill([
            'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'RAMÍREZ', 'nombre' => 'ROSA ELENA',
            'nombre_completo' => 'OTRO NOMBRE GUARDADO',
        ])->save();

        $this->solicitud($this->estudiante->fresh())
            ->call('continuar')
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->call('continuar')
            ->assertSet('paso', 3)
            ->assertSee('Rosa Elena Quispe Ramírez')
            ->assertDontSee('Otro Nombre Guardado');
    }

    /* ------------------------------------------------------------------ Mis trámites */

    public function test_mis_tramites_dice_por_donde_va_y_corrige_ahi_mismo(): void
    {
        $this->sinSolicitudes($this->estudiante);
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        $this->misTramites()
            ->assertSee('Paso 3 de 7 · revisión académica en Coordinación')
            ->assertDontSee('Corregir');

        $this->flujo->observar($expediente, $this->coordinador, 'Falta la firma en el récord académico.', requisitos: ['record']);
        $tramites = $this->misTramites()
            ->assertSee('Coordinación Académica observó tu constancia de egresado')
            ->assertSee('«Falta la firma en el récord académico.»', false)
            ->assertSee('te pidieron corregir algo')
            ->assertDontSee('Récord académico corregido')
            ->call('corregir', $expediente->getKey())
            ->assertSet('corrigiendo', $expediente->getKey())
            ->assertSee('Récord académico corregido')
            ->assertDontSee('Solicitud simple corregida')
            // Sin el documento no se envía, y dice cuál
            ->call('enviarCorreccion')
            ->assertHasErrors('archivos.record')
            ->assertSee('Adjunta tu récord académico corregido.')
            ->call('cancelar')
            ->assertSet('corrigiendo', null)
            ->call('corregir', $expediente->getKey())
            ->assertDontSee('Adjunta tu récord académico corregido.');
        $this->assertEstado(EstadoExpediente::Observado, $expediente);

        $tramites->set('archivos.record', $this->pdf('record firmado.pdf'))
            ->call('enviarCorreccion')
            ->assertHasNoErrors()
            ->assertSee('Enviaste tu corrección')
            ->assertSee('Vuelve a Coordinación Académica, que revisará el récord nuevo.')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['total'] === 0 && $datos['bandejas'] === ['tramites' => 0]);
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        // Lo que ya no se puede corregir se dice, y se ve como está ahora
        $tramites->call('corregir', $expediente->getKey())
            ->assertSet('corrigiendo', null)
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['titulo'] === 'Tu trámite cambió');
    }

    public function test_con_varios_pendientes_ve_cada_uno_y_primero_lo_que_frena(): void
    {
        $this->sinSolicitudes($this->estudiante);
        $listo = $this->flujo->firmar($this->flujo->emitir($this->revisado(), $this->secretaria, $this->record()), $this->secretaria);
        $conDeuda = $this->flujo->conDeuda($this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador), $this->contable, $this->deuda(450));
        $fisico = $this->flujo->observar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador, '', ['partida', 'fotos']);

        $this->misTramites()
            ->assertSeeInOrder([
                'Tu constancia de egresado espera que pagues S/ 450.00',
                'Trae dos documentos para seguir con tu constancia de egresado',
                'Tu constancia de egresado está lista para recoger',
            ])
            ->assertSee('Es la <span class="text-nowrap">N° '.$listo->constancia->numero.'</span>', false)
            ->assertSee('te pidieron dos documentos')
            // Los documentos en físico se resuelven en el expediente
            ->assertSee('Ver qué traer')
            ->assertDontSee('Corregir ahora');

        // La campanita: una fila por cada uno, que abre su expediente
        $avisos = app(Pendientes::class)->avisosDelEstudiante($this->estudiante);
        $this->assertSame(3, $avisos['total']);
        $titulos = array_column($avisos['filas'], 'titulo', 'url');
        $this->assertSame('Paga tu saldo pendiente', $titulos[route('tramite.estudiante.expediente', $conDeuda)]);
        $this->assertSame('Entrega dos documentos en la Escuela', $titulos[route('tramite.estudiante.expediente', $fisico)]);
        $this->assertSame('Recoge tu constancia de egresado', $titulos[route('tramite.estudiante.expediente', $listo)]);
    }

    /* ------------------------------------------------------------------ El expediente */

    public function test_dice_quien_lo_tiene_en_cada_paso(): void
    {
        $expediente = $this->registrar();
        $ve = fn (string $titulo) => $this->ve($expediente->fresh())->assertSee($titulo);

        $ve('Secretaría Académica está revisando tu solicitud')->assertSee('Paso 2 de 7');
        $this->flujo->recibir($expediente, $this->secretaria);
        $ve('Coordinación Académica revisa tus documentos')->assertSee('Paso 3 de 7');
        $this->flujo->aprobar($expediente, $this->coordinador);
        $ve('Contabilidad verifica tus pagos')->assertSee('Paso 4 de 7');
        $this->flujo->sinDeuda($expediente, $this->contable);
        $ve('Coordinación Académica prepara su informe')->assertSee('Paso 5 de 7');
        $this->flujo->informar($expediente, $this->coordinador);
        $ve('Secretaría Académica genera tu constancia')->assertSee('Paso 6 de 7');
        $emitido = $this->flujo->emitir($expediente, $this->secretaria, $this->record());
        $ve('Tu constancia está en firma del director')->assertSee('N° '.$emitido->constancia->numero);
        $this->flujo->firmar($expediente, $this->secretaria);
        $ve('Tu constancia está firmada y lista para recoger')->assertSee('Secretaría Académica de la Escuela de Posgrado')->assertSee('Lleva tu DNI.');
        $this->flujo->entregar($expediente, $this->secretaria, 'Julia Prueba Rojas · DNI 40000001');
        $ve('Entregamos tu constancia de egresado')->assertSee('la recogió Julia Prueba Rojas · DNI 40000001')->assertSee('Pedir otra constancia');
    }

    public function test_responde_con_los_documentos_en_fisico_que_ya_entrego(): void
    {
        $expediente = $this->flujo->observar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador, '', ['sunedu', 'cv', 'dni']);

        $this->ve($expediente)
            ->assertSee('Trae tres documentos para seguir con tu constancia')
            ->assertSee('Currículum vitae')
            ->assertSee('Coordinación Académica de la Escuela de Posgrado')
            ->assertDontSee('Corregir ahora')
            ->call('abrir', 'corregir')
            ->assertSee('¿Qué documentos entregaste?')
            ->call('enviarCorreccion')
            ->assertHasErrors('entregados')
            ->assertSee('Marca los que ya entregaste.')
            ->set('entregados', ['cv', 'dni'])
            ->set('comentario', 'Los entregué hoy en la mañana.')
            ->call('enviarCorreccion')
            ->assertHasNoErrors()
            ->assertSee('Avisaste que entregaste dos de los tres documentos')
            ->assertSee('Todavía te falta llevar')
            // El historial dice lo mismo
            ->assertSee('avisaste que entregaste dos de los tres documentos en físico.');
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        $this->ve($expediente->fresh())->assertSee('Coordinación Académica comprobará los documentos que entregaste');
    }

    public function test_corrige_un_pdf_y_avisa_lo_que_entrego_en_un_solo_envio(): void
    {
        $expediente = $this->flujo->observar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador, 'El récord está cortado.', ['dni'], ['record']);

        $this->ve($expediente)
            ->assertSee('Coordinación Académica observó tu constancia de egresado')
            ->assertSee('Primero trae el documento: la corrección y el aviso se envían juntos.')
            ->call('abrir', 'corregir')
            ->call('enviarCorreccion')
            ->assertHasErrors(['archivos.record', 'entregados'])
            ->set('archivos.record', $this->pdf('record completo.pdf'))
            ->set('entregados', ['dni'])
            ->call('enviarCorreccion')
            ->assertHasNoErrors()
            ->assertSee('Enviaste tu corrección')
            ->assertSee('que revisará el récord nuevo y comprobará que tenga el documento que entregaste.');
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);
    }

    public function test_si_la_oficina_no_dijo_cual_puede_cambiar_uno_o_solo_responder(): void
    {
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'Acláranos en qué año egresaste.');

        $this->ve($expediente)
            ->call('abrir', 'corregir')
            ->assertSee('Adjunta solo el que corregiste; lo demás de tu solicitud queda igual.')
            ->call('enviarCorreccion')
            ->assertHasErrors('comentario')
            ->set('archivos.record', $this->pdf('otro.pdf'))
            ->call('quitarArchivo', 'record')
            ->assertSet('archivos.record', null)
            ->set('comentario', 'Egresé en el 2024.')
            ->call('enviarCorreccion')
            ->assertHasNoErrors()
            ->assertSee('Enviaste tu respuesta');
        $this->assertEstado(EstadoExpediente::Registrado, $expediente);
    }

    public function test_ve_su_saldo_y_avisa_que_pago(): void
    {
        $expediente = $this->flujo->conDeuda($this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador), $this->contable, $this->deuda(450.50));

        $this->ve($expediente)
            ->assertSee('Te falta pagar S/ 450.50 para seguir con tu constancia')
            ->assertSee('encontró un ciclo con saldo.')
            ->assertSeeInOrder(['Tu saldo', 'VI ciclo', 'S/ 450.50', 'Total', 'S/ 450.50', 'Qué hacer'])
            ->call('abrir', 'pague')
            ->assertSee('¿Ya pagaste? Avísale a Contabilidad')
            ->assertSee('No figura ninguno nuevo')
            ->call('cancelar')
            ->assertDontSee('¿Ya pagaste? Avísale a Contabilidad')
            ->call('abrir', 'pague')
            ->call('avisarPago')
            ->assertSee('Le avisaste a Contabilidad que ya pagaste');
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);
        $this->ve($expediente->fresh())->assertSee('Contabilidad volverá a revisar tus pagos');
    }

    public function test_anulada_dice_por_que_que_oficina_y_que_su_pago_quedo_libre(): void
    {
        $porSecretaria = $this->flujo->anular($this->registrar(), $this->secretaria, 'La pediste dos veces.');
        $porAdministracion = $this->flujo->anular($this->registrar(), $this->administrador(), 'La pediste dos veces.');

        $this->ve($porSecretaria)
            ->assertSee('Anulamos tu solicitud de constancia de egresado')
            ->assertSeeInOrder(['«La pediste dos veces.»', 'Secretaría Académica', $porSecretaria->anulado_at->format('d/m/Y')])
            ->assertSee('Tu pago de S/ 70.00 quedó libre.')
            ->assertSee('no pagas otra vez')
            ->assertSee('Pedirla de nuevo');
        $this->ve($porAdministracion)
            ->assertSeeInOrder(['«La pediste dos veces.»', 'Administración', $porAdministracion->anulado_at->format('d/m/Y')])
            ->assertDontSee('Administración del módulo');

        // Si la Escuela ya no la ofrece, no se le manda a pedirla
        $this->egresado->update(['activo' => false]);
        $this->ve($porSecretaria)->assertSee('quedó libre')->assertDontSee('Pedirla de nuevo');
    }

    public function test_lo_que_cambio_mientras_tenia_la_pagina_abierta_se_dice(): void
    {
        $expediente = $this->flujo->observar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador, 'Falta la firma.', requisitos: ['record']);
        $abierto = $this->ve($expediente)->call('abrir', 'corregir')->set('archivos.record', $this->pdf('record.pdf'));

        $this->flujo->anular($expediente->fresh(), $this->secretaria, 'Nos pediste anularla.');

        $abierto->call('enviarCorreccion')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['titulo'] === 'Tu trámite cambió')
            ->assertSee('Anulamos tu solicitud de constancia de egresado');
        $this->assertEstado(EstadoExpediente::Anulado, $expediente);
    }

    public function test_nombra_el_documento_con_que_se_identifica(): void
    {
        $persona = fn (int $tipo) => new Persona(['id_tipo_documento' => $tipo, 'numero_documento' => '001234567']);

        $this->assertSame('tu DNI', Identidad::tu($persona(1)));
        $this->assertSame('tu carné de extranjería', Identidad::tu($persona(2)));
        $this->assertSame('Pasaporte 001234567', Identidad::de($persona(4)));
        $this->assertSame('Documento', Identidad::tipo($persona(6)));
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function ve(Expediente $expediente, ?UsuarioEstudiante $quien = null): TestableLivewire
    {
        $this->en($quien ?? $this->estudiante);

        return Livewire::test(DetalleExpediente::class, ['expediente' => $expediente]);
    }

    private function misTramites(?UsuarioEstudiante $quien = null): TestableLivewire
    {
        $this->en($quien ?? $this->estudiante);

        return Livewire::test(MisTramites::class);
    }

    private function solicitud(?UsuarioEstudiante $quien = null): TestableLivewire
    {
        $this->en($quien ?? $this->estudiante);

        return Livewire::test(NuevaSolicitud::class);
    }

    /** Si en la base local ya pidió alguna, las pasa a otra persona mientras dura la prueba. */
    private function sinSolicitudes(UsuarioEstudiante $quien): void
    {
        $otra = UsuarioEstudiante::query()->whereNotIn('id_persona', [$this->estudiante->id_persona, $this->otroEstudiante->id_persona])->firstOrFail();
        Expediente::query()->delEstudiante((int) $quien->id_persona)->update(['id_persona' => $otra->id_persona]);
    }

    private function conSesion(UsuarioEstudiante $usuario): static
    {
        Auth::guard(AccesoEstudiante::GUARD)->setUser($usuario);

        return $this;
    }

    /** Sesión abierta y guard elegido, como los deja AccesoEstudiante antes de Livewire. */
    private function en(UsuarioEstudiante $usuario): void
    {
        $this->conSesion($usuario);
        Auth::shouldUse(AccesoEstudiante::GUARD);
    }

    private function assertEstado(EstadoExpediente $estado, Expediente $expediente): void
    {
        $this->assertSame($estado, $expediente->fresh()->estado);
    }
}
