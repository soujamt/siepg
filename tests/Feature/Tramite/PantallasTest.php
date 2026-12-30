<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Http\Livewire\Tramite\Estudiante\DetalleExpediente as DetalleDelEstudiante;
use App\Http\Livewire\Tramite\Estudiante\MisTramites;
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
 * El trámite completo por las pantallas del módulo: quién entra a dónde, las bandejas y un expediente que pasa por todas las
 * oficinas. Cada pantalla tiene además su prueba: InicioTest, ExpedientePersonalTest y EstudianteTest.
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

    public function test_el_motivo_para_anular_admite_solo_lo_que_se_puede_guardar(): void
    {
        $expediente = $this->registrar();

        // La observación acepta 1000 letras; el motivo, 500, y el cuadro no deja escribir más
        $this->en($this->secretaria);
        $detalle = Livewire::test(DetalleExpediente::class, ['expediente' => $expediente])
            ->call('abrir', 'observar-recepcion')
            ->assertSeeHtml('maxlength="1000"')
            ->call('abrir', 'anular')
            ->assertSeeHtml('maxlength="500"')
            ->assertDontSeeHtml('maxlength="1000"')
            ->set('texto', str_repeat('ñ', 501))
            ->call('enviar')
            ->assertHasErrors(['texto' => 'max']);
        $this->assertEstado(EstadoExpediente::Registrado, $expediente);

        $detalle->set('texto', str_repeat('ñ', 500))->call('enviar')->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::Anulado, $expediente);
        $this->assertSame(500, mb_strlen($expediente->fresh()->motivo_anulacion));
    }

    public function test_lo_anulado_deja_de_esperar_al_estudiante_en_las_bandejas(): void
    {
        $enRevision = fn () => $this->flujo->recibir($this->registrar(), $this->secretaria);
        $observado = $this->flujo->observar($enRevision(), $this->coordinador, 'Falta la firma en la solicitud.');
        $conDeuda = $this->flujo->conDeuda($this->flujo->aprobar($enRevision(), $this->coordinador), $this->contable, $this->deuda(200));

        foreach ([['observados', $this->coordinador, $observado], ['con_deuda', $this->contable, $conDeuda]] as [$pestana, $usuario, $expediente]) {
            $this->en($usuario);
            $cuantos = fn () => Livewire::withQueryParams(['pestana' => $pestana, 'por_pagina' => 50])
                ->test(Bandeja::class, ['seccion' => 'evaluacion'])
                ->assertSet('pestana', $pestana)
                ->viewData('pestanas')[$pestana]['cantidad'];
            $enElMenu = fn () => collect(app(Colas::class)->menu($usuario)['evaluacion'])->firstWhere('clave', $pestana)['cantidad'];

            $antes = $cuantos();
            $this->assertSame($antes, $enElMenu());

            $this->flujo->anular($expediente, $this->secretaria, 'El estudiante pidió anular la solicitud.');

            $this->assertSame($antes - 1, $cuantos(), "La pestaña «{$pestana}» deja de contarlo");
            $this->assertSame($antes - 1, $enElMenu(), 'Y el menú también');

            // Quien lo revisó lo sigue encontrando en Expedientes
            Livewire::withQueryParams(['buscar' => $expediente->codigo, 'pestana' => 'anulados'])
                ->test(Bandeja::class, ['seccion' => 'expedientes'])
                ->assertSee($expediente->codigo);
        }
    }

    public function test_cada_uno_entra_solo_a_lo_suyo(): void
    {
        $expediente = $this->registrar();

        // Lo que Secretaría aún no recibe no lo ven las otras oficinas; Administración, sí
        $this->conSesion($this->secretaria, AccesoPersonal::GUARD)->get(route('tramite.personal.recepcion'))->assertOk()->assertSee($expediente->codigo);
        $this->get(route('tramite.personal.evaluacion'))->assertForbidden();
        $this->conSesion($this->contable, AccesoPersonal::GUARD)->get(route('tramite.personal.recepcion'))->assertForbidden();
        $this->get(route('tramite.personal.inicio'))->assertOk()->assertDontSee($expediente->codigo);
        $this->get(route('tramite.personal.expediente', $expediente))->assertNotFound();
        $this->conSesion($this->administrador(), AccesoPersonal::GUARD)->get(route('tramite.personal.inicio'))->assertOk()->assertSee($expediente->codigo);
        $this->get(route('tramite.personal.recepcion'))->assertForbidden();
        $this->get(route('tramite.personal.expediente', $expediente))->assertOk();
    }

    public function test_bandejas_del_personal(): void
    {
        $this->travelTo('2031-03-12 10:00');   // el más reciente de cada pestaña es el de esta prueba
        $expediente = $this->registrar();
        $codigo = $expediente->codigo;
        $bandeja = fn (string $seccion, array $filtros = []) => Livewire::withQueryParams($filtros + ['por_pagina' => 50])->test(Bandeja::class, ['seccion' => $seccion]);

        $this->en($this->secretaria);
        $bandeja('recepcion', ['pestana' => 'recibir'])
            ->assertSee($codigo)
            ->assertSeeInOrder(['Por recibir', 'Por emitir', 'En firma', 'Por entregar', 'En revisión']);

        // Contabilidad no lo ve hasta que Secretaría lo recibe
        $this->en($this->contable);
        $bandeja('evaluacion', ['pestana' => 'revisar'])->assertDontSee($codigo);
        $bandeja('expedientes', ['buscar' => $codigo])->assertDontSee($expediente->nombreEstudiante())->assertSee('Ningún expediente coincide');

        // Recibido: le toca a Coordinación; Contabilidad ya lo encuentra, pero aún no está en su cola
        $this->flujo->recibir($expediente, $this->secretaria);
        $bandeja('evaluacion', ['pestana' => 'revisar'])->assertDontSee($codigo);
        $bandeja('expedientes', ['buscar' => $codigo])
            ->assertSee($expediente->nombreEstudiante())
            ->set('buscar', 'no-existe-'.$codigo)
            ->assertSee('Ningún expediente coincide')
            ->call('limpiar')
            ->assertSet('buscar', '')
            ->assertSee($codigo);

        $this->en($this->coordinador);
        $bandeja('evaluacion', ['pestana' => 'revisar'])
            ->assertSee($codigo)
            ->assertSeeInOrder(['Por revisar', 'Por informar', 'Esperan corrección', 'Atendidos'])
            ->assertDontSee('Con deuda')
            ->call('pestana', 'atendidos')
            ->assertDontSee($codigo);

        // Aprobado: pasa a la cola de Contabilidad, que no tiene informe ni observados
        $this->flujo->aprobar($expediente, $this->coordinador);
        $this->en($this->contable);
        $bandeja('evaluacion', ['pestana' => 'revisar'])
            ->assertSee($codigo)
            ->assertSeeInOrder(['Por revisar', 'Con deuda', 'Atendidos'])
            ->assertDontSee('Por informar')
            ->assertDontSee('Esperan corrección');

        $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(200, 'Pensión de diciembre.'));
        $bandeja('evaluacion', ['pestana' => 'con_deuda'])->assertSee($codigo);

        // Sin deuda: Coordinación lo tiene en «Por informar»
        $this->flujo->sinDeuda($expediente, $this->contable);
        $bandeja('evaluacion', ['pestana' => 'atendidos'])->assertSee($codigo);
        $this->en($this->coordinador);
        $bandeja('evaluacion', ['pestana' => 'informar'])->assertSee($codigo)->assertSee('Informar');

        // Con el informe, Secretaría lo tiene por emitir
        $this->flujo->informar($expediente, $this->coordinador);
        $this->en($this->secretaria);
        $bandeja('recepcion', ['pestana' => 'emitir'])->assertSee($codigo)->assertSee('Emitir');
        $bandeja('recepcion', ['pestana' => 'recibir'])->assertDontSee($codigo);
    }

    public function test_el_detalle_vuelve_a_la_bandeja_de_origen(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $pagina = fn (Usuario $usuario, string $desde) => $this->conSesion($usuario, AccesoPersonal::GUARD)
            ->get(route('tramite.personal.expediente', [$expediente, 'desde' => $desde]))->assertOk();

        $pagina($this->secretaria, 'recepcion')->assertViewHas('desde', 'recepcion')
            ->assertViewHas('volver', fn (string $url) => str_starts_with($url, route('tramite.personal.recepcion')));

        // Contabilidad no tiene la bandeja de Secretaría: vuelve a Expedientes
        $pagina($this->contable, 'recepcion')->assertDontSee('Bandeja de Secretaría')
            ->assertViewHas('volver', fn (string $url) => str_starts_with($url, route('tramite.personal.expedientes')));

        // Desde el inicio, «Volver» regresa al inicio
        $pagina($this->contable, 'inicio')->assertViewHas('desde', 'inicio')->assertViewHas('volver', route('tramite.personal.inicio'));
    }

    public function test_el_expediente_avanza_desde_el_detalle(): void
    {
        $expediente = $this->registrar();
        $corto = $expediente->nombreCorto();
        $personal = function (Usuario $usuario) use ($expediente) {
            $this->en($usuario);

            return Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()]);
        };
        $suyo = function () use ($expediente) {
            $this->en($this->estudiante);

            return Livewire::test(DetalleDelEstudiante::class, ['expediente' => $expediente->fresh()]);
        };

        $personal($this->contable)->assertNotFound();

        // Tras cada paso, el menú y la campana reciben cuántos pendientes quedan
        $porRecibir = app(Colas::class)->porBandeja($this->secretaria)['recepcion'];
        $personal($this->secretaria)
            ->call('recibir')
            ->assertSee('Recibiste la solicitud')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['bandejas']['recepcion'] === $porRecibir - 1
                && $datos['total'] === array_sum($datos['bandejas']));
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        // Coordinación observa
        $personal($this->coordinador)
            ->call('abrir', 'observar')
            ->set('requisitos', ['solicitud'])
            ->set('texto', 'La solicitud no indica el semestre de egreso.')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSet('formulario', '')
            ->assertSee('Enviaste tu observación');
        $this->assertEstado(EstadoExpediente::Observado, $expediente);
        Event::assertDispatched(ExpedienteObservado::class);

        // El estudiante corrige desde su detalle: sin el documento no se envía
        $porAtender = Expediente::esperanAlEstudiante((int) $expediente->id_persona)->count();
        $suyo()
            ->assertSee('«La solicitud no indica el semestre de egreso.»', false)
            ->call('abrir', 'corregir')
            ->call('enviarCorreccion')
            ->assertHasErrors('archivos.solicitud')
            ->set('archivos.solicitud', $this->pdf('solicitud-corregida.pdf'))
            ->call('enviarCorreccion')
            ->assertHasNoErrors()
            ->assertSee('Enviaste tu corrección')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['total'] === $porAtender - 1);
        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);

        $porRevisar = app(Colas::class)->porBandeja($this->coordinador)['evaluacion'];
        $personal($this->coordinador)
            ->assertSee('Solicitud simple corregida')
            ->call('aprobar')
            ->assertDispatchedBrowserEvent('tramite-pendientes', fn ($evento, $datos) => $datos['bandejas']['evaluacion'] === $porRevisar - 1);
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);

        // Contabilidad anota una deuda por ciclo
        $personal($this->contable)
            ->call('abrir', 'con-deuda')
            ->assertSet('cuadro.0.ciclo', 'I ciclo')
            ->set('cuadro.1.detalle', 'Pensiones de enseñanza.')
            ->set('cuadro.1.saldo', '450,50')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Generaste el Informe de verificación de pagos N°');
        $this->assertEstado(EstadoExpediente::ConDeuda, $expediente);
        $this->assertSame('450.50', $expediente->fresh()->evaluaciones->firstWhere('estado.value', 'con_deuda')->monto_deuda);
        Event::assertDispatched(ExpedienteConDeuda::class);

        // El estudiante ve su saldo y avisa que pagó
        $suyo()
            ->assertSee('Te falta pagar S/ 450.50 para seguir con tu constancia')
            ->assertSee('II ciclo')
            ->call('abrir', 'pague')
            ->assertSee('Te faltaba pagar')
            ->set('comentario', 'Pagué en el banco.')
            ->call('avisarPago')
            ->assertSee('Le avisaste a Contabilidad que ya pagaste');
        $this->assertEstado(EstadoExpediente::RevisionPagos, $expediente);

        $personal($this->contable)
            ->assertSee("{$corto} avisó que ya pagó: ¿le queda alguna deuda?")
            ->call('abrir', 'sin-deuda')
            ->assertSet('informe.fecha', now()->toDateString())
            ->set('informe.conclusion', 'No mantiene deuda con la Escuela de Posgrado.')
            ->call('vistaPrevia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => str_contains($datos['html'], 'VISTA PREVIA')
                && str_contains($datos['html'], 'No mantiene deuda con la Escuela de Posgrado.'))
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Generaste el Informe de no adeudo N°');
        $this->assertEstado(EstadoExpediente::EnInforme, $expediente);
        $this->assertSame('No mantiene deuda con la Escuela de Posgrado.', $expediente->fresh()->informes->last()->conclusion);

        $personal($this->coordinador)
            ->call('abrir', 'informe')
            ->call('enviar')
            ->assertHasErrors(['informe.confirmado' => 'accepted'])
            ->set('informe.confirmado', true)
            ->call('enviar')
            ->assertHasNoErrors();
        $this->assertEstado(EstadoExpediente::PorEmitir, $expediente);
        $this->assertSame(['deuda', 'no_adeudo', 'direccion'], $expediente->fresh()->informes->pluck('clase.value')->all());

        $personal($this->secretaria)
            ->set('aMano.fecha_egreso', '2024-08-04')
            ->call('vistaPreviaConstancia')
            ->assertDispatchedBrowserEvent('tramite-vista-previa', fn ($evento, $datos) => str_contains($datos['html'], 'MUESTRA')
                && str_contains($datos['html'], 'el 04 de agosto del 2024') && str_contains($datos['html'], 'N°CE'))
            ->call('generarConstancia')
            ->assertHasNoErrors()
            ->call('firmar')
            ->call('abrir', 'entregar')
            ->assertSet('recibe', 'titular')
            ->call('enviar')
            ->assertHasNoErrors()
            ->assertSee('Entregaste la constancia');

        $expediente->refresh();
        $this->assertSame(EstadoExpediente::Entregado, $expediente->estado);
        $this->assertTrue($expediente->entregadaAlTitular());
        $this->assertNotNull($expediente->constancia);
        Event::assertDispatched(ConstanciaLista::class);

        // Y él ve que la recogió
        $suyo()->assertSee('Recibiste tu constancia de egresado');
    }

    public function test_al_generar_un_informe_avisa_si_falta_el_director_o_el_nombre_del_anio(): void
    {
        Ajuste::query()->delete();
        $anio = now()->year;
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $this->en($this->contable);
        $formulario = fn () => Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()])->call('abrir', 'sin-deuda');

        $formulario()->assertSee("Faltan el nombre del director y el nombre del año {$anio}.");

        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, 'Dr. Daniel Prueba Director', $this->administrador());
        $formulario()->assertSee("Falta el nombre del año {$anio}.")->assertDontSee('el nombre del director');

        Ajuste::guardar(Ajuste::claveDelAnio($anio), 'Año de Prueba del Trámite', $this->administrador());
        $formulario()->assertDontSee("el nombre del año {$anio}");
    }

    public function test_un_paso_que_no_le_toca_no_cambia_nada(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $ve = function (Usuario $usuario) use ($expediente) {
            $this->en($usuario);

            return Livewire::test(DetalleExpediente::class, ['expediente' => $expediente->fresh()]);
        };

        // Contabilidad no revisa antes de su turno; Coordinación no hace el informe antes de tiempo ni anula
        $ve($this->contable)->call('abrir', 'sin-deuda')->assertSet('formulario', '');
        $ve($this->coordinador)->call('abrir', 'informe')->assertSet('formulario', '');
        $ve($this->coordinador)
            ->assertDontSee('Anular expediente')
            ->call('abrir', 'anular')
            ->assertSet('formulario', '') // un formulario que no le toca no llega a abrirse
            ->set('texto', 'Un motivo suficientemente largo.')
            ->call('enviar');
        // Y si escribe el nombre del formulario en la petición, tampoco
        $ve($this->coordinador)->set('formulario', 'anular')->set('texto', 'Un motivo suficientemente largo.')->call('enviar');

        $this->assertEstado(EstadoExpediente::RevisionAcademica, $expediente);
        $this->assertTrue($expediente->fresh()->evaluaciones->every(fn ($e) => $e->estado->value === 'pendiente'));
    }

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

        $this->en($this->estudiante);
        Livewire::test(MisTramites::class)
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 10 && $p->count() === 10 && $p->total() >= 12)
            ->assertSee('por página');
        Livewire::withQueryParams(['por_pagina' => 25])->test(MisTramites::class)
            ->assertViewHas('expedientes', fn ($p) => $p->perPage() === 25 && $p->count() === min(25, $p->total()));
    }

    /* ------------------------------------------------------------------ Apoyo */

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
