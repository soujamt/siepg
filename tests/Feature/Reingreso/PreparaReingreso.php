<?php

namespace Tests\Feature\Reingreso;

use App\Models\Admision;
use App\Models\Admitido;
use App\Models\Curso;
use App\Models\CursoProgramaPlan;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\MatriculaGestion;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Plan;
use App\Models\Programa;
use App\Models\ProgramaPlan;
use App\Models\ProgramaProceso;
use App\Models\ProgramaProcesoGrupo;
use App\Models\Reingreso;
use App\Models\Retiro;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Matricula\CodigoMatricula;
use App\Services\Reingreso\MatriculaReingreso;
use App\Services\Reingreso\RegistroReingreso;
use Illuminate\Database\Eloquent\Model;

/**
 * Un programa inventado con sus dos modalidades y tres procesos: el anterior, el actual (presencial) y el siguiente (a
 * distancia). Solo usa de la base los catálogos (plan, conceptos de pago y costo por crédito). Usar con DatabaseTransactions.
 */
trait PreparaReingreso
{
    protected Usuario $posgrado;

    protected ProgramaProceso $anterior;

    /** Su matrícula normal terminó ayer: hoy se paga extemporánea. */
    protected ProgramaProceso $actual;

    /** Su matrícula normal sigue abierta. */
    protected ProgramaProceso $aDistancia;

    protected ProgramaProcesoGrupo $grupoAnterior;

    protected ProgramaProcesoGrupo $grupoA;

    protected ProgramaProcesoGrupo $grupoB;

    protected ProgramaProcesoGrupo $grupoDistancia;

    private int $correlativo = 0;

    protected function prepararReingreso(): void
    {
        $this->posgrado = Usuario::where('usuario_estado', 1)->firstOrFail();

        $cursos = collect([['XX101', 'Curso uno', 1], ['XX102', 'Curso dos', 1], ['XX103', 'Curso tres', 1], ['XX104', 'Seminario de tesis I', 1], ['XX201', 'Curso del ciclo dos', 2], ['XX204', 'Seminario de tesis II', 2]])
            ->map(fn ($curso) => $this->crear(Curso::class, ['curso_codigo' => $curso[0], 'curso_nombre' => $curso[1], 'id_ciclo' => $curso[2], 'curso_credito' => 4, 'curso_horas' => 64, 'curso_fecha_creacion' => now(), 'curso_estado' => 1]));
        $cursos[5]->forceFill(['curso_prerequisito' => $cursos[3]->id_curso])->save(); // como en los planes reales, pide el seminario anterior
        $presencial = $this->crearPrograma(1, $cursos);
        $distancia = $this->crearPrograma(2, $cursos);

        $this->anterior = $this->crearProceso($presencial, 'ADMISION 2097 - 1', now()->subYear());
        $this->actual = $this->crearProceso($presencial, 'ADMISION 2098 - 1', now()->subDay());
        $this->aDistancia = $this->crearProceso($distancia, 'ADMISION 2098 - 2', now()->addDays(3));

        $this->grupoAnterior = $this->crearGrupo($this->anterior, 'A', 30);
        $this->grupoA = $this->crearGrupo($this->actual, 'A', 30);
        $this->grupoB = $this->crearGrupo($this->actual, 'B', 30);
        $this->grupoDistancia = $this->crearGrupo($this->aDistancia, 'A', 30);
    }

    /** Alumno matriculado en los cuatro cursos del ciclo I de ese grupo, o solo admitido si no se le da grupo. */
    protected function alumno(ProgramaProceso $proceso, ?ProgramaProcesoGrupo $grupo = null): Admitido
    {
        $n = ++$this->correlativo;
        $documento = (string) (99000000 + $n);
        $persona = $this->crear(Persona::class, [
            'numero_documento' => $documento, 'apellido_paterno' => 'PRUEBA', 'apellido_materno' => 'EJEMPLO', 'nombre' => "ALUMNO $n",
            'nombre_completo' => "PRUEBA EJEMPLO, ALUMNO $n", 'correo' => "alumno$n@ejemplo.test",
        ] + Persona::query()->whereNotNull('id_universidad')->firstOrFail()->only([
            'id_genero', 'fecha_nacimiento', 'direccion', 'celular', 'año_egreso', 'centro_trabajo', 'id_tipo_documento', 'id_discapacidad', 'id_estado_civil',
            'id_grado_academico', 'id_universidad', 'ubigeo_direccion', 'pais_direccion', 'ubigeo_nacimiento', 'pais_nacimiento',
        ]));
        $this->crear(UsuarioEstudiante::class, ['usuario_estudiante' => $documento, 'usuario_estudiante_password' => '-', 'usuario_estudiante_creacion' => now(), 'usuario_estudiante_estado' => 1, 'id_persona' => $persona->id_persona]);

        $admitido = $this->crear(Admitido::class, [
            'admitido_codigo' => '0M0P97' . str_pad($n, 4, '0', STR_PAD_LEFT), 'id_persona' => $persona->id_persona, 'id_programa_proceso' => $proceso->id_programa_proceso,
            'id_tipo_estudiante' => 1, 'admitido_estado' => 1, 'ingresante' => $grupo ? 0 : 1,
        ])->fresh();

        if ($grupo) {
            $this->matricular($admitido, $grupo);
        }

        return $admitido;
    }

    /** Matrícula pagada en los cursos de un ciclo, como la que genera el alumno. */
    protected function matricular(Admitido $admitido, ProgramaProcesoGrupo $grupo, int $ciclo = 1, ?int $idGestion = null): Matricula
    {
        $matricula = $this->crear(Matricula::class, [
            'id_admitido' => $admitido->id_admitido, 'id_matricula_gestion' => $idGestion, 'ciclo' => $ciclo, 'codigo' => CodigoMatricula::siguiente(),
            'fecha_matricula' => now()->subYear()->toDateString(), 'id_pago' => $this->pago($admitido, 3, 150, 2, 2)->id_pago, 'estado' => 1,
        ]);
        foreach ($this->cursos($admitido->programa_proceso, $ciclo) as $curso) {
            $this->crear(MatriculaCurso::class, [
                'id_matricula' => $matricula->id_matricula, 'id_curso_programa_plan' => $curso, 'id_programa_proceso_grupo' => $grupo->id_programa_proceso_grupo,
                'periodo' => $admitido->programa_proceso->admision->admision_año . ' - ' . $ciclo, 'estado' => 1, 'activo' => 1,
            ]);
        }

        return $matricula->fresh();
    }

    protected function pago(Admitido $admitido, int $concepto, float $monto, int $verificacion = 1, int $estado = 1): Pago
    {
        return $this->crear(Pago::class, [
            'pago_documento' => $admitido->persona->numero_documento, 'pago_operacion' => (string) (9900000 + ++$this->correlativo), 'pago_monto' => $monto, 'pago_fecha' => now()->toDateString(),
            'pago_estado' => $estado, 'pago_verificacion' => $verificacion, 'id_canal_pago' => 1, 'id_concepto_pago' => $concepto, 'id_persona' => $admitido->id_persona,
        ])->fresh();
    }

    protected function retirar(Admitido $admitido): Admitido
    {
        $this->crear(Retiro::class, ['id_admitido' => $admitido->id_admitido, 'retiro_fecha_creacion' => now(), 'retiro_estado' => 1]);
        $admitido->update(['admitido_estado' => 2]);

        return $admitido->fresh();
    }

    /**
     * Retira y reingresa a un alumno.
     *
     * @param array<int, float|null> $notas de los cursos de los ciclos I y II del proceso nuevo, en orden; null = sin nota
     */
    protected function reingresar(Admitido $admitido, ProgramaProceso $proceso, ProgramaProcesoGrupo $grupo, array $notas = [], ?string $fecha = null): Reingreso
    {
        $cursos = [...$this->cursos($proceso), ...$this->cursos($proceso, 2)];
        $convalidadas = collect($cursos)->combine(array_pad($notas, count($cursos), null))
            ->filter(fn ($nota) => $nota !== null)
            ->map(fn ($nota) => ['nota' => $nota, 'nsp' => false, 'periodo' => null, 'fecha' => null])
            ->all();

        return RegistroReingreso::guardar($this->retirar($admitido), $proceso, $grupo->id_programa_proceso_grupo, $convalidadas, 'RESOLUCION DE PRUEBA', null, $fecha ?? now()->addDays(10)->toDateString());
    }

    /** El reingresante paga (con el pago ya validado) y se matricula en todo lo que le falta del ciclo I. */
    protected function matricularReingresante(Admitido $admitido): Matricula
    {
        $pago = $this->pago($admitido, MatriculaReingreso::CONCEPTO_EXTEMPORANEA, 200, 2);
        $reingreso = MatriculaReingreso::de($admitido->fresh());

        return $reingreso->matricular($reingreso->faltantes()->pluck('id_curso_programa_plan')->all(), $pago->id_pago);
    }

    /** Matrícula de un ciclo del proceso actual abierta para todos. */
    protected function abrirCiclo(int $ciclo, ?ProgramaProceso $proceso = null): MatriculaGestion
    {
        $proceso ??= $this->actual;

        return $this->crear(MatriculaGestion::class, [
            'id_programa_proceso' => $proceso->id_programa_proceso, 'id_admision' => $proceso->id_admision, 'id_ciclo' => $ciclo,
            'matricula_gestion_fecha_inicio' => now()->subDay()->toDateString(), 'matricula_gestion_fecha_fin' => now()->addDays(2)->toDateString(),
            'matricula_gestion_fecha_extemporanea_inicio' => now()->addDays(3)->toDateString(), 'matricula_gestion_fecha_extemporanea_fin' => now()->addDays(5)->toDateString(),
            'matricula_gestion_fecha_creacion' => now(), 'matricula_gestion_estado' => 1, 'matricula_gestion_minimo_alumnos' => 1,
        ]);
    }

    /** id_curso_programa_plan de los cursos de un ciclo, por código. */
    protected function cursos(ProgramaProceso $proceso, int $ciclo = 1): array
    {
        return CursoProgramaPlan::query()
            ->join('curso', 'curso.id_curso', 'curso_programa_plan.id_curso')
            ->where('id_programa_plan', $proceso->id_programa_plan)
            ->where('curso.id_ciclo', $ciclo)
            ->orderBy('curso_codigo')
            ->pluck('id_curso_programa_plan')
            ->all();
    }

    protected function usuario(Admitido $admitido): UsuarioEstudiante
    {
        return UsuarioEstudiante::where('id_persona', $admitido->id_persona)->firstOrFail();
    }

    /** Última alerta que mostró un componente. */
    protected function assertAlerta($componente, string $evento, string $texto): void
    {
        $alerta = collect($componente->payload['effects']['dispatches'] ?? [])->where('event', $evento)->last();

        $this->assertNotNull($alerta, "No se mostró ninguna alerta ($evento).");
        $this->assertSame($texto, $alerta['data']['text']);
    }

    private function crearPrograma(int $modalidad, $cursos): ProgramaPlan
    {
        $programa = $this->crear(Programa::class, [
            'programa_iniciales' => 'XXP', 'programa' => 'MAESTRIA', 'subprograma' => 'PROGRAMA DE PRUEBA', 'mencion' => null, 'id_sunedu' => 0, 'id_modalidad' => $modalidad,
            'id_facultad' => Programa::firstOrFail()->id_facultad, 'id_sede' => Programa::firstOrFail()->id_sede, 'programa_tipo' => 1, 'programa_estado' => 1, 'duracion_ciclos' => 4,
        ]);
        $programaPlan = $this->crear(ProgramaPlan::class, [
            'programa_codigo' => "XX0$modalidad", 'id_programa' => $programa->id_programa, 'id_plan' => Plan::where('plan', 2025)->firstOrFail()->id_plan, 'programa_plan_creacion' => now(), 'programa_plan_estado' => 1,
        ]);
        foreach ($cursos as $curso) {
            $this->crear(CursoProgramaPlan::class, ['id_curso' => $curso->id_curso, 'id_programa_plan' => $programaPlan->id_programa_plan, 'curso_programa_plan_fecha_creacion' => now(), 'curso_programa_plan_estado' => 1]);
        }

        return $programaPlan;
    }

    private function crearProceso(ProgramaPlan $programaPlan, string $nombre, $finMatricula): ProgramaProceso
    {
        [$año, $convocatoria] = sscanf($nombre, 'ADMISION %d - %d');
        $fin = $finMatricula->toDateString();
        $admision = $this->crear(Admision::class, [
            'admision' => $nombre, 'admision_año' => $año, 'admision_convocatoria' => $convocatoria, 'admision_estado' => 0,
            'admision_fecha_inicio_matricula' => $fin, 'admision_fecha_fin_matricula' => $fin, 'admision_fecha_inicio_matricula_extemporanea' => $fin, 'admision_fecha_fin_matricula_extemporanea' => $fin,
        ] + array_fill_keys(['admision_fecha_inicio_inscripcion', 'admision_fecha_fin_inscripcion', 'admision_fecha_inicio_expediente', 'admision_fecha_fin_expediente',
            'admision_fecha_inicio_entrevista', 'admision_fecha_fin_entrevista', 'admision_fecha_resultados'], $fin));

        return $this->crear(ProgramaProceso::class, ['id_admision' => $admision->id_admision, 'id_programa_plan' => $programaPlan->id_programa_plan, 'programa_proceso_estado' => 1])->fresh();
    }

    private function crearGrupo(ProgramaProceso $proceso, string $detalle, int $cantidad): ProgramaProcesoGrupo
    {
        return $this->crear(ProgramaProcesoGrupo::class, ['id_programa_proceso' => $proceso->id_programa_proceso, 'grupo_detalle' => $detalle, 'grupo_cantidad' => $cantidad, 'programa_proceso_grupo_estado' => 1])->fresh();
    }

    private function crear(string $modelo, array $datos): Model
    {
        return $modelo::unguarded(fn () => $modelo::create($datos));
    }
}
