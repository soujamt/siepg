<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Livewire\Tramite\Personal\DetalleExpediente;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Texto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * El expediente visto por las oficinas: lo que dice en cada paso, los formularios que abre, el resultado de cada acción y
 * cuál sigue. Las fechas van en 2031 para no mezclarse con los expedientes de la base local.
 */
class ExpedientePersonalTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2031-03-12 10:00');   // miércoles
        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    public function test_secretaria_recibe_y_dice_cual_sigue(): void
    {
        $expediente = $this->registrar();

        $this->ve($this->secretaria, $expediente)
            ->assertSee('Comprueba el pago y los documentos')
            ->assertSee('Recibir y enviar a Coordinación')
            ->assertSee('Anular expediente')
            ->call('recibir')
            ->assertDispatchedBrowserEvent('tramite-enfocar')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['total'] === array_sum($datos['bandejas']))
            ->assertSee('Recibiste la solicitud')
            ->assertSee('Ahora la tiene Coordinación Académica.');
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        // Al volver a abrirlo ya no es el resultado: es quién lo tiene
        $this->ve($this->secretaria, $expediente)
            ->assertSee('Coordinación Académica está revisando los documentos')
            ->assertSee('Si los aprueba, pasa a Contabilidad. No te toca hacer nada.')
            ->assertDontSee('Recibir y enviar a Coordinación');
        // Administración no está en la ruta: ve cómo va y puede anularlo
        $this->ve($this->administrador(), $expediente)
            ->assertSee('Si los aprueba, pasa a Contabilidad. Tú no atiendes expedientes: aquí ves cómo va y, si no debe continuar, puedes anularlo.')
            ->assertSee('Anular expediente')
            ->assertDontSee('No te toca hacer nada.');

        // Con otra solicitud por recibir, lleva a ella
        $otro = $this->registrar();
        $tercero = $this->registrar();
        $siguiente = app(Colas::class)->siguiente($this->secretaria, 'recibir');
        $this->assertNotNull($siguiente);
        $this->ve($this->secretaria, $siguiente['expediente']->is($otro) ? $tercero : $otro)
            ->call('recibir')
            ->assertSee('Siguiente: '.$siguiente['expediente']->nombreEstudiante())
            ->assertSee(route('tramite.personal.expediente', [$siguiente['expediente'], 'desde' => 'recepcion']), false);
    }

    public function test_secretaria_observa_al_recibir_y_compara_lo_corregido(): void
    {
        $expediente = $this->registrar();
        $corto = $expediente->nombreCorto();

        $this->ve($this->secretaria, $expediente)
            ->call('abrir', 'observar-recepcion')
            ->assertSee('¿Qué debe corregir '.$corto.'?')
            ->assertSee('La solicitud se queda en Recepción hasta que la corrija.')
            ->assertSee('Documento con el problema')
            ->assertDontSee('Pedir documentos de su carpeta de ingreso')
            ->set('texto', 'Corto')
            ->call('enviar')
            ->assertHasErrors(['texto' => 'min'])
            ->set('texto', 'La solicitud pide otra constancia. Sube la que corresponde.')
            ->set('requisitos', ['solicitud'])
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('formulario', null);
        $this->assertEstado(EstadoExpediente::Observado, $expediente);
        Event::assertDispatched(ExpedienteObservado::class);

        $this->ve($this->secretaria, $expediente)
            ->assertSee("Espera que {$corto} corrija su solicitud simple")
            ->assertSee('Cuando la corrija, vuelve a tu pestaña «Por recibir».')
            ->assertSee('La solicitud pide otra constancia. Sube la que corresponde.');

        $this->flujo->subsanar($expediente->fresh(), $this->estudiante, ['solicitud' => $this->pdf('solicitud-nueva.pdf')], 'Era de otro trámite, ya subí la correcta.');

        $this->ve($this->secretaria, $expediente)
            ->assertSee($corto.' corrigió lo que observaste')
            ->assertSeeInOrder(['Pediste', 'La solicitud pide otra constancia.', 'Envió', 'Era de otro trámite, ya subí la correcta.', 'Solicitud simple corregida'])
            ->assertSee('Recibir y enviar a Coordinación');
    }

    public function test_coordinacion_revisa_observa_y_aprueba(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $corto = $expediente->nombreCorto();

        $this->ve($this->coordinador, $expediente)
            ->assertSee('Revisa la solicitud simple')
            ->assertSee('Si apruebas, pasa a Contabilidad.')
            ->assertDontSee('Anular expediente')
            ->call('abrir', 'observar')
            ->assertSee('Pedir documentos de su carpeta de ingreso')
            ->assertSee('Copia ampliada del DNI')
            ->call('enviar')
            ->assertHasErrors('texto')
            // Con documentos de la carpeta, el texto es opcional
            ->set('documentosIngreso', ['dni', 'fotos'])
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Observado, $expediente);

        $this->ve($this->coordinador, $expediente)
            ->assertSee("Espera que {$corto} entregue dos documentos")
            ->assertSee('Cuando avise que los entregó, vuelve a tu pestaña «Por revisar».');

        $this->flujo->subsanar($expediente->fresh(), $this->estudiante, [], null, ['dni', 'fotos']);

        $this->ve($this->coordinador, $expediente)
            ->assertSee($corto.' avisó que entregó los documentos')
            ->assertSee('Comprueba que los tengas en su carpeta de ingreso. Si están completos, aprueba: pasa a Contabilidad.')
            ->assertSee('Avisó')
            ->call('aprobar')
            ->assertSee('Aprobaste la revisión académica');
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);
    }

    public function test_contabilidad_ve_los_pagos_y_arma_su_informe(): void
    {
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $corto = $expediente->nombreCorto();
        $this->pago(2, idConcepto: 7, monto: 350);
        $this->pago(1, idConcepto: 7, monto: 351);
        Ajuste::query()->delete();

        $this->ve($this->contable, $expediente)
            ->assertSee("¿{$corto} tiene deudas con la Escuela de Posgrado?")
            ->assertSee('Ciclos en que se matriculó')
            ->assertSee('Pagos de enseñanza validados')
            ->assertSee('S/ 351.00')
            ->assertSee('Sin validar')
            // El cuadro por ciclo: montos válidos y al menos un saldo
            ->call('abrir', 'con-deuda')
            ->assertSee('Tiene deuda: anota cuánto falta en cada ciclo')
            ->assertSet('cuadro.0.ciclo', 'I ciclo')
            ->assertSee('SIEPG no dice de qué ciclo es cada uno.')
            ->call('agregarFila')
            ->call('quitarFila', 0)
            ->assertSet('cuadro.0.ciclo', 'II ciclo')
            ->set('cuadro.0.saldo', 'abc')
            ->call('enviar')
            ->assertHasErrors(['cuadro.0.saldo'])
            // Ni en la vista previa se pasa por alto: esa fila no saldría en la hoja
            ->call('vistaPrevia')
            ->assertHasErrors(['cuadro.0.saldo'])
            ->assertNotDispatchedBrowserEvent('tramite-vista-previa')
            ->set('cuadro.0.saldo', '')
            ->set('cuadro.0.detalle', '4 mensualidades pagadas')
            ->call('enviar')
            ->assertHasErrors(['cuadro'])
            ->set('cuadro.0.saldo', '450,50')
            ->call('vistaPrevia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => str_contains($datos['html'], '450.50'))
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Ver el informe');
        $this->assertEstado(EstadoExpediente::ConDeuda, $expediente);

        // Mientras espera, ve si ya registró un pago aunque todavía no avise
        $this->travel(1)->days();
        $this->ve($this->contable, $expediente)
            ->assertSee("Espera que {$corto} pague su saldo")
            ->assertSeeInOrder(['Le informaste', 'S/ 450.50', 'II ciclo S/ 450.50', 'Registró después en Mis pagos', 'Nada todavía']);
        $this->pago(1, idConcepto: 7, monto: 450.50);
        $this->ve($this->contable, $expediente)
            ->assertSee('Registró después en Mis pagos')
            ->assertSee('Validarlo en SIEPG')
            ->assertDontSee('Nada todavía');

        $this->flujo->avisarPago($expediente->fresh(), $this->estudiante, 'Pagué en el banco.');
        $this->ve($this->contable, $expediente)
            ->assertSee("{$corto} avisó que ya pagó: ¿le queda alguna deuda?")
            ->assertSeeInOrder(['Debía', 'S/ 450.50', 'Avisó', 'Pagué en el banco.', 'Pago de S/ 450.50'])
            ->call('abrir', 'sin-deuda')
            ->assertSee('No tiene deuda: revisa el informe')
            ->assertSee('Faltan el nombre del director y el nombre del año 2031.')
            ->assertSee('El sistema agrega los antecedentes, la recomendación y la firma del responsable de Contabilidad, si la tiene cargada.')
            ->set('informe.conclusion', '')
            ->set('informe.fecha', now()->addDay()->toDateString())
            ->call('comprobar')
            ->assertHasErrors(['informe.conclusion' => 'required', 'informe.fecha' => 'before_or_equal'])
            ->set('informe.conclusion', 'No mantiene deuda con la Escuela de Posgrado.')
            ->set('informe.fecha', now()->toDateString())
            ->call('vistaPrevia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => $datos['titulo'] === 'el informe de no adeudo'
                && str_contains($datos['html'], 'VISTA PREVIA') && str_contains($datos['html'], 'No mantiene deuda con la Escuela de Posgrado.'))
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Generaste el Informe de no adeudo N° ')
            ->assertSee('Quedó en el expediente, junto al de la deuda.');
        $this->assertEstado(EstadoExpediente::EnInforme, $expediente);
    }

    public function test_coordinacion_hace_el_informe_o_desde_ahi_observa(): void
    {
        $expediente = $this->flujo->sinDeuda($this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador), $this->contable);
        $corto = $expediente->nombreCorto();

        // El formulario se abre solo; «Observar» guarda lo escrito y «Cancelar» lo devuelve
        $this->ve($this->coordinador, $expediente)
            ->assertSet('formulario', 'informe')
            ->assertSee('Genera el informe para Dirección')
            ->assertSee('Informe de no adeudo')
            ->assertSee("{$corto} no tiene documentos administrativos pendientes")
            ->set('informe.conclusion', 'Procede lo solicitado, según lo revisado.')
            ->call('abrir', 'observar')
            ->assertSee('¿Qué debe corregir '.$corto.'?')
            ->call('cerrar')
            ->assertSet('formulario', 'informe')
            ->assertSet('informe.conclusion', 'Procede lo solicitado, según lo revisado.')
            ->call('enviar')
            ->assertHasErrors(['informe.confirmado'])
            ->set('informe.confirmado', true)
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Ver el informe');
        $this->assertEstado(EstadoExpediente::PorEmitir, $expediente);
    }

    public function test_secretaria_emite_registra_la_firma_y_entrega(): void
    {
        $expediente = $this->revisado();
        $corto = $expediente->nombreCorto();

        // La de egresado lleva la fecha del récord: el formulario se abre solo
        $this->ve($this->secretaria, $expediente)
            ->assertSet('formulario', 'constancia')
            ->assertSee('Escribe la fecha de egreso y genera la constancia')
            ->assertSee('no tiene deuda')
            ->assertSee('Así lo dirá la constancia')
            ->assertSee('falta la fecha')
            ->call('comprobar')
            ->assertHasErrors(['aMano.fecha_egreso' => 'required'])
            ->set('aMano.fecha_egreso', now()->addDay()->toDateString())
            ->call('enviar')
            ->assertHasErrors(['aMano.fecha_egreso' => 'before_or_equal'])
            ->set('aMano.fecha_egreso', '2024-08-04')
            ->assertSee('04 de agosto del 2024')
            ->call('vistaPreviaConstancia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => $datos['titulo'] === 'la constancia'
                && str_contains($datos['html'], 'MUESTRA') && str_contains($datos['html'], 'el 04 de agosto del 2024'))
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Emitido, $expediente);
        $numero = $expediente->fresh()->constancia->numero;

        // El mismo día toca imprimirla; al siguiente, registrar que volvió
        $this->ve($this->secretaria, $expediente)
            ->assertSee('Imprímela y llévala a firma del director')
            ->assertSee('Es la constancia N° '.$numero)
            ->assertSee('Ver e imprimir la constancia');
        $this->travel(1)->days();
        $this->ve($this->secretaria, $expediente)
            ->assertSee('¿Ya volvió firmada?')
            ->call('firmar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Listo, $expediente);
        Event::assertDispatched(ConstanciaLista::class);

        $this->ve($this->secretaria, $expediente)
            ->assertSee('Está firmada y lista para entregar')
            ->call('abrir', 'entregar')
            ->assertSee('¿Quién recibe la constancia?')
            ->assertSee($expediente->persona->numero_documento)
            ->set('recibe', 'otra')
            ->call('enviar')
            ->assertHasErrors(['recibeNombre', 'recibeDni'])
            ->set('recibeNombre', 'Julia Prueba Rojas')
            ->set('recibeDni', '00000009')
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Entregado, $expediente);
        $this->assertStringContainsString('Julia Prueba Rojas', $expediente->fresh()->entregado_a);

        $this->ve($this->secretaria, $expediente)
            ->assertSee('Se entregó la constancia N° '.$numero)
            ->assertSee('Julia Prueba Rojas')
            ->assertDontSee('Anular expediente');
        $this->assertNotSame('', $corto);
    }

    public function test_anular_pide_el_motivo_y_dice_que_pasa(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $corto = $expediente->nombreCorto();

        $this->ve($this->secretaria, $expediente)
            ->call('abrir', 'anular')
            ->assertSee("¿Por qué se anula la solicitud de {$corto}?")
            ->assertSee('Ya no la necesita')
            ->assertSee('La pidió dos veces')
            ->assertDontSee('Salió con un error')
            ->assertDontSee('No la corrigió')
            ->assertSee('Sirve para otra constancia de egresado.')
            ->call('comprobar')
            ->assertHasErrors('texto')
            ->set('texto', 'Nos pediste anularla porque ya no la necesitas.')
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Anulado, $expediente);

        $this->ve($this->secretaria, $expediente)
            ->assertSee('Secretaría Académica anuló este expediente')
            ->assertSee('Lo que se le escribió a '.$corto)
            ->assertSee('Nos pediste anularla porque ya no la necesitas.');
    }

    public function test_si_otra_persona_se_adelanto_dice_quien_y_cuando(): void
    {
        $expediente = $this->registrar();
        $abierto = $this->ve($this->secretaria, $expediente)->assertSee('Recibir y enviar a Coordinación');

        // Otra persona de Secretaría la recibe mientras tanto
        Area::where('codigo', Area::SECRETARIA)->firstOrFail()->usuarios()->attach($this->coordinador->id_usuario, ['cargo' => 'Apoyo']);
        $this->app->forgetInstance(AreasDelUsuario::class);
        app(FlujoExpediente::class)->recibir($expediente->fresh(), $this->coordinador->fresh());

        $abierto->call('recibir')
            ->assertSee('ya recibió esta solicitud')
            ->assertSee('Lo que pulsaste no se hizo dos veces')
            ->assertDontSee('Recibir y enviar a Coordinación');
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        // Un formulario que no le toca no se abre
        $this->ve($this->contable, $expediente)->assertDontSee('No tiene deuda')
            ->call('abrir', 'sin-deuda')->assertSet('formulario', null)
            ->call('abrir', 'anular')->assertSet('formulario', null);
        $this->ve($this->coordinador, $expediente)->call('abrir', 'informe')->assertSet('formulario', null);
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);
    }

    public function test_la_pagina_lleva_el_regreso_y_marca_el_menu(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        $this->conSesion($this->secretaria)->get(route('tramite.personal.expediente', [$expediente, 'desde' => 'recepcion']))
            ->assertOk()
            ->assertSee('Bandeja de Secretaría')
            ->assertSee($expediente->codigo)
            ->assertSee(e(Texto::titulo($expediente->persona->nombre)), false);

        // Contabilidad no tiene la bandeja de Secretaría: vuelve a Expedientes
        $this->conSesion($this->contable)->get(route('tramite.personal.expediente', [$expediente, 'desde' => 'recepcion']))
            ->assertOk()->assertDontSee('Bandeja de Secretaría')->assertViewHas('desde', 'expedientes');
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function ve(Usuario $usuario, Expediente $expediente): TestableLivewire
    {
        $this->conSesion($usuario);
        Auth::shouldUse(AccesoPersonal::GUARD);

        return Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh(), 'desde' => $usuario->is($this->secretaria) ? 'recepcion' : 'evaluacion']);
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }

    private function assertEstado(EstadoExpediente $estado, Expediente $expediente): void
    {
        $this->assertSame($estado, $expediente->fresh()->estado);
    }
}
