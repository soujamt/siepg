<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Enums\Tramite\SerieCorrelativo;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteObservado;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Admitido;
use App\Models\ConceptoPago;
use App\Models\Pago;
use App\Models\Tramite\Area;
use App\Models\Tramite\Correlativo;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\FlujoExpediente;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Flujo completo del expediente contra la base local de SIEPG. Cada prueba se revierte al terminar
 * y los archivos van a un disco falso.
 *
 * Necesita los catálogos y los usuarios de prueba:
 *   php artisan db:seed --class="Database\Seeders\Tramite\UsuariosPruebaSeeder"
 * Sin esos usuarios (que solo existen en local) las pruebas se saltan.
 */
class FlujoExpedienteTest extends TestCase
{
    use DatabaseTransactions;

    private FlujoExpediente $flujo;

    private Usuario $secretaria;

    private Usuario $contable;

    private Usuario $coordinador;

    private Area $coordinacion;

    private Area $contabilidad;

    private Tipo $egresado;

    private UsuarioEstudiante $estudiante;

    private Admitido $admitido;

    private UsuarioEstudiante $otroEstudiante;

    protected function setUp(): void
    {
        parent::setUp();

        $usuarios = Usuario::query()
            ->whereIn('usuario_correo', ['secretaria@tramite.test', 'contabilidad@tramite.test', 'coordinacion@tramite.test'])
            ->get()->keyBy('usuario_correo');

        if ($usuarios->count() < 3) {
            $this->markTestSkipped('Faltan los usuarios de prueba: ejecuta UsuariosPruebaSeeder en local.');
        }

        Storage::fake(AlmacenDocumentos::DISCO);
        Event::fake([ExpedienteObservado::class, ConstanciaLista::class, ExpedienteAnulado::class]);

        $this->flujo = app(FlujoExpediente::class);
        $this->secretaria = $usuarios['secretaria@tramite.test'];
        $this->contable = $usuarios['contabilidad@tramite.test'];
        $this->coordinador = $usuarios['coordinacion@tramite.test'];
        $this->coordinacion = Area::where('codigo', Area::COORDINACION)->firstOrFail();
        $this->contabilidad = Area::where('codigo', Area::CONTABILIDAD)->firstOrFail();

        $concepto = ConceptoPago::create([
            'concepto_pago' => 'Constancia de egresado (prueba)',
            'concepto_pago_monto' => 70,
            'concepto_pago_estado' => 1,
        ]);
        $this->egresado = Tipo::where('codigo', 'egresado')->firstOrFail();
        $this->egresado->update(['id_concepto_pago' => $concepto->id_concepto_pago, 'activo' => true]);

        $this->admitido = Admitido::query()
            ->whereIn('id_persona', UsuarioEstudiante::query()->select('id_persona'))
            ->orderBy('id_admitido')
            ->firstOrFail();
        $this->estudiante = UsuarioEstudiante::where('id_persona', $this->admitido->id_persona)->firstOrFail();
        $this->otroEstudiante = UsuarioEstudiante::where('id_persona', '!=', $this->admitido->id_persona)->firstOrFail();
    }

    public function test_flujo_completo_de_una_constancia_de_egresado(): void
    {
        $expediente = $this->registrar();

        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado);
        $this->assertMatchesRegularExpression('/^EXP-\d{4}-\d{4}$/', $expediente->codigo);
        $this->assertSame('70.00', $expediente->monto);
        $this->assertCount(2, $expediente->documentosVigentes);
        foreach ($expediente->documentos as $documento) {
            Storage::disk(AlmacenDocumentos::DISCO)->assertExists($documento->ruta);
        }

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::EnEvaluacion, $expediente->estado);
        $this->assertEqualsCanonicalizing(['coordinacion', 'contabilidad'], $expediente->evaluaciones->map->area->pluck('codigo')->all());
        $this->assertTrue(Expediente::pendientesDeArea($this->coordinacion)->whereKey($expediente->getKey())->exists());
        $this->assertTrue(Expediente::pendientesDeArea($this->contabilidad)->whereKey($expediente->getKey())->exists());

        $expediente = $this->flujo->darConformidad($expediente, $this->contabilidad, $this->contable);
        $this->assertSame(EstadoExpediente::EnEvaluacion, $expediente->estado);
        $this->assertSame('Contador', $this->evaluacionDe($expediente, $this->contabilidad)->cargo);

        $expediente = $this->flujo->observar($expediente, $this->coordinacion, $this->coordinador, 'El récord no corresponde al semestre 2026-I.');
        $this->assertSame(EstadoExpediente::Observado, $expediente->estado);
        Event::assertDispatched(ExpedienteObservado::class, fn (ExpedienteObservado $e) => $e->area->is($this->coordinacion) && $e->expediente->is($expediente));

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf('record-2026-II.pdf')], 'Adjunto el récord actualizado.');
        $this->assertSame(EstadoExpediente::EnEvaluacion, $expediente->estado);
        $record = $expediente->documentos->where('id_tramite_requisito', $this->requisito('record'))->sortBy('version')->values();
        $this->assertSame([1, 2], $record->pluck('version')->all());
        $this->assertSame([false, true], $record->pluck('vigente')->all());
        $this->assertSame(EstadoEvaluacion::Conforme, $this->evaluacionDe($expediente, $this->contabilidad)->estado, 'Contabilidad no repite su revisión');
        $this->assertSame(EstadoEvaluacion::Pendiente, $this->evaluacionDe($expediente, $this->coordinacion)->estado);
        $this->assertSame(1, $this->evaluacionDe($expediente, $this->coordinacion)->veces_observado);
        $this->assertFalse(Expediente::pendientesDeArea($this->contabilidad)->whereKey($expediente->getKey())->exists());

        $expediente = $this->flujo->darConformidad($expediente, $this->coordinacion, $this->coordinador);
        $this->assertSame(EstadoExpediente::PorEmitir, $expediente->estado);
        $this->assertNotNull($expediente->conforme_at);

        $expediente = $this->flujo->emitir($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::Emitido, $expediente->estado);
        $this->assertMatchesRegularExpression('/^\d{3}-\d{4}-EPG$/', $expediente->constancia->numero);

        $expediente = $this->flujo->firmar($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::Listo, $expediente->estado);
        Event::assertDispatched(ConstanciaLista::class, fn (ConstanciaLista $e) => $e->expediente->is($expediente));

        $expediente = $this->flujo->entregar($expediente, $this->secretaria, 'El mismo estudiante');
        $this->assertSame(EstadoExpediente::Entregado, $expediente->estado);
        $this->assertSame('El mismo estudiante', $expediente->entregado_a);

        $movimientos = $expediente->movimientos;
        $this->assertSame(
            ['registrar', 'recibir', 'conformidad', 'observar', 'subsanar', 'conformidad', 'emitir', 'firmar', 'entregar'],
            $movimientos->map(fn ($m) => $m->accion->value)->all(),
        );
        $this->assertSame(
            ['registrado', 'en_evaluacion', 'en_evaluacion', 'observado', 'en_evaluacion', 'por_emitir', 'emitido', 'listo', 'entregado'],
            $movimientos->map(fn ($m) => $m->estado_nuevo->value)->all(),
        );
        $this->assertSame($this->estudiante->id_usuario_estudiante, $movimientos[0]->id_usuario_estudiante);
        $this->assertSame('Sara Prueba Secretaría', $movimientos[1]->actor);
        $this->assertStringContainsString('Coordinación Académica y Contabilidad', $movimientos[1]->descripcion);
        $this->assertStringContainsString('Comentario: Adjunto el récord actualizado.', $movimientos[4]->descripcion);
        Event::assertDispatchedTimes(ExpedienteObservado::class, 1);
    }

    public function test_secretaria_observa_al_recibir_y_el_estudiante_subsana(): void
    {
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'La solicitud no tiene firma.');
        $this->assertSame(EstadoExpediente::Observado, $expediente->estado);
        Event::assertDispatched(ExpedienteObservado::class, fn (ExpedienteObservado $e) => $e->area->codigo === Area::SECRETARIA);

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['solicitud' => $this->pdf('solicitud-firmada.pdf')]);
        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado, 'Vuelve a la bandeja de Secretaría');

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::EnEvaluacion, $expediente->estado);
        $secretaria = $expediente->evaluaciones->first(fn ($e) => $e->area->codigo === Area::SECRETARIA);
        $this->assertSame(EstadoEvaluacion::Conforme, $secretaria->estado);
        $this->assertSame(3, $expediente->evaluaciones->count());
    }

    public function test_rechaza_pagos_que_no_sirven(): void
    {
        $casos = [
            'Contabilidad aún no valida' => $this->pago(verificacion: 1),
            'no está registrado a tu nombre' => $this->pago(idPersona: $this->otroEstudiante->id_persona),
            'no corresponde a esta constancia' => $this->pago(idConcepto: 1),
            'es menor al costo' => $this->pago(monto: 50),
        ];

        foreach ($casos as $mensaje => $pago) {
            $this->assertRechaza($mensaje, fn () => $this->registrar($pago));
        }

        $pago = $this->pago();
        $expediente = $this->registrar($pago);
        $this->assertRechaza("ya se usó en el expediente {$expediente->codigo}", fn () => $this->registrar($pago));
        $this->assertCount(2, Storage::disk(AlmacenDocumentos::DISCO)->allFiles(), 'Solo quedan los archivos del expediente registrado');
    }

    public function test_rechaza_archivos_que_no_sirven(): void
    {
        $casos = [
            'Falta adjuntar: Récord académico' => ['solicitud' => $this->pdf()],
            'Récord académico: debe ser un archivo PDF' => ['solicitud' => $this->pdf(), 'record' => UploadedFile::fake()->image('record.jpg')],
            'Récord académico: el archivo pasa de 5 MB' => ['solicitud' => $this->pdf(), 'record' => $this->pdf('record.pdf', 6000)],
            'no corresponden a esta constancia' => ['solicitud' => $this->pdf(), 'record' => $this->pdf(), 'dni' => $this->pdf()],
        ];

        foreach ($casos as $mensaje => $archivos) {
            $this->assertRechaza($mensaje, fn () => $this->registrar(archivos: $archivos));
        }

        $this->assertSame([], Storage::disk(AlmacenDocumentos::DISCO)->allFiles());
        $this->assertSame(0, Expediente::where('id_persona', $this->estudiante->id_persona)->count());
    }

    public function test_no_registra_constancias_inactivas_ni_programas_ajenos(): void
    {
        $this->egresado->update(['activo' => false]);
        $this->assertRechaza('no está disponible', fn () => $this->registrar());

        $this->egresado->update(['activo' => true]);
        $ajeno = Admitido::where('id_persona', '!=', $this->estudiante->id_persona)->firstOrFail();
        $this->assertRechaza('El programa elegido no corresponde', fn () => $this->flujo->registrar(
            $this->estudiante, $this->egresado, $ajeno, $this->pago(), $this->archivos()));
    }

    public function test_cada_area_solo_hace_lo_suyo(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza('le corresponde a Secretaría Académica', fn () => $this->flujo->recibir($expediente, $this->contable));
        $expediente = $this->flujo->recibir($expediente, $this->secretaria);

        $this->assertRechaza('No perteneces a Contabilidad', fn () => $this->flujo->darConformidad($expediente, $this->contabilidad, $this->coordinador));
        $this->assertRechaza('No perteneces a Coordinación Académica', fn () => $this->flujo->observar($expediente, $this->coordinacion, $this->secretaria, 'x'));

        $secretaria = Area::where('codigo', Area::SECRETARIA)->firstOrFail();
        $this->assertRechaza('no evalúa expedientes', fn () => $this->flujo->darConformidad($expediente, $secretaria, $this->secretaria));

        $expediente = $this->flujo->observar($expediente, $this->coordinacion, $this->coordinador, 'Falta el récord actualizado.');
        $this->assertRechaza('no es tuyo', fn () => $this->flujo->subsanar($expediente, $this->otroEstudiante, ['record' => $this->pdf()]));
    }

    public function test_no_permite_pasos_fuera_de_orden(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza("No se puede emitir la constancia de el expediente {$expediente->codigo} porque está por recibir",
            fn () => $this->flujo->emitir($expediente, $this->secretaria));
        $this->assertRechaza('porque está por recibir', fn () => $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf()]));

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertRechaza('porque está en evaluación', fn () => $this->flujo->recibir($expediente, $this->secretaria));

        $expediente = $this->flujo->darConformidad($expediente, $this->contabilidad, $this->contable);
        $this->assertRechaza('Contabilidad ya evaluó', fn () => $this->flujo->darConformidad($expediente, $this->contabilidad, $this->contable));
        $this->assertRechaza('Escribe la observación', fn () => $this->flujo->observar($expediente, $this->coordinacion, $this->coordinador, '   '));
    }

    public function test_anular_un_expediente(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza('le corresponde a Secretaría Académica o Administración del módulo',
            fn () => $this->flujo->anular($expediente, $this->contable, 'Error'));

        $expediente = $this->flujo->anular($expediente, $this->secretaria, 'El estudiante pidió otra constancia.');
        $this->assertSame(EstadoExpediente::Anulado, $expediente->estado);
        $this->assertSame('El estudiante pidió otra constancia.', $expediente->motivo_anulacion);
        Event::assertDispatched(ExpedienteAnulado::class);
        $this->assertRechaza('porque está anulado', fn () => $this->flujo->anular($expediente, $this->secretaria, 'Otra vez'));

        $administrador = Usuario::query()
            ->whereHas('trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 3)->where('trabajador_tipo_trabajador_estado', 1)
                ->whereHas('trabajador.administrativo', fn ($q) => $q->where('id_area_administrativo', 3)->where('administrativo_estado', 1)))
            ->firstOrFail();
        $otro = $this->flujo->anular($this->registrar(), $administrador, 'Registro duplicado.');
        $this->assertSame(EstadoExpediente::Anulado, $otro->estado);
    }

    public function test_pagos_disponibles_y_numeracion(): void
    {
        $pago = $this->pago();
        $this->assertTrue($this->flujo->pagosDisponibles($this->estudiante, $this->egresado)->contains($pago));

        Correlativo::fijar(SerieCorrelativo::Expediente, (int) now()->year, 120);
        $expediente = $this->registrar($pago);

        $this->assertSame(sprintf('EXP-%d-0121', now()->year), $expediente->codigo);
        $this->assertFalse($this->flujo->pagosDisponibles($this->estudiante, $this->egresado)->contains($pago));
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function registrar(?Pago $pago = null, ?array $archivos = null): Expediente
    {
        return $this->flujo->registrar(
            $this->estudiante,
            $this->egresado,
            $this->admitido,
            $pago ?? $this->pago(),
            $archivos ?? $this->archivos(),
            'Para mi trámite de grado.',
        );
    }

    private function pago(int $verificacion = 2, ?int $idPersona = null, ?int $idConcepto = null, float $monto = 70): Pago
    {
        return Pago::create([
            'pago_documento' => '00000000',
            'pago_operacion' => 'PRUEBA-'.uniqid(),
            'pago_monto' => $monto,
            'pago_fecha' => now()->toDateString(),
            'pago_estado' => 1,
            'pago_verificacion' => $verificacion,
            'id_canal_pago' => 1,
            'id_concepto_pago' => $idConcepto ?? $this->egresado->id_concepto_pago,
            'id_persona' => $idPersona ?? $this->estudiante->id_persona,
        ]);
    }

    private function archivos(): array
    {
        return ['solicitud' => $this->pdf('solicitud.pdf'), 'record' => $this->pdf('record.pdf')];
    }

    private function pdf(string $nombre = 'documento.pdf', int $kb = 200): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function requisito(string $codigo): int
    {
        return $this->egresado->requisitos()->where('codigo', $codigo)->value('tramite_requisito.id_tramite_requisito');
    }

    private function evaluacionDe(Expediente $expediente, Area $area)
    {
        return $expediente->evaluaciones()->where('id_tramite_area', $area->id_tramite_area)->firstOrFail();
    }

    private function assertRechaza(string $mensaje, Closure $accion): void
    {
        try {
            $accion();
            $this->fail("Se esperaba TramiteException con «{$mensaje}»");
        } catch (TramiteException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());
        }
    }
}
