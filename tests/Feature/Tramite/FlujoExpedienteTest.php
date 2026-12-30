<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Enums\Tramite\SerieCorrelativo;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Admitido;
use App\Models\Programa;
use App\Models\Tramite\Area;
use App\Models\Tramite\Correlativo;
use App\Models\Tramite\Expediente;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\CarpetaDeIngreso;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Historial;
use App\Services\Tramite\Pedido;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Flujo completo del expediente contra la base local de SIEPG. Cada prueba se revierte al terminar
 * y los archivos van a un disco falso. Los datos de prueba salen de PreparaTramite.
 */
class FlujoExpedienteTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class, ExpedienteConDeuda::class, ConstanciaLista::class, ExpedienteAnulado::class]);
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

        // Secretaría recibe: pasa a la revisión académica; Contabilidad espera su turno
        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::RevisionAcademica, $expediente->estado);
        $this->assertSame(['coordinacion', 'contabilidad'], $expediente->evaluaciones->map->area->pluck('codigo')->all());
        $this->assertRechaza('porque está en revisión académica', fn () => $this->flujo->sinDeuda($expediente, $this->contable));

        // Coordinación observa, el estudiante corrige y vuelve a Coordinación
        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'El récord no corresponde al semestre 2026-I.');
        $this->assertSame(EstadoExpediente::Observado, $expediente->estado);
        Event::assertDispatched(ExpedienteObservado::class, fn (ExpedienteObservado $e) => $e->area->is($this->coordinacion) && $e->expediente->is($expediente));

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf('record-2026-II.pdf')], 'Adjunto el récord actualizado.');
        $this->assertSame(EstadoExpediente::RevisionAcademica, $expediente->estado);
        $record = $expediente->documentos->where('id_tramite_requisito', $this->requisito('record'))->sortBy('version')->values();
        $this->assertSame([1, 2], $record->pluck('version')->all());
        $this->assertSame([false, true], $record->pluck('vigente')->all());
        $this->assertSame(1, $this->evaluacionDe($expediente, $this->coordinacion)->veces_observado);

        // Coordinación aprueba: pasa a Contabilidad
        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $this->assertSame(EstadoExpediente::RevisionPagos, $expediente->estado);
        $this->assertSame('Coordinadora académica', $this->evaluacionDe($expediente, $this->coordinacion)->cargo);
        $this->assertRechaza('porque está en revisión de pagos', fn () => $this->flujo->informar($expediente, $this->coordinador));

        // Contabilidad: sin deuda, pasa al informe de Coordinación
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $this->assertSame(EstadoExpediente::EnInforme, $expediente->estado);
        $this->assertSame('Contador', $this->evaluacionDe($expediente, $this->contabilidad)->cargo);

        $expediente = $this->flujo->informar($expediente, $this->coordinador);
        $this->assertSame(EstadoExpediente::PorEmitir, $expediente->estado);
        $this->assertNotNull($expediente->informado_at);
        $this->assertSame($this->coordinador->id_usuario, $expediente->informado_por);
        $this->assertNotNull($expediente->conforme_at);

        $expediente = $this->flujo->emitir($expediente, $this->secretaria, $this->record());
        $this->assertSame(EstadoExpediente::Emitido, $expediente->estado);
        $this->assertMatchesRegularExpression('/^CE\d{3,}$/', $expediente->constancia->numero);
        $this->assertSame(['fecha_egreso' => '2024-08-04'], $expediente->constancia->datos, 'Guarda solo lo que lleva el texto');

        $expediente = $this->flujo->firmar($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::Listo, $expediente->estado);
        Event::assertDispatched(ConstanciaLista::class, fn (ConstanciaLista $e) => $e->expediente->is($expediente));

        $expediente = $this->flujo->entregar($expediente, $this->secretaria, 'El mismo estudiante');
        $this->assertSame(EstadoExpediente::Entregado, $expediente->estado);
        $this->assertSame('El mismo estudiante', $expediente->entregado_a);

        $movimientos = $expediente->movimientos;
        $this->assertSame(
            ['registrar', 'recibir', 'observar', 'subsanar', 'aprobar', 'sin_deuda', 'informar', 'emitir', 'firmar', 'entregar'],
            $movimientos->map(fn ($m) => $m->accion->value)->all(),
        );
        $this->assertSame(
            ['registrado', 'revision_academica', 'observado', 'revision_academica', 'revision_pagos', 'en_informe', 'por_emitir', 'emitido', 'listo', 'entregado'],
            $movimientos->map(fn ($m) => $m->estado_nuevo->value)->all(),
        );
        $this->assertSame($this->estudiante->id_usuario_estudiante, $movimientos[0]->id_usuario_estudiante);
        $this->assertSame('Sara Prueba Secretaría', $movimientos[1]->actor);
        $this->assertSame('Recibió la solicitud y la envió a Coordinación Académica para la revisión académica.', $movimientos[1]->descripcion);
        $this->assertStringContainsString('Comentario: Adjunto el récord actualizado.', $movimientos[3]->descripcion);
        $this->assertSame('Aprobó la revisión académica. Pasó a Contabilidad para la revisión de pagos.', $movimientos[4]->descripcion);
        $this->assertMatchesRegularExpression('/^Verificó los pagos: no tiene deuda\. Generó el Informe de no adeudo Nº \d{3}\/[A-Z]{2,4} y pasó a Coordinación Académica para el informe\.$/u', $movimientos[5]->descripcion);
        Event::assertDispatchedTimes(ExpedienteObservado::class, 1);
    }

    public function test_con_deuda_espera_el_pago_y_vuelve_a_contabilidad(): void
    {
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);

        $this->assertRechaza('Escribe el saldo pendiente de al menos un ciclo', fn () => $this->deuda(0, 'Pensiones del ciclo 2025-II.'));
        $this->assertRechaza('le corresponde a Contabilidad', fn () => $this->flujo->conDeuda($expediente, $this->coordinador, $this->deuda(450, 'Pensiones.')));

        $expediente = $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(450, 'Pensiones de enseñanza del ciclo 2025-II.'));
        $this->assertSame(EstadoExpediente::ConDeuda, $expediente->estado);
        $revision = $this->evaluacionDe($expediente, $this->contabilidad);
        $this->assertSame(EstadoEvaluacion::ConDeuda, $revision->estado);
        $this->assertSame('450.00', $revision->monto_deuda);
        $this->assertSame('VI ciclo: S/ 450.00 (Pensiones de enseñanza del ciclo 2025-II).', $revision->observacion);
        Event::assertDispatched(ExpedienteConDeuda::class, fn (ExpedienteConDeuda $e) => $e->expediente->is($expediente) && $e->monto === 450.0);
        $this->assertTrue(Expediente::esperanAlEstudiante($this->estudiante->id_persona)->whereKey($expediente->getKey())->exists());
        $this->assertRechaza('porque está con deuda', fn () => $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(100, 'Otra deuda.')));

        // El estudiante paga y avisa: vuelve a la revisión de pagos
        $this->assertRechaza('no es tuyo', fn () => $this->flujo->avisarPago($expediente, $this->otroEstudiante));
        $expediente = $this->flujo->avisarPago($expediente, $this->estudiante, 'Pagué el 10/12 en el banco.');
        $this->assertSame(EstadoExpediente::RevisionPagos, $expediente->estado);
        $this->assertSame(EstadoEvaluacion::Pendiente, $this->evaluacionDe($expediente, $this->contabilidad)->estado);
        $this->assertRechaza('porque está en revisión de pagos', fn () => $this->flujo->avisarPago($expediente, $this->estudiante));

        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $this->assertSame(EstadoExpediente::EnInforme, $expediente->estado);
        $revision = $this->evaluacionDe($expediente, $this->contabilidad);
        $this->assertNull($revision->monto_deuda);
        $this->assertSame(1, $revision->veces_observado);

        $this->assertSame(
            ['registrar', 'recibir', 'aprobar', 'con_deuda', 'avisar_pago', 'sin_deuda'],
            $expediente->movimientos->map(fn ($m) => $m->accion->value)->all(),
        );
        $this->assertMatchesRegularExpression('/^Verificó los pagos: tiene un saldo pendiente de S\/ 450\.00\. VI ciclo: S\/ 450\.00 \(Pensiones de enseñanza del ciclo 2025-II\)\. Generó el Informe de deuda Nº \d{3}\/[A-Z]{2,4}\.$/u', $expediente->movimientos[3]->descripcion);
        $this->assertStringContainsString('Comentario: Pagué el 10/12 en el banco.', $expediente->movimientos[4]->descripcion);
    }

    public function test_contabilidad_da_por_pagada_la_deuda_sin_esperar_el_aviso(): void
    {
        $expediente = $this->flujo->aprobar($this->flujo->recibir($this->registrar(), $this->secretaria), $this->coordinador);
        $expediente = $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(120, 'Matrícula del ciclo 2026-I.'));

        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);

        $this->assertSame(EstadoExpediente::EnInforme, $expediente->estado);
        $this->assertStringStartsWith('Verificó que el estudiante regularizó su deuda.', $expediente->movimientos->last()->descripcion);
    }

    public function test_secretaria_observa_al_recibir_y_el_estudiante_subsana(): void
    {
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'La solicitud no tiene firma.');
        $this->assertSame(EstadoExpediente::Observado, $expediente->estado);
        Event::assertDispatched(ExpedienteObservado::class, fn (ExpedienteObservado $e) => $e->area->codigo === Area::SECRETARIA);

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['solicitud' => $this->pdf('solicitud-firmada.pdf')]);
        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado, 'Vuelve a la bandeja de Secretaría');

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertSame(EstadoExpediente::RevisionAcademica, $expediente->estado);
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
            $this->estudiante, $this->egresado, Estudios::deAdmitido($ajeno), $this->pago(), $this->archivos()));
    }

    public function test_cada_area_solo_hace_lo_suyo(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza('le corresponde a Secretaría Académica', fn () => $this->flujo->recibir($expediente, $this->contable));
        $expediente = $this->flujo->recibir($expediente, $this->secretaria);

        $this->assertRechaza('le corresponde a Coordinación Académica', fn () => $this->flujo->aprobar($expediente, $this->contable));
        $this->assertRechaza('le corresponde a Coordinación Académica', fn () => $this->flujo->observar($expediente, $this->secretaria, 'x'));
        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);

        $this->assertRechaza('le corresponde a Contabilidad', fn () => $this->flujo->sinDeuda($expediente, $this->coordinador));
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);

        $this->assertRechaza('le corresponde a Coordinación Académica', fn () => $this->flujo->informar($expediente, $this->contable));
        $this->assertRechaza('le corresponde a Coordinación Académica', fn () => $this->flujo->informar($expediente, $this->secretaria));
    }

    public function test_no_permite_pasos_fuera_de_orden(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza("No se puede emitir la constancia de el expediente {$expediente->codigo} porque está por recibir",
            fn () => $this->flujo->emitir($expediente, $this->secretaria, $this->record()));
        $this->assertRechaza('porque está por recibir', fn () => $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf()]));
        $this->assertRechaza('porque está por recibir', fn () => $this->flujo->aprobar($expediente, $this->coordinador));

        $expediente = $this->flujo->recibir($expediente, $this->secretaria);
        $this->assertRechaza('porque está en revisión académica', fn () => $this->flujo->recibir($expediente, $this->secretaria));
        $this->assertRechaza('porque está en revisión académica', fn () => $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(10, 'Deuda.')));
        $this->assertRechaza('Escribe la observación', fn () => $this->flujo->observar($expediente, $this->coordinador, '   '));

        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $this->assertRechaza('porque está en revisión de pagos', fn () => $this->flujo->aprobar($expediente, $this->coordinador));
        $this->assertRechaza('porque está en revisión de pagos', fn () => $this->flujo->observar($expediente, $this->coordinador, 'Tarde.'));

        $expediente = $this->flujo->informar($this->flujo->sinDeuda($expediente, $this->contable), $this->coordinador);
        $this->assertRechaza('porque está por emitir', fn () => $this->flujo->informar($expediente, $this->coordinador));
        $this->assertRechaza('porque está por emitir', fn () => $this->flujo->sinDeuda($expediente, $this->contable));
    }

    public function test_coordinacion_pide_documentos_de_la_carpeta_de_ingreso(): void
    {
        $expediente = $this->flujo->recibir($this->registrar(), $this->secretaria);

        $this->assertRechaza('Escribe la observación', fn () => $this->flujo->observar($expediente, $this->coordinador, '', []));
        $this->assertRechaza('No se reconoce el documento «titulo»', fn () => $this->flujo->observar($expediente, $this->coordinador, '', ['titulo']));

        // El grado que piden: bachiller en maestría, maestro en doctorado
        $programa = $expediente->admitido->programa_proceso->programa_plan->programa;
        $grado = (int) $programa->programa_tipo === 2 ? 'maestro' : 'bachiller';
        $this->assertSame('Copia del grado de bachiller de la universidad de origen', CarpetaDeIngreso::documentos(null)['grado'][2]);
        $this->assertSame('Copia del registro de SUNEDU del grado de maestro',
            CarpetaDeIngreso::documentos((new Programa())->forceFill(['programa_tipo' => 2]))['sunedu'][2]);

        // Sin texto, solo la lista: el estudiante los trae en físico
        $expediente = $this->flujo->observar($expediente, $this->coordinador, '', ['dni', 'grado', 'dni']);
        $this->assertSame(CarpetaDeIngreso::AVISO."\n• Copia del grado de {$grado} de la universidad de origen.\n• Copia ampliada del DNI.",
            $expediente->revisionDe(Area::COORDINACION)->observacion, 'En el orden de la lista y sin repetidos');
        $this->assertSame("Observó en la revisión académica. Pidió traer en físico: el grado de {$grado} y el DNI ampliado.",
            $expediente->movimientos->last()->descripcion);
        Event::assertDispatched(ExpedienteObservado::class, fn (ExpedienteObservado $e) => str_contains($e->observacion, CarpetaDeIngreso::AVISO));

        // No tiene nada que subir: marca lo que ya entregó. Los que no le pidieron no cuentan
        $this->assertTrue(Pedido::pendiente($expediente)->soloFisico());
        $this->assertRechaza('Marca los documentos que ya entregaste', fn () => $this->flujo->subsanar($expediente, $this->estudiante, [], 'Entregué los documentos el lunes.', ['partida']));
        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, [], 'Entregué los documentos el lunes.', ['dni', 'grado']);
        $this->assertSame(EstadoExpediente::RevisionAcademica, $expediente->estado);
        $this->assertSame("Avisó que entregó en físico: el grado de {$grado} y el DNI ampliado. Comentario: Entregué los documentos el lunes.", $expediente->movimientos->last()->descripcion);
        $this->assertNull(Pedido::pendiente($expediente));
        $this->assertSame(['grado', 'dni'], array_keys(Pedido::de($expediente)->entregados()));
        $this->assertSame('Entregué los documentos el lunes.', Pedido::de($expediente)->comentario());

        // Con texto y la lista
        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'Falta la firma en la solicitud', ['partida']);
        $this->assertSame("Falta la firma en la solicitud\n\n".CarpetaDeIngreso::AVISO."\n• Copia de la partida de nacimiento.",
            $expediente->revisionDe(Area::COORDINACION)->observacion);
        $this->assertSame('Observó en la revisión académica: Falta la firma en la solicitud. Pidió traer en físico: la partida de nacimiento.',
            $expediente->movimientos->last()->descripcion);
    }

    public function test_la_oficina_marca_que_documento_corregir(): void
    {
        $this->assertRechaza('Hay documentos marcados que no son de esta solicitud',
            fn () => $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'Falta la firma.', ['titulo']));

        // Al recibir: solo la solicitud
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'La solicitud no tiene firma.', ['solicitud']);
        $pedido = Pedido::pendiente($expediente);
        $this->assertTrue($pedido->alRecibir());
        $this->assertSame('La solicitud no tiene firma.', $pedido->texto);
        $this->assertSame(['solicitud'], $pedido->porAdjuntar()->pluck('codigo')->all());

        // Un comentario no reemplaza el documento, y otro documento tampoco
        $this->assertRechaza('Adjunta la solicitud', fn () => $this->flujo->subsanar($expediente, $this->estudiante, [], 'Ya la firmé.'));
        $this->assertRechaza('Adjunta la solicitud', fn () => $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf()]));
        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['solicitud' => $this->pdf('firmada.pdf')], 'Ya la firmé.');
        $this->assertSame(['firmada.pdf'], Pedido::de($expediente)->enviados()->pluck('nombre_original')->all());

        // Coordinación observa al hacer el informe: Contabilidad ya terminó y no vuelve a revisar
        $expediente = $this->flujo->aprobar($this->flujo->recibir($expediente, $this->secretaria), $this->coordinador);
        $this->assertRechaza('porque está en revisión de pagos', fn () => $this->flujo->observar($expediente, $this->coordinador, 'Tarde.'));
        $expediente = $this->flujo->sinDeuda($expediente, $this->contable);
        $expediente = $this->flujo->observar($expediente, $this->coordinador, 'Al récord le falta el sello.', [], ['record']);
        $this->assertSame(EstadoExpediente::Observado, $expediente->estado);
        $this->assertSame('Observó al hacer el informe: Al récord le falta el sello.', $expediente->movimientos->last()->descripcion);
        $this->assertFalse(Pedido::pendiente($expediente)->alRecibir());

        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['record' => $this->pdf('sellado.pdf')]);
        $this->assertSame(EstadoExpediente::RevisionAcademica, $expediente->estado);
        $expediente = $this->flujo->aprobar($expediente, $this->coordinador);
        $this->assertSame(EstadoExpediente::EnInforme, $expediente->estado);
        $this->assertSame(EstadoEvaluacion::Conforme, $expediente->revisionDe(Area::CONTABILIDAD)->estado);
    }

    public function test_el_historial_dice_lo_mismo_a_cada_uno_con_sus_palabras(): void
    {
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'Falta la firma.', ['solicitud']);
        $expediente = $this->flujo->subsanar($expediente, $this->estudiante, ['solicitud' => $this->pdf('firmada.pdf')], 'Ya la firmé.');
        $expediente = $this->flujo->aprobar($this->flujo->recibir($expediente, $this->secretaria), $this->coordinador);
        $expediente = $this->flujo->conDeuda($expediente, $this->contable, $this->deuda(450));
        $expediente = $this->flujo->avisarPago($expediente, $this->estudiante, 'Pagué en el banco.');
        $expediente = $this->flujo->informar($this->flujo->sinDeuda($expediente, $this->contable), $this->coordinador);
        $expediente = $this->flujo->firmar($this->flujo->emitir($expediente, $this->secretaria, $this->record()), $this->secretaria);
        $expediente = $this->flujo->entregar($expediente, $this->secretaria, $expediente->nombreEstudiante());
        $expediente->cargarDetalle();

        $corto = $expediente->nombreCorto();
        $numero = $expediente->constancia->numero;
        $informe = $expediente->informes->keyBy(fn ($i) => $i->clase->value)->map->numero;
        $dicho = fn (bool $estudiante) => array_reverse(array_map(fn (array $e) => trim("{$e['quien']} {$e['que']} {$e['cita']}"), Historial::de($expediente, $estudiante)));

        $this->assertSame([
            "{$corto} registró la solicitud y adjuntó sus documentos.",
            'Secretaría Académica la observó antes de recibirla: pidió corregir la solicitud simple: Falta la firma.',
            "{$corto} envió la solicitud simple corregida. Ya la firmé.",
            'Secretaría Académica recibió la solicitud y la pasó a Coordinación Académica.',
            'Coordinación Académica aprobó la revisión académica y la pasó a Contabilidad.',
            "Contabilidad verificó los pagos: debe S/ 450.00. Generó el Informe de verificación de pagos N° {$informe['deuda']}.",
            "{$corto} avisó que ya pagó su deuda. Contabilidad volverá a revisar sus pagos. Pagué en el banco.",
            "Contabilidad verificó los pagos: ya no tiene deuda. Generó el Informe de no adeudo N° {$informe['no_adeudo']}.",
            "Coordinación Académica generó el Informe para Dirección N° {$informe['direccion']} y pasó el expediente a Secretaría.",
            "Secretaría Académica generó la constancia N° {$numero}.",
            "Secretaría Académica registró la firma del director. A {$corto} le llegó el correo para recogerla.",
            "Secretaría Académica entregó la constancia N° {$numero} a {$corto}.",
        ], $dicho(false));

        $suyo = implode("\n", $dicho(true));
        $this->assertStringContainsString('Secretaría Académica te pidió corregir la solicitud simple: Falta la firma.', $suyo);
        $this->assertStringContainsString('Tú enviaste la solicitud simple corregida. Ya la firmé.', $suyo);
        $this->assertStringContainsString('Contabilidad verificó tus pagos: tienes un saldo de S/ 450.00.', $suyo);
        $this->assertStringContainsString('Secretaría Académica te entregó la constancia.', $suyo);
        $this->assertStringNotContainsString('Informe', $suyo, 'Los informes son internos');
        $this->assertSame([null], array_values(array_unique(array_column(Historial::de($expediente, estudiante: true), 'persona'))), 'El estudiante no ve quién lo atendió');
    }

    public function test_anular_un_expediente(): void
    {
        $expediente = $this->registrar();

        $this->assertRechaza('le corresponde a Secretaría Académica o Administración del módulo',
            fn () => $this->flujo->anular($expediente, $this->contable, 'Error'));

        $this->assertNull($expediente->areaQueAnulo());
        $this->assertRechaza('El motivo no puede pasar de 500 caracteres.',
            fn () => $this->flujo->anular($expediente, $this->secretaria, str_repeat('a', 501)));

        $expediente = $this->flujo->anular($expediente, $this->secretaria, 'El estudiante pidió otra constancia.');
        $this->assertSame(EstadoExpediente::Anulado, $expediente->estado);
        $this->assertSame('El estudiante pidió otra constancia.', $expediente->motivo_anulacion);
        $this->assertSame(Area::SECRETARIA, $expediente->areaQueAnulo()->codigo);
        Event::assertDispatched(ExpedienteAnulado::class, fn (ExpedienteAnulado $e) => $e->area->codigo === Area::SECRETARIA);
        $this->assertRechaza('porque está anulado', fn () => $this->flujo->anular($expediente, $this->secretaria, 'Otra vez'));

        $otro = $this->flujo->anular($this->registrar(), $this->administrador(), 'Registro duplicado.');
        $this->assertSame(EstadoExpediente::Anulado, $otro->estado);
        $this->assertSame(Area::ADMINISTRACION, $otro->areaQueAnulo()->codigo);
    }

    public function test_al_anular_el_pago_queda_libre(): void
    {
        $pago = $this->pago();
        $anulado = $this->flujo->anular($this->registrar($pago), $this->secretaria, 'Pidió la constancia equivocada.');

        $this->assertTrue($this->flujo->pagosDisponibles($this->estudiante, $this->egresado)->contains($pago));
        $nuevo = $this->registrar($pago);
        $this->assertSame($pago->id_pago, $nuevo->id_pago);
        $this->assertSame($pago->id_pago, $anulado->fresh()->id_pago, 'El anulado conserva su pago para el historial');

        $this->assertFalse($this->flujo->pagosDisponibles($this->estudiante, $this->egresado)->contains($pago));
        $this->assertRechaza("Ese pago ya se usó en el expediente {$nuevo->codigo}", fn () => $this->registrar($pago));

        // La base de datos tampoco deja dos solicitudes vigentes con el mismo pago
        try {
            Expediente::query()->whereKey($anulado->getKey())->update(['estado' => EstadoExpediente::Registrado->value]);
            $this->fail('El índice único de id_pago_vigente debió frenar el cambio');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1]);
            $this->assertStringContainsString('id_pago_vigente_unique', $e->getMessage());
        }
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
