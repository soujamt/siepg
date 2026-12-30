<?php

namespace Tests\Feature\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Events\Tramite\ExpedienteObservado;
use App\Exceptions\Tramite\TramiteException;
use App\Http\Livewire\Tramite\Estudiante\DetalleExpediente as DetalleDelEstudiante;
use App\Http\Livewire\Tramite\Personal\EditarTipo;
use App\Http\Livewire\Tramite\Personal\Tipos;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\ConceptoPago;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\PlantillaConstancia;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Livewire\Testing\TestableLivewire;
use Tests\TestCase;

/**
 * Mantenedor de tipos de constancia (solo Administración) y lo que pasa con las solicitudes
 * en trámite cuando cambian los requisitos de su tipo.
 */
class TiposTest extends TestCase
{
    use DatabaseTransactions;
    use PreparaTramite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTramite();
        Event::fake([ExpedienteObservado::class]);
    }

    public function test_solo_administracion_entra(): void
    {
        $this->conSesion($this->administrador())->get(route('tramite.personal.tipos'))
            ->assertOk()->assertSee('Tipos de constancia')->assertSee('Constancia de egresado')
            ->assertSee(route('tramite.personal.tipos.nuevo'))
            ->assertSee(route('tramite.personal.tipos.editar', $this->egresado));
        $this->conSesion($this->administrador())->get(route('tramite.personal.tipos.nuevo'))->assertOk()->assertSee('Nueva constancia');
        $this->conSesion($this->administrador())->get(route('tramite.personal.tipos.editar', $this->egresado))
            ->assertOk()->assertSeeInOrder(['Datos', 'Costo y requisitos', 'Texto de la constancia', 'Guardar cambios', 'Vista previa', 'Así la ve el estudiante', 'Así sale la constancia']);

        foreach ([$this->secretaria, $this->contable, $this->coordinador] as $usuario) {
            $this->conSesion($usuario)->get(route('tramite.personal.tipos'))->assertForbidden();
            $this->conSesion($usuario)->get(route('tramite.personal.tipos.nuevo'))->assertForbidden();
            $this->conSesion($usuario)->get(route('tramite.personal.tipos.editar', $this->egresado))->assertForbidden();
        }

        $this->conSesion($this->secretaria)->get(route('tramite.personal.recepcion'))
            ->assertOk()->assertDontSee(route('tramite.personal.tipos'));

        $this->en($this->secretaria);
        Livewire::test(Tipos::class)->assertForbidden();
        Livewire::test(EditarTipo::class)->assertForbidden();
        Livewire::test(EditarTipo::class, ['tipo' => $this->egresado])->assertForbidden();
    }

    public function test_crea_un_tipo_sin_publicar(): void
    {
        $ultimo = (int) Tipo::query()->max('orden');
        [$solicitud, $record] = $this->ids('solicitud', 'record');

        $this->editor()
            ->assertSet('idTipo', null)
            ->assertSet('icono', 'certificate')
            ->assertSet('requisitos', [$solicitud, $record])
            ->set('nombre', '  Constancia de Orden de Mérito ')
            ->call('moverRequisito', $record, -1)
            ->set('icono', 'rosette-discount-check')
            // El código y la sigla salen del nombre, y se ven antes de guardar
            ->assertSee('«ordendemerito»')->assertSee('N° COM')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame('Se guardó la constancia de Orden de Mérito. Queda sin publicar: los estudiantes aún no pueden pedirla.', session('toast')['mensaje']);

        $tipo = Tipo::query()->where('nombre', 'Constancia de Orden de Mérito')->firstOrFail();
        $this->assertSame('ordendemerito', $tipo->codigo, 'El código sale del nombre');
        $this->assertSame('COM', $tipo->sigla, 'La sigla sale del nombre, como las de la Oficina');
        $this->assertSame($ultimo + 1, $tipo->orden, 'Va al final de la lista');
        $this->assertFalse($tipo->activo);
        $this->assertNull($tipo->id_concepto_pago);
        $this->assertSame('rosette-discount-check', $tipo->icono);
        $this->assertSame(Tipo::colorLibre($tipo->id_tramite_tipo), $tipo->color, 'Le toca el primer color libre');
        $this->assertSame(['record', 'solicitud'], $tipo->requisitos->pluck('codigo')->all(), 'En el orden que se eligió');
        $this->assertSame([1, 2], $tipo->requisitos->pluck('pivot.orden')->all());
        $this->assertSame([], $tipo->areas->pluck('codigo')->all(), 'La ruta ya no depende del tipo');

        // Si el código ya existe ("noadeudo"), le agrega un número
        $this->editor()
            ->set('nombre', 'Constancia de no-adeudo')
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame('noadeudo2', Tipo::query()->where('nombre', 'Constancia de no-adeudo')->value('codigo'));
        // y si la sigla ya existe ("CNA"), sigue con las letras de la última palabra
        $this->assertSame('CNAD', Tipo::query()->where('nombre', 'Constancia de no-adeudo')->value('sigla'));
        $this->assertSame('CES', EditarTipo::siglaDesde('Constancia de estudios', Tipo::query()->where('codigo', 'estudios')->value('id_tramite_tipo')));
        $this->assertSame('CE', EditarTipo::siglaDesde('Constancia de egresado', $this->egresado->id_tramite_tipo));
    }

    public function test_valida_el_formulario(): void
    {
        $inactivo = ConceptoPago::create(['concepto_pago' => 'Concepto dado de baja (prueba)', 'concepto_pago_monto' => 10, 'concepto_pago_estado' => 0]);

        $this->editor()
            ->set('nombre', 'constancia de EGRESADO')
            ->set('sigla', 'C-1')
            ->set('icono', 'no-existe')
            ->set('activo', true)
            ->call('guardar')
            ->assertHasErrors(['nombre' => 'unique', 'sigla' => 'regex', 'icono' => 'in', 'idConceptoPago' => 'required'])
            ->assertSee('Ya hay una constancia con ese nombre.')->assertSee('Para publicarla, elige su concepto de pago.')
            ->assertNoRedirect()
            // Al corregir un campo se quita su error
            ->set('nombre', 'Constancia de prueba')->assertHasNoErrors('nombre')->assertHasErrors('sigla')
            ->set('idConceptoPago', (string) $inactivo->id_concepto_pago)->assertHasNoErrors('idConceptoPago')
            ->call('guardar')
            ->assertHasErrors(['idConceptoPago' => 'exists'])
            // Sin publicarla, ya no hace falta
            ->set('idConceptoPago', '')->call('guardar')->assertHasErrors(['idConceptoPago' => 'required'])
            ->set('activo', false)->assertHasNoErrors('idConceptoPago');

        // Sin nombre se pide solo el nombre, y la sigla que se toma de él no se queda escrita si algo falta
        $this->editor()->call('guardar')->assertHasErrors(['nombre' => 'required'])->assertHasNoErrors('sigla')->assertSet('sigla', '')
            ->set('nombre', 'Constancia de no adeudo')->call('guardar')->assertHasErrors(['nombre' => 'unique'])->assertSet('sigla', '')
            ->set('nombre', 'Constancia de orden de mérito')->assertSee('N° COM');

        $this->assertFalse(Tipo::query()->where('nombre', 'Constancia de prueba')->exists());
    }

    public function test_edita_sin_cambiar_el_codigo_ni_el_color(): void
    {
        [$solicitud, $record, $dni] = $this->ids('solicitud', 'record', 'dni');
        $color = $this->egresado->color;

        $this->editor($this->egresado)
            ->assertSet('idTipo', $this->egresado->id_tramite_tipo)
            ->assertSee('«egresado»')
            ->assertSet('sigla', 'CE')
            ->assertSet('idConceptoPago', (string) $this->egresado->id_concepto_pago)
            ->assertSet('requisitos', [$solicitud, $record])
            ->assertSet('activo', true)
            ->set('nombre', 'Constancia de egreso')
            ->set('descripcion', '  Acredita que culminaste tu programa.  ')
            ->call('agregarRequisito', $dni)
            ->set('icono', 'certificate')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('tramite.personal.tipos'));
        $this->assertSame('Se guardó la constancia de egreso.', session('toast')['mensaje']);

        $tipo = $this->egresado->fresh(['requisitos']);
        $this->assertSame('egresado', $tipo->codigo, 'El código identifica la plantilla: no se cambia');
        $this->assertSame($color, $tipo->color, 'El color es propio de la constancia: no se cambia');
        $this->assertSame('certificate', $tipo->icono);
        $this->assertSame('Acredita que culminaste tu programa.', $tipo->descripcion);
        $this->assertSame(['solicitud', 'record', 'dni'], $tipo->requisitos->pluck('codigo')->all());

        // La sigla es de cada constancia
        $this->editor($this->egresado->fresh())->set('sigla', ' cna ')->call('guardar')->assertHasErrors(['sigla' => 'unique']);

        // Un concepto que SIEPG dio de baja se puede conservar, pero no elegir de nuevo
        $this->egresado->conceptoPago->update(['concepto_pago_estado' => 0]);
        $this->editor($this->egresado->fresh())->call('guardar')->assertHasNoErrors();
    }

    public function test_arma_la_lista_de_requisitos(): void
    {
        [$solicitud, $record, $dni] = $this->ids('solicitud', 'record', 'dni');
        $inactivo = Requisito::create(['codigo' => 'pruebainactivo', 'nombre' => 'Requisito dado de baja', 'activo' => false]);

        $this->editor($this->egresado)
            ->assertSet('requisitos', [$solicitud, $record])
            ->call('agregarRequisito', $dni)
            ->call('agregarRequisito', $dni)
            ->call('agregarRequisito', $inactivo->id_tramite_requisito)
            ->assertSet('requisitos', [$solicitud, $record, $dni], 'Sin repetidos ni inactivos')
            ->call('moverRequisito', $dni, -1)
            ->assertSet('requisitos', [$solicitud, $dni, $record])
            ->call('moverRequisito', $solicitud, -1)
            ->call('moverRequisito', $record, 1)
            ->assertSet('requisitos', [$solicitud, $dni, $record], 'En los extremos no se mueve')
            ->call('quitarRequisito', $solicitud)
            ->assertDispatchedBrowserEvent('tramite-enfocar', ['id' => "quitar-requisito-{$dni}"])
            ->assertSet('requisitos', [$dni, $record])
            ->assertViewHas('elegidos', fn (Collection $elegidos) => $elegidos->pluck('codigo')->all() === ['dni', 'record'])
            ->assertViewHas('disponibles', fn (Collection $disponibles) => $disponibles->pluck('codigo')->all() === ['solicitud'])
            // Siempre queda al menos uno
            ->call('quitarRequisito', $dni)
            ->call('quitarRequisito', $record)
            ->assertDispatchedBrowserEvent('toast', ['tipo' => 'warning', 'mensaje' => 'Tiene que pedir al menos un documento.'])
            ->assertSet('requisitos', [$record]);

        // Uno que no tenía ninguno tampoco se guarda así
        $vacio = Tipo::create(['codigo' => 'pruebavacia', 'nombre' => 'Constancia vacía', 'activo' => false, 'orden' => 99]);
        $this->editor($vacio)->assertSee('Todavía no pide ningún documento')->call('guardar')->assertHasErrors(['requisitos' => 'required']);
    }

    public function test_vista_previa_con_datos_de_ejemplo(): void
    {
        $sigue = Constancia::siguienteCorrelativo();
        $titulo = fn (array $hoja) => array_column($hoja['titulo'], 'texto');

        $this->editor($this->egresado)
            ->assertViewHas('hoja', fn (array $hoja) => $titulo($hoja) === ['CONSTANCIA DE EGRESADO', sprintf('N°CE%03d', $sigue)]
                && $hoja['titulo'][0]['ancho'] === 120.0 && $hoja['titulo'][1]['ancho'] < 120
                && str_contains($hoja['parrafo'], 'PRUEBA EJEMPLO, ANA LUCÍA'))
            ->assertSee('Así sale la constancia')->assertSee('fondo-vista.jpg')
            ->set('nombre', 'Constancia de egresado de prueba')
            ->set('sigla', 'cep')
            ->assertViewHas('hoja', fn (array $hoja) => $titulo($hoja) === ['CONSTANCIA DE EGRESADO DE PRUEBA', sprintf('N°CEP%03d', $sigue)]);

        // Un tipo nuevo, sin texto propio, usa el general
        $this->editor()->set('nombre', 'Constancia de orden de mérito')
            ->assertViewHas('hoja', fn (array $hoja) => str_contains($hoja['parrafo'], 'es estudiante de la'));
    }

    public function test_avisa_si_otra_usa_el_mismo_concepto(): void
    {
        $otra = Tipo::create(['codigo' => 'pruebacomparte', 'nombre' => 'Constancia de prueba', 'activo' => false, 'orden' => 99, 'id_concepto_pago' => $this->egresado->id_concepto_pago]);

        $this->editor($otra)->assertSee('También lo usa la constancia de egresado: un mismo pago serviría para cualquiera de las dos.');
    }

    public function test_edita_el_texto_de_la_constancia(): void
    {
        $predeterminado = PlantillaConstancia::predeterminada('egresado');

        $this->editor($this->egresado)
            ->assertSet('plantilla', $predeterminado)
            ->assertDontSee('Volver al texto predeterminado')
            ->set('plantilla', '[ESTUDIANTE] con [DNI] de [PROGRAMA].')
            ->assertHasErrors('plantilla')
            ->assertSee('Este dato no existe: [DNI]')
            ->set('plantilla', "[ESTUDIANTE], [EX ALUMNO/A] de [PROGRAMA],\n  tiene el _primer puesto_.")
            ->assertHasNoErrors()
            ->assertSee('Volver al texto predeterminado')
            ->assertViewHas('hoja', fn (array $hoja) => str_contains($hoja['parrafo'], 'ex alumna de la <strong>MAESTRÍA EN GESTIÓN PÚBLICA</strong>')
                && str_contains($hoja['parrafo'], '<strong>primer puesto</strong>'))
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame('[ESTUDIANTE], [EX ALUMNO/A] de [PROGRAMA], tiene el _primer puesto_.', $this->egresado->fresh()->plantilla);

        // Sin [ESTUDIANTE] no se guarda
        $this->editor($this->egresado->fresh())->set('plantilla', 'Un texto sin nombre.')->call('guardar')
            ->assertHasErrors(['plantilla' => 'regex']);

        // Vuelve al predeterminado, que no se guarda: así lo sigue
        $this->editor($this->egresado->fresh())->call('textoPredeterminado')->assertSet('plantilla', $predeterminado)
            ->call('guardar')->assertHasNoErrors();
        $this->assertNull($this->egresado->fresh()->plantilla);
    }

    public function test_publica_solo_lo_que_esta_completo(): void
    {
        $tipo = Tipo::create(['codigo' => 'pruebapublicar', 'nombre' => 'Constancia de prueba', 'activo' => false, 'orden' => 99]);

        $this->mantenedor()
            ->assertSee('Para publicarla falta el concepto de pago, de donde sale su costo, y al menos un requisito. Tampoco tiene descripción.')
            ->call('publicar', $tipo->id_tramite_tipo, true)
            ->assertDispatchedBrowserEvent('toast', ['tipo' => 'warning',
                'mensaje' => 'Para que los estudiantes puedan pedir la constancia de prueba falta el concepto de pago y al menos un requisito.']);
        $this->assertFalse($tipo->fresh()->activo);

        $tipo->update(['id_concepto_pago' => $this->egresado->id_concepto_pago, 'descripcion' => 'Acredita una prueba.']);
        $tipo->requisitos()->attach($this->ids('solicitud')[0], ['orden' => 1]);

        $this->mantenedor()
            ->assertSee('Lista para publicar')
            ->call('publicar', $tipo->id_tramite_tipo, true)
            // Dos clics seguidos no la publican y la quitan
            ->call('publicar', $tipo->id_tramite_tipo, true)
            ->assertDispatchedBrowserEvent('toast', ['tipo' => 'success', 'mensaje' => 'Los estudiantes ya pueden pedir la constancia de prueba.']);
        $this->assertTrue($tipo->fresh()->activo);
        $this->assertTrue(Tipo::query()->disponibles()->whereKey($tipo->getKey())->exists());

        // Al dejar de publicarla se pregunta, y se avisa que las solicitudes en curso siguen solo si las hay
        $this->registrar();
        $this->mantenedor()
            ->assertSee('Los estudiantes ya no podrán pedir la constancia de egresado. La')
            ->assertSee('Los estudiantes ya no podrán pedir la constancia de prueba.&quot;', false)
            ->call('publicar', $this->egresado->id_tramite_tipo, false)
            ->assertDispatchedBrowserEvent('toast', ['tipo' => 'success', 'mensaje' => 'Los estudiantes ya no pueden pedir la constancia de egresado.'])
            ->call('publicar', $tipo->id_tramite_tipo, false);
        $this->assertFalse($this->egresado->fresh()->activo);
        $this->assertFalse($tipo->fresh()->activo);
    }

    public function test_dice_lo_que_le_falta_a_cada_una(): void
    {
        $inactivo = ConceptoPago::create(['concepto_pago' => 'Concepto dado de baja (prueba)', 'concepto_pago_monto' => 10, 'concepto_pago_estado' => 0]);
        $falta = function (?int $concepto, bool $pide, ?string $descripcion = 'Algo') {
            $tipo = (new Tipo())->forceFill(['nombre' => 'Constancia', 'descripcion' => $descripcion]);
            $tipo->setRelation('conceptoPago', $concepto ? ConceptoPago::find($concepto) : null);

            return Tipos::loQueFalta($tipo->setRelation('requisitos', $pide ? Requisito::query()->limit(1)->get() : new Collection()));
        };
        $activo = $this->egresado->id_concepto_pago;

        $this->assertNull($falta($activo, true));
        $this->assertSame('Para publicarla falta al menos un requisito.', $falta($activo, false));
        $this->assertSame('Para publicarla falta el concepto de pago: de ahí sale su costo.', $falta(null, true));
        $this->assertSame('Para publicarla falta activar en SIEPG su concepto de pago: hoy nadie podría pagarla.', $falta($inactivo->id_concepto_pago, true));
        $this->assertSame('Para publicarla falta activar en SIEPG su concepto de pago y agregarle al menos un requisito. Tampoco tiene descripción.', $falta($inactivo->id_concepto_pago, false, null));

        // Una publicada cuyo concepto dan de baja en SIEPG también lo dice
        $this->egresado->conceptoPago->update(['concepto_pago_estado' => 0]);
        $this->mantenedor()->assertSee('Su concepto de pago está inactivo en SIEPG: hoy nadie podría pagarla.');
    }

    public function test_cambia_el_orden_que_ven_los_estudiantes(): void
    {
        $antes = $this->orden();
        $ultimo = $antes->last();
        $penultimo = $antes[$antes->count() - 2];

        $this->mantenedor()->call('mover', $ultimo, -1)
            ->assertDispatchedBrowserEvent('tramite-enfocar', ['id' => "subir-{$ultimo}"])
            ->assertSee('ahora en el lugar '.($antes->count() - 1).' de '.$antes->count());
        $despues = $this->orden();
        $this->assertSame([$ultimo, $penultimo], $despues->slice(-2)->values()->all());
        $this->assertSame(range(1, $antes->count()), Tipo::query()->orderBy('orden')->pluck('orden')->all(), 'Renumera 1..n');

        // En los extremos no hace nada
        $this->mantenedor()->call('mover', $despues->first(), -1)->call('mover', $penultimo, 1);
        $this->assertSame($despues->all(), $this->orden()->all());
    }

    public function test_la_solicitud_en_curso_conserva_sus_requisitos(): void
    {
        $expediente = $this->flujo->observarRecepcion($this->registrar(), $this->secretaria, 'El récord no tiene sello.');

        // Administración cambia los requisitos: ya no pide el récord y ahora pide el DNI
        [$record, $dni] = $this->ids('record', 'dni');
        $this->editor($this->egresado)
            ->call('quitarRequisito', $record)
            ->call('agregarRequisito', $dni)
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame(['solicitud', 'record'], $expediente->fresh()->requisitosPedidos()->pluck('codigo')->all());

        $this->en($this->estudiante);
        Livewire::test(DetalleDelEstudiante::class, ['expediente' => $expediente->fresh()])
            ->call('abrir', 'corregir')
            ->assertSee($expediente->fresh()->requisitosPedidos()->firstWhere('codigo', 'record')->nombre.' corregido')
            // Un requisito que no se le pidió no se acepta
            ->set('archivos.dni', $this->pdf('dni.pdf'))
            ->assertSet('archivos', []);

        try {
            $this->flujo->subsanar($expediente->fresh(), $this->estudiante, ['dni' => $this->pdf('dni.pdf')]);
            $this->fail('No debió aceptar el DNI');
        } catch (TramiteException $e) {
            $this->assertStringContainsString('no corresponden', $e->getMessage());
        }

        $expediente = $this->flujo->subsanar($expediente->fresh(), $this->estudiante, ['record' => $this->pdf('record-sellado.pdf')]);
        $this->assertSame(EstadoExpediente::Registrado, $expediente->estado);
        $this->assertSame(['solicitud', 'record'], $expediente->fresh()->requisitosPedidos()->pluck('codigo')->all());
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function mantenedor(): TestableLivewire
    {
        $this->en($this->administrador());

        return Livewire::test(Tipos::class);
    }

    /** El editor de un tipo, o el de uno nuevo. */
    private function editor(?Tipo $tipo = null): TestableLivewire
    {
        $this->en($this->administrador());

        return $tipo ? Livewire::test(EditarTipo::class, ['tipo' => $tipo]) : Livewire::test(EditarTipo::class);
    }

    /** @return list<int> ids de los requisitos, en el orden pedido */
    private function ids(string ...$codigos): array
    {
        $ids = Requisito::query()->whereIn('codigo', $codigos)->pluck('id_tramite_requisito', 'codigo');

        return array_map(fn (string $codigo) => (int) $ids[$codigo], $codigos);
    }

    /** @return Collection<int, int> ids de los tipos en el orden de la lista */
    private function orden(): Collection
    {
        return Tipo::query()->orderBy('orden')->orderBy('id_tramite_tipo')->pluck('id_tramite_tipo')->values();
    }

    private function conSesion(Usuario $usuario): static
    {
        Auth::guard(AccesoPersonal::GUARD)->setUser($usuario);

        return $this;
    }

    /** Sesión abierta y guard elegido, como los deja el middleware del módulo antes de Livewire. */
    private function en(Usuario|UsuarioEstudiante $usuario): void
    {
        $guard = $usuario instanceof UsuarioEstudiante ? AccesoEstudiante::GUARD : AccesoPersonal::GUARD;

        Auth::guard($guard)->setUser($usuario);
        Auth::shouldUse($guard);
    }
}
