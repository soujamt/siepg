<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Livewire\Tramite\Estudiante\DetalleExpediente as DetalleDelEstudiante;
use App\Http\Livewire\Tramite\Estudiante\NuevaSolicitud;
use App\Http\Livewire\Tramite\Personal\Bandeja;
use App\Http\Livewire\Tramite\Personal\DetalleExpediente;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Colas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pantallas del módulo: páginas, bandejas y los pasos que se dan desde el detalle del expediente.
 *
 * Las páginas se piden por HTTP (el middleware del módulo elige el guard). Los componentes se prueban
 * con Livewire::test, que no pasa por el middleware: en() deja la sesión como la dejaría AccesoPersonal
 * o AccesoEstudiante.
 */
class PantallasTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
    }

    public function test_el_recuadro_te_toca_dice_que_hacer_o_quien_lo_tiene(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        // A Coordinación le toca; Secretaría solo ve quién lo tiene y qué sigue
        $this->en($this->coordinador);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->assertSee('Te toca · Revisión académica')
            ->assertDontSee('Nada pendiente para ti');
        $this->en($this->secretaria);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->assertSee('Nada pendiente para ti')
            ->assertSee('Está en Coordinación Académica')
            ->assertSee('Anular expediente');

        // Observado: Coordinación lo sigue en su inicio y en su bandeja, como "Esperan corrección"
        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'La solicitud no indica el semestre de egreso.');
        $this->conSesion($this->coordinador, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.inicio'))
            ->assertOk()
            ->assertSeeInOrder(['Por revisar', 'Por informar', 'Esperan corrección'])
            ->assertSee(route('tramite.personal.evaluacion', ['pestana' => 'observados']), false);

        // Anulado: el motivo, citado
        $expediente = $this->flujo->anular($expediente, $this->secretaria, 'El estudiante pidió anular la solicitud.');
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->assertSee('Expediente anulado')
            ->assertSee('«El estudiante pidió anular la solicitud.»', false)
            ->assertDontSee('Anular expediente');
    }

    public function test_coordinacion_marca_los_documentos_y_el_estudiante_responde_con_un_comentario(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        // Sin texto ni documentos no pasa; con documentos marcados, el texto es opcional
        $this->en($this->coordinador);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->call('abrir', 'observar')
            ->assertSee('Documentos de la carpeta de ingreso que faltan')
            ->assertSee('Copia ampliada del DNI')
            ->call('enviar')
            ->assertHasErrors(['texto' => 'required'])
            ->set('documentosIngreso', ['sunedu', 'cv'])
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('formulario', null);
        $this->assertEstado(EstadoExpediente::Observado, $expediente);

        // El estudiante ve la lista y que debe entregarlos; responde solo con un comentario
        $this->en($this->estudiante);
        Livewire::test(DetalleDelEstudiante::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Tienes que entregar documentos')
            ->assertSee('• Currículum vitae.')
            ->assertSee('Responde la observación')
            ->call('subsanar')
            ->assertHasErrors('archivos')
            ->set('comentario', 'Entregué los documentos hoy en la mañana.')
            ->call('subsanar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);
    }

    public function test_paginas_del_estudiante(): void
    {
        $expediente = $this->registrar();

        $this->conSesion($this->estudiante, AccesoEstudiante::GUARD);
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertSee($expediente->codigo);
        $this->get(route('tramite.estudiante.nueva'))->assertOk()->assertSee('Constancia de egresado');
        $this->get(route('tramite.estudiante.expediente', $expediente))->assertOk()->assertSee('Secretaría Académica revisará tu solicitud');

        $this->conSesion($this->otroEstudiante, AccesoEstudiante::GUARD);
        $this->get(route('tramite.estudiante.expediente', $expediente))->assertNotFound();
        $this->get(route('tramite.estudiante.inicio'))->assertOk()->assertDontSee($expediente->codigo);
    }

    public function test_el_estudiante_registra_su_solicitud(): void
    {
        $pago = $this->pago();
        $this->en($this->estudiante);

        $solicitud = Livewire::test(NuevaSolicitud::class)
            ->assertSet('idTipo', $this->egresado->id_tramite_tipo)
            ->assertSet('idPago', $pago->id_pago)
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))
            ->call('enviar')
            ->assertHasErrors(['archivos.record' => 'required'])
            ->set('archivos.record', $this->pdf('record.pdf', 9000))
            ->assertHasErrors(['archivos.record' => 'max'])
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->set('finalidad', str_repeat('x', 151))
            ->call('enviar')
            ->assertHasErrors(['finalidad' => 'max'])
            ->set('finalidad', 'Para mi trámite de examen de subsanación.')
            ->call('enviar')
            ->assertHasNoErrors();

        $expediente = Expediente::query()->where('id_pago', $pago->id_pago)->firstOrFail();
        $this->assertSame('Examen de subsanación', $expediente->finalidad);
        $solicitud->assertRedirect(route('tramite.estudiante.expediente', $expediente));
        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado);
        $this->assertSame(['record', 'solicitud'], $expediente->documentos->map->requisito->pluck('codigo')->sort()->values()->all());

        // El pago ya se usó: no queda otro para una nueva solicitud
        Livewire::test(NuevaSolicitud::class)
            ->assertSet('idPago', null)
            ->call('enviar')
            ->assertHasErrors(['idPago' => 'required']);
    }

    public function test_el_asistente_pide_cada_paso_completo(): void
    {
        $pago = $this->pago();
        $this->en($this->estudiante);

        Livewire::test(NuevaSolicitud::class, ['tipo' => $this->egresado->id_tramite_tipo])
            ->assertSet('paso', 1)
            ->assertSee('Lo que necesitarás')
            ->call('continuar')
            ->assertSet('paso', 2)
            ->assertSee('1 de 3 listos')
            // Sin los documentos no avanza
            ->call('continuar')
            ->assertHasErrors(['archivos.solicitud' => 'required', 'archivos.record' => 'required'])
            ->assertSet('paso', 2)
            ->set('archivos.solicitud', $this->pdf('solicitud.pdf'))
            ->set('archivos.record', $this->pdf('record.pdf'))
            ->assertSee('Todo listo')
            ->call('continuar')
            ->assertSet('paso', 3)
            ->assertSee('Revisa y envía')
            ->assertSee('Operación '.$pago->pago_operacion)
            ->assertSee('record.pdf')
            ->call('atras')
            ->assertSet('paso', 2)
            ->assertSee('3 de 3 listos');
    }

    public function test_mis_tramites_muestra_el_avance_y_lo_que_espera_del_estudiante(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        $this->conSesion($this->estudiante, AccesoEstudiante::GUARD)
            ->get(route('tramite.estudiante.inicio'))
            ->assertOk()
            ->assertSee('Etapa 3 de 7 · Revisión académica')
            ->assertSee('Coordinación Académica revisa tus documentos.')
            ->assertDontSee('Corrige tu solicitud');

        $this->flujo->observar($expediente, $this->coordinador, 'Falta la firma en el récord académico.');
        $this->get(route('tramite.estudiante.inicio'))
            ->assertOk()
            ->assertSee('Corrige tu solicitud '.$expediente->codigo)
            ->assertSee('«Falta la firma en el récord académico.»', false)
            ->assertSee('¿Necesitas otra constancia?');
    }

    public function test_cada_uno_ve_en_su_inicio_lo_que_le_toca(): void
    {
        $expediente = $this->registrar();

        // Secretaría: sus cuatro colas, y el nuevo expediente espera que lo reciba
        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.inicio'))
            ->assertOk()
            ->assertSeeInOrder(['Por recibir', 'Por emitir', 'En firma', 'Por entregar'])
            ->assertDontSee('Por revisar')
            ->assertSee(route('tramite.personal.recepcion', ['pestana' => 'recibir']), false)
            ->assertSee($expediente->codigo)
            ->assertSee('Actividad reciente');

        // Contabilidad: solo su cola, y aún no ve el expediente porque Secretaría no lo recibe
        $this->conSesion($this->contable, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.inicio'))
            ->assertOk()
            ->assertSee('Por revisar')
            ->assertDontSee('Por informar')
            ->assertDontSee('Por recibir')
            ->assertDontSee($expediente->codigo);

        // Administración no tiene colas: ve cómo están los expedientes y los que llevan más tiempo
        $this->conSesion($this->administrador(), AccesoPersonal::GUARD)
            ->get(route('tramite.personal.inicio'))
            ->assertOk()
            ->assertSeeInOrder(['En trámite', 'Entregados', 'Anulados'])
            ->assertDontSee(route('tramite.personal.recepcion', ['pestana' => 'recibir']), false)
            ->assertSee($expediente->codigo);

        $this->conSesion($this->contable, AccesoPersonal::GUARD)->get(route('tramite.personal.recepcion'))->assertForbidden();
        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)->get(route('tramite.personal.evaluacion'))->assertForbidden();
    }

    public function test_bandejas_del_personal(): void
    {
        $expediente = $this->registrar();
        $codigo = $expediente->codigo;

        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.recepcion'))->assertOk()->assertSee($codigo);

        // Contabilidad no lo ve hasta que Secretaría lo recibe
        $this->en($this->contable);
        Livewire::test(Bandeja::class, ['seccion' => 'evaluacion'])->assertDontSee($codigo);

        // Recibido: le toca a Coordinación; Contabilidad lo ve, pero aún no en su cola
        $this->flujo->recibir($expediente, $this->secretaria);
        Livewire::withQueryParams(['buscar' => $codigo, 'pestana' => 'revisar'])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertDontSee($codigo);

        $this->en($this->coordinador);
        Livewire::withQueryParams(['buscar' => $codigo])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertSet('pestana', 'revisar')
            ->assertSee($codigo)
            ->assertSee('Revisar')
            ->assertSeeInOrder(['Por revisar', 'Por informar', 'Esperan corrección', 'Atendidos'])
            ->assertDontSee('Con deuda')
            ->set('buscar', 'no-existe-'.$codigo)
            ->assertDontSee($codigo)
            ->call('limpiar')
            ->assertSee($codigo)
            ->call('pestana', 'atendidos')
            ->assertDontSee($codigo);

        // Aprobado: pasa a la cola de Contabilidad, que no tiene informe ni observados
        $this->flujo->aprobar($expediente, $this->coordinador);
        $this->en($this->contable);
        Livewire::withQueryParams(['buscar' => $codigo])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertSet('pestana', 'revisar')
            ->assertSee($codigo)
            ->assertSee('Revisar pagos')
            ->assertSeeInOrder(['Por revisar', 'Con deuda', 'Atendidos'])
            ->assertDontSee('Por informar')
            ->assertDontSee('Observados');

        $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(200, 'Pensión de diciembre.'));
        Livewire::withQueryParams(['buscar' => $codigo, 'pestana' => 'con_deuda'])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertSee($codigo);

        // Sin deuda: Coordinación lo tiene en "Por informar"
        $this->flujo->sinDeuda($expediente, $this->contable);
        $this->en($this->coordinador);
        Livewire::withQueryParams(['buscar' => $codigo])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertSet('pestana', 'informar')
            ->assertSee('Hacer informe');

        // Con el informe, la bandeja de Secretaría abre en "Por emitir"
        $this->flujo->informar($expediente, $this->coordinador);
        $this->en($this->secretaria);
        Livewire::withQueryParams(['buscar' => $codigo])
            ->test(Bandeja::class, ['seccion' => 'recepcion'])
            ->assertSet('pestana', 'emitir')
            ->assertSee($codigo)
            ->assertSee('Emitir');

        $this->en($this->contable);
        Livewire::withQueryParams(['buscar' => $codigo, 'pestana' => 'atendidos'])
            ->test(Bandeja::class, ['seccion' => 'evaluacion'])
            ->assertSee($codigo);
    }

    public function test_el_detalle_vuelve_a_la_bandeja_de_origen(): void
    {
        $expediente = $this->registrar();
        $this->flujo->recibir($expediente, $this->secretaria);

        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.expediente', [$expediente, 'desde' => 'recepcion']))
            ->assertOk()->assertSee('Bandeja de Secretaría');

        // Contabilidad no tiene la bandeja de Secretaría: vuelve a Expedientes
        $this->conSesion($this->contable, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.expediente', [$expediente, 'desde' => 'recepcion']))
            ->assertOk()->assertDontSee('Bandeja de Secretaría')->assertSee(route('tramite.personal.expedientes'));

        // Desde el inicio, "Volver" regresa al inicio
        $this->conSesion($this->contable, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.expediente', [$expediente, 'desde' => 'inicio']))
            ->assertOk()->assertViewHas('volver', route('tramite.personal.inicio'))->assertViewHas('desde', 'inicio');
    }

    public function test_el_expediente_avanza_desde_el_detalle(): void
    {
        $expediente = $this->registrar();

        $this->en($this->contable);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])->assertNotFound();

        // Tras cada paso, el menú y la campana reciben cuántos pendientes quedan
        $this->en($this->secretaria);
        $porRecibir = app(Colas::class)->porBandeja($this->secretaria)['recepcion'];
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->assertSee('Recibir')
            ->call('recibir')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'success')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['bandejas']['recepcion'] === $porRecibir - 1
                && $datos['total'] === array_sum($datos['bandejas']));
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        // Coordinación observa: la observación es obligatoria
        $this->en($this->coordinador);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Revisa los documentos y aprueba u observa')
            ->call('abrir', 'observar')
            ->set('texto', 'Corto')
            ->call('enviar')
            ->assertHasErrors(['texto' => 'min'])
            ->set('texto', 'La solicitud no indica el semestre de egreso.')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('formulario', null);
        $this->assertEstado(EstadoExpediente::Observado, $expediente);
        Event::assertDispatched(ExpedienteObservado::class);

        // El estudiante corrige desde su detalle
        $this->en($this->estudiante);
        $porAtender = Expediente::esperanAlEstudiante((int) $expediente->id_persona)->count();
        Livewire::test(DetalleDelEstudiante::class, ['expediente' => $expediente->fresh()])
            ->call('subsanar')
            ->assertHasErrors('archivos')
            ->set('archivos.solicitud', $this->pdf('solicitud-corregida.pdf'))
            ->call('subsanar')
            ->assertHasNoErrors()
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['total'] === $porAtender - 1);
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        $this->en($this->coordinador);
        $porRevisar = app(Colas::class)->porBandeja($this->coordinador)['evaluacion'];
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Revisa la corrección y aprueba u observa')
            ->call('aprobar')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['bandejas']['evaluacion'] === $porRevisar - 1);
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);

        // Contabilidad registra una deuda en el cuadro por ciclo: montos válidos y al menos un saldo
        $this->en($this->contable);
        $deuda = Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Verifica sus pagos y genera el informe')
            ->call('abrir', 'con-deuda')
            ->assertSet('cuadro.0.ciclo', 'I ciclo')
            ->assertSee('Pagos de enseñanza en SIEPG');
        $filas = count($deuda->get('cuadro'));
        $deuda->call('agregarFila')
            ->assertCount('cuadro', $filas + 1)
            ->call('quitarFila', 0)
            ->assertSet('cuadro.0.ciclo', 'II ciclo')
            ->set('cuadro.0.saldo', 'abc')
            ->call('enviar')
            ->assertHasErrors(['cuadro.0.saldo'])
            ->set('cuadro.0.saldo', '')
            ->set('cuadro.0.detalle', '4 mensualidades pagadas')
            ->call('enviar')
            ->assertHasErrors(['cuadro'])
            ->set('cuadro.1.detalle', 'Pensiones de enseñanza.')
            ->set('cuadro.1.saldo', '450,50')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('formulario', null)
            ->assertSee('Informe de deuda');
        $this->assertEstado(EstadoExpediente::ConDeuda, $expediente);
        $this->assertSame('450.50', $expediente->fresh()->evaluaciones->firstWhere('estado.value', 'con_deuda')->monto_deuda);
        Event::assertDispatched(ExpedienteConDeuda::class);

        // El estudiante ve su deuda y avisa que pagó
        $this->en($this->estudiante);
        Livewire::test(DetalleDelEstudiante::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Contabilidad encontró un saldo pendiente de S/ 450.50')
            ->assertSee('Ya pagué: avisar a Contabilidad')
            ->set('comentario', 'Pagué en el banco.')
            ->call('avisarPago')
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => $datos['tipo'] === 'success');
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);

        $this->en($this->contable);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('avisó que ya pagó su deuda')
            ->call('abrir', 'sin-deuda')
            ->assertSee('Número del informe')
            ->assertSet('informe.fecha', now()->toDateString())
            ->set('informe.conclusion', '')
            ->set('informe.fecha', now()->addDay()->toDateString())
            ->call('enviar')
            ->assertHasErrors(['informe.conclusion' => 'required', 'informe.fecha' => 'before_or_equal'])
            ->set('informe.conclusion', 'No mantiene deuda con la Escuela de Posgrado.')
            ->set('informe.fecha', now()->toDateString())
            ->call('vistaPrevia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => $datos['titulo'] === 'Informe de no adeudo'
                && str_contains($datos['html'], 'VISTA PREVIA') && str_contains($datos['html'], 'No mantiene deuda con la Escuela de Posgrado.'))
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertDispatchedBrowserEvent('toast', fn ($evento, $datos) => str_starts_with($datos['mensaje'], 'Se generó el Informe de no adeudo Nº'));
        $this->assertEstado(EstadoExpediente::EnInforme, $expediente);
        $this->assertSame('No mantiene deuda con la Escuela de Posgrado.', $expediente->fresh()->informes->last()->conclusion);

        $this->en($this->coordinador);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Emite el informe para la constancia')
            ->call('abrir', 'informe')
            ->call('enviar')
            ->assertHasErrors(['informe.confirmado' => 'accepted'])
            ->set('informe.confirmado', true)
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::PorEmitir, $expediente);
        $this->assertSame(['deuda', 'no_adeudo', 'direccion'], $expediente->fresh()->informes->pluck('clase.value')->all());

        $this->en($this->secretaria);
        $nombre = mb_convert_case(mb_strtolower($expediente->persona->nombre_completo), MB_CASE_TITLE);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertSee('Fecha de egreso')
            ->assertSee('récord académico')
            ->call('generarConstancia')
            ->assertHasErrors(['aMano.fecha_egreso' => 'required'])
            ->set('aMano.fecha_egreso', now()->addDay()->toDateString())
            ->call('generarConstancia')
            ->assertHasErrors(['aMano.fecha_egreso' => 'before_or_equal'])
            ->set('aMano.fecha_egreso', '2024-08-04')
            ->call('vistaPreviaConstancia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => $datos['titulo'] === 'Constancia de egresado'
                && str_contains($datos['html'], 'MUESTRA') && str_contains($datos['html'], 'el 04 de agosto del 2024')
                && str_contains($datos['html'], 'N°CE'))
            ->call('generarConstancia')
            ->assertHasNoErrors()
            ->call('firmar')
            ->call('abrir', 'entregar')
            ->assertSet('texto', $nombre)
            ->call('enviar')
            ->assertHasNoErrors();

        $expediente->refresh();
        $this->assertSame(EstadoExpediente::Entregado, $expediente->estado);
        $this->assertSame($nombre, $expediente->entregado_a);
        $this->assertNotNull($expediente->constancia);
        Event::assertDispatched(ConstanciaLista::class);
    }

    public function test_al_generar_un_informe_avisa_si_falta_el_director_o_el_nombre_del_anio(): void
    {
        Ajuste::query()->delete();
        $anio = now()->year;
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $this->en($this->contable);
        $formulario = fn () => Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])->call('abrir', 'sin-deuda');

        $formulario()->assertSee('Faltan datos de Administración.')
            ->assertSee("Aún no registra el nombre del director ni el nombre del año {$anio} en");

        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, 'Dr. Daniel Prueba Director', $this->administrador());
        $formulario()->assertSee('Falta un dato de Administración.')
            ->assertSee("Aún no registra el nombre del año {$anio} en");

        Ajuste::guardar(Ajuste::claveDelAnio($anio), 'Año de Prueba del Trámite', $this->administrador());
        $formulario()->assertDontSee('de Administración.</strong>', false);
    }

    public function test_un_paso_que_ya_no_toca_avisa_sin_cambiar_nada(): void
    {
        $expediente = $this->registrar();
        $this->flujo->recibir($expediente, $this->secretaria);
        $aviso = fn ($evento, $datos) => $datos['tipo'] === 'warning' && str_contains($datos['mensaje'], 'Ya no puedes dar ese paso');

        // Otra secretaria lo tenía abierto antes de que lo recibieran
        $this->en($this->secretaria);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->call('recibir')
            ->assertDispatchedBrowserEvent('toast', $aviso);

        // Contabilidad no puede revisar antes de su turno; Coordinación no hace el informe antes de tiempo ni anula
        $this->en($this->contable);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertDontSee('No tiene deuda')
            ->call('abrir', 'sin-deuda')
            ->assertSet('formulario', null);
        $this->en($this->coordinador);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->call('abrir', 'informe')
            ->assertSet('formulario', null);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->assertDontSee('Anular expediente')
            ->call('abrir', 'anular')
            ->assertSet('formulario', null) // un formulario que no le toca no llega a abrirse
            ->set('texto', 'Un motivo suficientemente largo.')
            ->call('enviar');

        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);
        $this->assertTrue($expediente->fresh()->evaluaciones->every(fn ($e) => $e->estado->value === 'pendiente'));

        // Secretaría sí anula, con motivo
        $this->en($this->secretaria);
        Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])
            ->call('abrir', 'anular')
            ->set('texto', 'La estudiante pidió anular la solicitud.')
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Anulado, $expediente);
        Event::assertDispatched(ExpedienteAnulado::class);
    }

    /* ------------------------------------------------------------------ Apoyo */

    public function test_las_listas_muestran_10_por_pagina_y_se_puede_elegir_cuantas(): void
    {
        foreach (range(1, 12) as $i) {
            $this->registrar();
        }

        $this->en($this->secretaria);
        Livewire::test(Bandeja::class, ['seccion' => 'recepcion'])
            ->assertSet('pestana', 'recibir')
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 10 && $p->count() === 10 && $p->total() >= 12)
            ->assertSee('por página')
            ->set('porPagina', '25')
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 25 && $p->count() === min(25, $p->total()))
            // Un valor que no está entre las opciones, por ejemplo escrito en la URL, vuelve a 10
            ->set('porPagina', '7')
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 10);

        $this->conSesion($this->estudiante, AccesoEstudiante::GUARD);
        $this->get(route('tramite.estudiante.inicio'))
            ->assertOk()
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 10 && $p->count() === 10 && $p->total() >= 12)
            ->assertSee('por página');
        $this->get(route('tramite.estudiante.inicio', ['por_pagina' => 25]))
            ->assertOk()
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 25 && $p->count() === min(25, $p->total()));
    }

    public function test_el_estudiante_sin_tramites_ve_los_pasos_y_lo_que_puede_pedir(): void
    {
        $this->conSesion($this->otroEstudiante, AccesoEstudiante::GUARD);

        if (Expediente::delEstudiante((int) $this->otroEstudiante->id_persona)->exists()) {
            $this->markTestSkipped('El otro estudiante de prueba ya tiene trámites en la base local.');
        }

        $this->get(route('tramite.estudiante.inicio'))
            ->assertOk()
            ->assertSee('¿Qué constancia necesitas?')
            ->assertSee('Constancias que puedes pedir')
            ->assertSee('Cómo funciona')
            ->assertSee(route('tramite.estudiante.nueva', ['tipo' => $this->egresado->id_tramite_tipo]), false)
            ->assertSee($this->egresado->nombre)
            ->assertSee('S/ 70.00');
    }

    private function conSesion(Usuario|UsuarioEstudiante $usuario, string $guard): static
    {
        Auth::guard($guard)->setUser($usuario);

        return $this;
    }

    /** Sesión abierta y guard elegido, como los deja el middleware del módulo antes de Livewire. */
    private function en(Usuario|UsuarioEstudiante $usuario): void
    {
        $guard = $usuario instanceof UsuarioEstudiante ? AccesoEstudiante::GUARD : AccesoPersonal::GUARD;

        Auth::guard($guard)->setUser($usuario);
        Auth::shouldUse($guard);
    }

    private function assertEstado(EstadoExpediente $estado, Expediente $expediente): void
    {
        $this->assertSame($estado, $expediente->fresh()->estado);
    }
}
