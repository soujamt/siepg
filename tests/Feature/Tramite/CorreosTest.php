<?php

namespace Tests\Feature\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Listeners\Tramite\AvisarAlEstudiante;
use App\Mail\Tramite\ConstanciaListaMail;
use App\Mail\Tramite\ExpedienteAnuladoMail;
use App\Mail\Tramite\ExpedienteConDeudaMail;
use App\Mail\Tramite\ExpedienteObservadoMail;
use App\Models\Persona;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\CarpetaDeIngreso;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Correos al estudiante en cada paso del trámite. Corren los pasos reales del flujo; la cola es síncrona
 * en las pruebas (phpunit.xml), así que el listener envía en el acto. Nada sale a un servidor de correo:
 * se usa Mail::fake o el mailer "array".
 */
class CorreosTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
    }

    public function test_avisa_cuando_un_area_observa(): void
    {
        Mail::fake();
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        Mail::assertNothingSent();

        $this->flujo->observar($expediente, $this->coordinador, 'El récord no corresponde al semestre 2026-I.');

        $correo = Mail::sent(ExpedienteObservadoMail::class)->sole();
        $correo->assertTo($this->correoDelEstudiante());
        $correo->assertHasSubject("Tu expediente {$expediente->codigo} fue observado");
        $correo->assertSeeInOrderInHtml([
            'Coordinación Académica revisó tu expediente',
            $expediente->codigo,
            'Constancia de egresado',
            'El récord no corresponde al semestre 2026-I.',
            'Coordinación Académica lo revisará otra vez',
        ]);
    }

    public function test_el_correo_lista_los_documentos_que_debe_traer(): void
    {
        Mail::fake();
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        $this->flujo->observar($expediente, $this->coordinador, 'Revisamos tu carpeta de ingreso.', ['partida', 'fotos']);

        Mail::sent(ExpedienteObservadoMail::class)->sole()->assertSeeInOrderInHtml([
            'Revisamos tu carpeta de ingreso.<br />',
            CarpetaDeIngreso::AVISO.'<br />',
            '• Copia de la partida de nacimiento.<br />',
            '• Tres fotos tamaño carné.',
            'entrega los documentos en la Escuela de Posgrado',
        ], false);
    }

    public function test_avisa_cuando_contabilidad_encuentra_deuda(): void
    {
        Mail::fake();
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $this->flujo->sinDeuda($expediente, $this->contable);
        Mail::assertNothingSent();

        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(450, 'Pensiones de enseñanza del ciclo 2025-II.'));

        $correo = Mail::sent(ExpedienteConDeudaMail::class)->sole();
        $correo->assertTo($this->correoDelEstudiante());
        $correo->assertHasSubject("Tu expediente {$expediente->codigo} tiene un saldo pendiente");
        $correo->assertSeeInOrderInHtml(['saldo pendiente de', 'S/ 450.00', 'VI ciclo: S/ 450.00 (Pensiones de enseñanza del ciclo 2025-II).', 'Ya pagué: avisar a Contabilidad']);
    }

    public function test_avisa_cuando_secretaria_observa_al_recibir(): void
    {
        Mail::fake();
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'La solicitud no tiene tu firma.');

        $correo = Mail::sent(ExpedienteObservadoMail::class)->sole();
        $correo->assertTo($this->correoDelEstudiante());
        $correo->assertSeeInHtml('Secretaría Académica revisó tu expediente');
        $correo->assertSeeInHtml('La solicitud no tiene tu firma.');
        $correo->assertSeeInHtml('Secretaría Académica lo revisará otra vez');
        $this->assertSame($expediente->codigo, $correo->expediente->codigo);
    }

    public function test_avisa_solo_cuando_la_constancia_esta_lista(): void
    {
        Mail::fake();
        $expediente = $this->flujo->emitir($this->revisado(), $this->secretaria, $this->record());
        Mail::assertNothingSent();

        $expediente = $this->flujo->firmar($expediente, $this->secretaria);
        $this->flujo->entregar($expediente, $this->secretaria, 'El mismo estudiante');

        Mail::assertNotSent(ExpedienteObservadoMail::class);
        Mail::assertNotSent(ExpedienteAnuladoMail::class);
        $correo = Mail::sent(ConstanciaListaMail::class)->sole();
        $correo->assertTo($this->correoDelEstudiante());
        $correo->assertHasSubject('Tu constancia de egresado está lista para recoger');
        $correo->assertSeeInOrderInHtml(['lista para recoger', "N° {$expediente->constancia->numero}", $expediente->codigo]);
    }

    public function test_avisa_cuando_se_anula(): void
    {
        Mail::fake();
        $expediente = $this->flujo->anular($this->registrar(), $this->secretaria, 'Pediste una constancia de egresado, pero aún no egresas.');

        $correo = Mail::sent(ExpedienteAnuladoMail::class)->sole();
        $correo->assertTo($this->correoDelEstudiante());
        $correo->assertHasSubject("Tu expediente {$expediente->codigo} fue anulado");
        $correo->assertSeeInHtml('Pediste una constancia de egresado, pero aún no egresas.');
    }

    public function test_un_paso_rechazado_no_envia_correo(): void
    {
        Mail::fake();
        $expediente = $this->flujo->anular($this->registrar(), $this->secretaria, 'Registro duplicado.');

        try {
            $this->flujo->anular($expediente, $this->secretaria, 'Otra vez');
            $this->fail('Se esperaba TramiteException');
        } catch (TramiteException) {
        }

        Mail::assertSent(ExpedienteAnuladoMail::class, 1);
    }

    public function test_sin_correo_valido_no_envia_y_queda_en_el_log(): void
    {
        Mail::fake();
        Log::spy();
        DB::table('persona')->where('id_persona', $this->estudiante->id_persona)->update(['correo' => 'sin correo']);

        $expediente = $this->flujo->anular($this->registrar(), $this->secretaria, 'Registro duplicado.');

        Mail::assertNothingSent();
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $mensaje) => str_contains($mensaje, $expediente->codigo) && str_contains($mensaje, 'no tiene un correo válido'));
    }

    public function test_el_aviso_va_en_la_cola_con_reintentos(): void
    {
        Queue::fake();
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);
        $this->flujo->observar($expediente, $this->coordinador, 'Falta el récord.');

        Queue::assertPushed(CallQueuedListener::class, 1);
        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === AvisarAlEstudiante::class
            && $job->method === 'expedienteObservado'
            && $job->tries === 3
            && $job->backoff === [60, 300]);
    }

    public function test_el_correo_enviado_lleva_el_logo_incrustado(): void
    {
        $this->flujo->anular($this->registrar(), $this->secretaria, 'Registro duplicado.');

        $enviados = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $enviados, 'Se envía por el mailer "array" de phpunit.xml');

        $email = $enviados->first()->getOriginalMessage();
        $this->assertSame($this->correoDelEstudiante(), $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('src="cid:', $email->getHtmlBody());
        $this->assertStringNotContainsString('assets-tramite', $email->getHtmlBody(), 'El logo no depende de que el servidor sea visible');
        $this->assertCount(1, $email->getAttachments());
        $this->assertSame('image/png', $email->getAttachments()[0]->getMediaType().'/'.$email->getAttachments()[0]->getMediaSubtype());
    }

    public function test_saluda_con_el_nombre_en_tipo_titulo(): void
    {
        $expediente = new Expediente(['codigo' => 'EXP-2026-0001']);
        $expediente->setRelation('tipo', new Tipo(['nombre' => 'Constancia de estudios']));
        $expediente->setRelation('persona', new Persona(['nombre' => 'JOSÉ ÁNGEL', 'nombre_completo' => 'JOSÉ ÁNGEL ÑAUPARI']));
        $expediente->setRelation('constancia', new Constancia(['numero' => 'C2026-0001']));

        (new ConstanciaListaMail($expediente))->assertSeeInHtml('Hola José Ángel:');

        $expediente->setRelation('persona', new Persona(['nombre' => '', 'nombre_completo' => 'JOSÉ ÁNGEL ÑAUPARI']));
        (new ConstanciaListaMail($expediente))->assertSeeInHtml('Hola José Ángel Ñaupari:');
    }

    private function correoDelEstudiante(): string
    {
        return trim(Persona::findOrFail($this->estudiante->id_persona)->correo);
    }
}
