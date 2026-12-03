<?php

namespace Tests\Feature\Inscripcion;

use App\Http\Livewire\ModuloInscripcion\RegistroDocente\Gracias;
use App\Jobs\ProcessEnvioCredencialesDocentes;
use App\Models\Docente;
use App\Models\Usuario;
use App\Services\Inscripcion\RegistroReciente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Página final del registro de docentes (/posgrado/registro-docente): muestra el usuario y la contraseña
 * inicial, así que solo la ve el navegador que acaba de hacer el registro, y por un rato.
 */
class RegistroDocentesTest extends TestCase
{
    use DatabaseTransactions;

    private Docente $docente;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->docente, $this->usuario] = $this->docenteConUsuario();
    }

    public function test_sin_haberse_registrado_no_ve_credenciales_ni_las_envia(): void
    {
        Bus::fake();

        $this->get(route('posgrado.gracias.docente', ['id' => $this->docente->id_trabajador]))
            ->assertRedirect(route('login'));
        $this->get(route('posgrado.credenciales-email.docente', ['id' => $this->docente->id_docente]))
            ->assertRedirect(route('login'));

        Bus::assertNotDispatched(ProcessEnvioCredencialesDocentes::class);

        // Con la sesión del personal abierta también va al login, que lo lleva a su inicio
        $this->actingAs($this->usuario, 'usuario')
            ->get(route('posgrado.gracias.docente', ['id' => $this->docente->id_trabajador]))
            ->assertRedirect(route('login'));
        $this->get(route('login'))
            ->assertRedirect(route('docente.inicio'));
    }

    public function test_quien_se_acaba_de_registrar_ve_sus_credenciales_y_recibe_un_solo_correo(): void
    {
        Bus::fake();
        $this->recordar($this->docente);
        $gracias = route('posgrado.gracias.docente', ['id' => $this->docente->id_trabajador]);

        $this->get(route('posgrado.credenciales-email.docente', ['id' => $this->docente->id_docente]))
            ->assertRedirect($gracias);
        $this->get(route('posgrado.credenciales-email.docente', ['id' => $this->docente->id_docente]))
            ->assertRedirect($gracias);
        Bus::assertDispatchedTimes(ProcessEnvioCredencialesDocentes::class, 1);

        $this->get($gracias)
            ->assertOk()
            ->assertSee($this->usuario->usuario_correo);
    }

    public function test_no_ve_las_credenciales_de_otro_docente_ni_pasado_el_tiempo(): void
    {
        Bus::fake();
        [$otro] = $this->docenteConUsuario($this->docente->id_docente);
        $this->recordar($this->docente);

        $this->get(route('posgrado.gracias.docente', ['id' => $otro->id_trabajador]))
            ->assertRedirect(route('login'));
        $this->get(route('posgrado.credenciales-email.docente', ['id' => $otro->id_docente]))
            ->assertRedirect(route('login'));
        Bus::assertNotDispatched(ProcessEnvioCredencialesDocentes::class);

        $this->travel(RegistroReciente::MINUTOS + 1)->minutes();
        $this->get(route('posgrado.gracias.docente', ['id' => $this->docente->id_trabajador]))
            ->assertRedirect(route('login'));
    }

    public function test_desde_el_navegador_no_se_cambia_de_quien_es_la_pagina_final(): void
    {
        [$otro] = $this->docenteConUsuario($this->docente->id_docente);

        Livewire::test(Gracias::class, ['id_trabajador' => $this->docente->id_trabajador])
            ->assertSee($this->usuario->usuario_correo)
            ->set('id_trabajador', $otro->id_trabajador)
            ->assertForbidden();
    }

    /** Lo que guarda RegistroDocente\Index::guardarRegistro al terminar */
    private function recordar(Docente $docente): void
    {
        RegistroReciente::recordar(RegistroReciente::DOCENTE, [
            'id_trabajador' => $docente->id_trabajador,
            'id_docente' => $docente->id_docente,
        ]);
    }

    /** @return array{0: Docente, 1: Usuario} un docente con usuario, distinto de $salvo */
    private function docenteConUsuario(?int $salvo = null): array
    {
        $docente = Docente::query()
            ->when($salvo, fn ($q) => $q->where('id_docente', '!=', $salvo))
            ->whereHas('trabajador.trabajador_tipo_trabajador', fn ($q) => $q->where('id_tipo_trabajador', 1)->has('usuario'))
            ->orderBy('id_docente')
            ->firstOrFail();

        return [$docente, $docente->trabajador->trabajador_tipo_trabajador->usuario];
    }
}
