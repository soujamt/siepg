<?php

namespace App\Http\Livewire\ModuloAdministrador\GestionReingreso\Individual;

use App\Models\Admitido;
use App\Models\ConceptoPago;
use App\Models\CursoProgramaPlan;
use App\Models\Matricula\Matricula as ModelMatricula;
use App\Models\Matricula\MatriculaCurso as ModelMatriculaCurso;
use App\Models\ProgramaPlan;
use App\Models\ProgramaProceso;
use App\Models\ProgramaProcesoGrupo;
use App\Models\Reingreso;
use App\Services\Matricula\CuposDeGrupo;
use App\Services\Reingreso\AvanceCiclos;
use App\Services\Reingreso\AvisoReingreso;
use App\Services\Reingreso\DeudaAnterior;
use App\Services\Reingreso\MatriculaReingreso;
use App\Services\Reingreso\RegistroReingreso;
use DomainException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;
    protected $paginationTheme = 'bootstrap'; // tema de paginacion

    // al cambiar un dato se vuelve a elegir lo que depende de el: las notas son de los cursos del proceso elegido
    private const DEPENDIENTES = [
        'estudiante' => ['plan', 'proceso', 'grupo', 'selects'],
        'plan' => ['proceso', 'grupo', 'selects'],
        'proceso' => ['grupo', 'selects'],
    ];

    public $search = ''; // variable para la busqueda

    // variables del model
    public $title_modal = 'Nuevo Reingreso Individual';
    public $paso = 1;
    public $total_paso = 3;
    public $estudiante;
    public $detalle_estudiante;
    public $plan;
    public $proceso; // id_programa_proceso
    public $grupo;
    public $resolucion;
    public $resolucion_file;
    public $fecha_limite; // hasta cuando puede matricularse en lo que le falta del ciclo I

    public array $selects = [];

    //
    public string $nombreResolucion = '';
    public $matriculas = [];
    public array $cursosSeleccionados = [];
    public $id_reingreso;

    protected $queryString = [ // para que la paginacion se mantenga con el buscador
        'search' => ['except' => '', 'as' => 's'],
    ];

    public function updating($propertyName, $value)
    {
        if (isset(self::DEPENDIENTES[$propertyName]) && $value != $this->{$propertyName}) {
            $this->reset(self::DEPENDIENTES[$propertyName]);
        }
    }

    public function updated($propertyName)
    {
        if ($this->paso == 1) {
            $this->validateOnly($propertyName, [
                'estudiante' => 'required',
                'plan' => 'required',
                'proceso' => 'required',
                'grupo' => 'required',
            ]);
        }

        if ($this->paso == 2) {
            $this->validateOnly($propertyName, [
                'selects.*.nota' => 'nullable|numeric|min:0|max:20',
            ]);
        }

        if ($this->paso == 3) {
            $this->validateOnly($propertyName, $this->reglasResolucion(), $this->mensajesFechaLimite());
        }
    }

    private function reglasResolucion(): array
    {
        return [
            'resolucion' => 'required',
            'resolucion_file' => 'nullable|file|mimes:pdf|max:10240',
            'fecha_limite' => $this->avance()->completo(1) ? 'nullable' : 'required|date|after_or_equal:today',
        ];
    }

    private function mensajesFechaLimite(): array
    {
        return [
            'fecha_limite.required' => 'Elige hasta cuándo puede matricularse.',
            'fecha_limite.date' => 'Elige hasta cuándo puede matricularse.',
            'fecha_limite.after_or_equal' => 'La fecha no puede ser anterior a hoy.',
        ];
    }

    public function modo()
    {
        $this->limpiar_modal();
        $this->resetErrorBag();
        $this->resetValidation();

        $this->title_modal = 'Nuevo Reingreso Individual';
        $this->paso = 1;
    }

    public function limpiar_modal()
    {
        $this->reset([
            'title_modal',
            'paso',
            'estudiante',
            'detalle_estudiante',
            'plan',
            'proceso',
            'grupo',
            'selects',
            'resolucion',
            'resolucion_file',
            'fecha_limite',
        ]);
    }

    public function atras_paso()
    {
        if ($this->paso > 1) {
            $this->paso--;
        }

        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function siguiente_paso()
    {
        if ($this->paso == 1) {
            $this->validate([
                'estudiante' => 'required',
                'plan' => 'required',
                'proceso' => 'required',
                'grupo' => 'required',
            ]);
        }

        if ($this->paso == 2) {
            foreach ($this->cursos() as $curso) {
                $item = $this->selects[$curso->id_curso_programa_plan] ?? [];
                $error = null;

                // la fecha de la nota es obligatoria en un NSP
                if (!empty($item['nsp']) && empty($item['fecha_nota'])) {
                    $error = 'Debe ingresar la fecha de la nota de NSP, para continuar con el proceso de reingreso.';
                }
                // periodo o fecha sin nota: no se sabe si aprobo
                if (!$this->tieneNota($item) && (filled($item['periodo'] ?? null) || filled($item['fecha_nota'] ?? null))) {
                    $error = 'Escribe la nota de ' . $curso->curso->curso_nombre . ' o marca NSP.';
                }

                if ($error) {
                    $this->alerta('¡Error!', $error, 'error', 'danger');
                    return;
                }
            }

            $this->validate([
                'selects.*' => 'required|array',
                'selects.*.nota' => 'nullable|numeric|min:0|max:20',
                'selects.*.periodo' => 'nullable|string',
                'selects.*.fecha_nota' => 'nullable|date',
                'selects.*.nsp' => 'nullable',
            ]);

            $this->fecha_limite ??= MatriculaReingreso::fechaLimitePorDefecto();
        }

        if ($this->paso < $this->total_paso) {
            $this->paso++;
        }

        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function updatedEstudiante($id_estudiante)
    {
        $estudiante = Admitido::find($id_estudiante);
        $this->detalle_estudiante = $estudiante;
    }

    public function eliminar_curso($key)
    {
        unset($this->selects[$key]);
    }

    private function tieneNota(array $item): bool
    {
        return !empty($item['nsp']) || filled($item['nota'] ?? null);
    }

    // notas de los cursos del proceso elegido, como las recibe el registro del reingreso
    private function notas(): array
    {
        return collect($this->selects)
            ->only($this->cursos()->pluck('id_curso_programa_plan'))
            ->filter(fn ($item) => $this->tieneNota($item))
            ->map(fn ($item) => [
                'nota' => (int) round((float) ($item['nota'] ?? 0)), // sin decimales, como las del docente: 13.5 ya es 14
                'nsp' => !empty($item['nsp']),
                'periodo' => $item['periodo'] ?? null,
                'fecha' => $item['fecha_nota'] ?? null,
            ])
            ->all();
    }

    private function cursos(): Collection
    {
        return CursoProgramaPlan::query()
            ->with('curso')
            ->where('id_programa_plan', $this->procesoElegido()?->id_programa_plan)
            ->get()
            ->sortBy('curso.curso_codigo');
    }

    // que cursos ya tiene, contando las notas que se estan escribiendo
    private function avance(): AvanceCiclos
    {
        return new AvanceCiclos($this->estudiante, $this->procesoElegido(), $this->notas());
    }

    private function procesoElegido(): ?ProgramaProceso
    {
        if (!$this->estudiante || !$this->plan || !$this->proceso) {
            return null;
        }

        return RegistroReingreso::procesosDestino(Admitido::find($this->estudiante), $this->plan)
            ->firstWhere('id_programa_proceso', $this->proceso);
    }

    private function alerta($title, $text, $icon, $color)
    {
        $this->dispatchBrowserEvent('alerta-basica', [
            'title' => $title,
            'text' => $text,
            'icon' => $icon,
            'confirmButtonText' => 'Aceptar',
            'color' => $color
        ]);
    }

    public function guardar_reingreso()
    {
        $this->validate($this->reglasResolucion(), $this->mensajesFechaLimite());

        $url = null;
        if ($this->resolucion_file) {
            $path = 'Posgrado/Reingreso/Resolucion/';
            $filename = 'reingreso-' . Str::slug($this->resolucion) . '-' . date('YmdHis') . '.pdf';
            $this->resolucion_file->storeAs($path, $filename, 'files_publico');
            $url = $path . $filename;
        }

        try {
            $reingreso = RegistroReingreso::guardar(
                Admitido::findOrFail($this->estudiante),
                $this->procesoElegido() ?? throw new DomainException('El proceso elegido no es del programa del estudiante.'),
                (int) $this->grupo,
                $this->notas(),
                $this->resolucion,
                $url,
                $this->fecha_limite
            );
        } catch (DomainException $error) {
            if ($url) {
                Storage::disk('files_publico')->delete($url);
            }
            $this->alerta('¡Error!', $error->getMessage(), 'error', 'danger');
            return;
        }

        // cerrar modal
        $this->dispatchBrowserEvent('modal', [
            'modal' => '#modal_reingreso',
            'action' => 'hide',
        ]);

        // emitir evento para mostrar mensaje de confirmacion
        $matricula = MatriculaReingreso::de(Admitido::find($reingreso->id_admitido));
        $this->alerta('¡Éxito!', 'Reingreso registrado. ' . match ($matricula->estado()) {
            MatriculaReingreso::PENDIENTE => 'El alumno ya puede pagar y matricularse hasta el ' . $matricula->fechaLimite() . '.',
            MatriculaReingreso::SIN_CURSOS => 'El alumno podrá matricularse cuando el proceso tenga sus cursos del ciclo I.',
            default => 'No le falta nada del ciclo I.',
        }, 'success', 'success');

        // limpiar variables
        $this->limpiar_modal();
    }

    public function abrirModalFecha($idReingreso)
    {
        $reingreso = Reingreso::findOrFail($idReingreso);
        $this->id_reingreso = $reingreso->id_reingreso;
        $this->fecha_limite = $reingreso->reingreso_fecha_limite >= now()->toDateString()
            ? $reingreso->reingreso_fecha_limite
            : MatriculaReingreso::fechaLimitePorDefecto();
        $this->resetErrorBag();

        $this->dispatchBrowserEvent('modal', [
            'modal' => '#modal_fecha_matricula',
            'action' => 'show',
        ]);
    }

    public function guardarFecha()
    {
        $this->validate(['fecha_limite' => 'required|date|after_or_equal:today'], $this->mensajesFechaLimite());

        Reingreso::findOrFail($this->id_reingreso)->update(['reingreso_fecha_limite' => $this->fecha_limite]);

        $this->dispatchBrowserEvent('modal', [
            'modal' => '#modal_fecha_matricula',
            'action' => 'hide',
        ]);
        $this->alerta('¡Éxito!', 'La fecha se cambió correctamente.', 'success', 'success');
        $this->reset('id_reingreso', 'fecha_limite');
    }

    // columna «Matrícula del ciclo I»: solo en los reingresos con grupo guardado, y en el ultimo de cada alumno
    private function estadoMatricula(Reingreso $reingreso): ?array
    {
        $matricula = MatriculaReingreso::de($reingreso->admitido);
        if ($matricula?->reingreso->id_reingreso !== $reingreso->id_reingreso) {
            return null;
        }

        [$color, $texto, $detalle, $cambiaFecha] = match ($matricula->estado()) {
            MatriculaReingreso::MATRICULADO => ['success', 'Matriculado', '', false],
            MatriculaReingreso::COMPLETO => ['secondary', 'No le falta nada', '', false],
            MatriculaReingreso::PENDIENTE => ['warning', 'Pendiente', 'Hasta el ' . $matricula->fechaLimite(), true],
            MatriculaReingreso::VENCIDA => ['danger', 'Venció', 'El ' . $matricula->fechaLimite(), true],
            MatriculaReingreso::SIN_FECHA => ['danger', 'Falta la fecha', '', true],
            MatriculaReingreso::SIN_CURSOS => ['warning', 'Sin cursos', 'Falta cargarlos en su proceso', false],
        };

        return compact('color', 'texto', 'detalle', 'cambiaFecha');
    }

    // que hara cuando no le falta nada del ciclo I
    private function siguienteMatricula(AvanceCiclos $avance): string
    {
        $ciclo = $avance->ciclosCompletos() + 1;

        return $ciclo > $this->procesoElegido()->programa_plan->programa->duracion_ciclos
            ? 'Ya tiene todos los cursos de su plan.'
            : 'Se matricula cuando abras el ciclo ' . convertirNumeroARomano($ciclo) . ', como siempre.';
    }

    // lo que dejo sin pagar antes de retirarse. Avisa pero no bloquea: la constancia de no adeudo la da Posgrado
    private function avisoDeuda(): ?array
    {
        $deuda = $this->detalle_estudiante ? DeudaAnterior::de($this->detalle_estudiante) : null;

        return $deuda ? [
            'color' => 'warning',
            'titulo' => 'Debe ' . AvisoReingreso::soles($deuda->monto()) . ' de enseñanza del ' . $deuda->ciclos() . '.',
            'texto' => 'Para reingresar no debe tener pagos pendientes: pídele que lo pague antes de registrar su reingreso.'
                . ($deuda->enRevision ? ' Ya registró ' . AvisoReingreso::soles($deuda->enRevision) . ', que Contabilidad todavía no valida.' : ''),
        ] : null;
    }

    // lo que pagara el alumno: su matricula y la enseñanza de los cursos que le faltan
    private function costos(ProgramaProceso $proceso, AvanceCiclos $avance): array
    {
        $soles = AvisoReingreso::soles(...);
        $monto = fn ($concepto) => $soles(ConceptoPago::find($concepto)->concepto_pago_monto);
        $extemporanea = $monto(MatriculaReingreso::CONCEPTO_EXTEMPORANEA);
        $fin = date('d/m/Y', strtotime($proceso->admision->admision_fecha_fin_matricula));
        $creditos = $avance->faltantes(1)->sum('curso.curso_credito');

        return [
            'matricula' => MatriculaReingreso::conceptoDelProceso($proceso, now()->toDateString()) === MatriculaReingreso::CONCEPTO_MATRICULA
                ? $monto(MatriculaReingreso::CONCEPTO_MATRICULA) . " hasta el $fin. Después, extemporánea: $extemporanea."
                : "Extemporánea, $extemporanea. La normal terminó el $fin.",
            'ensenanza' => $creditos ? $soles(MatriculaReingreso::costoEnseñanza($proceso, $creditos)) . " por $creditos créditos." : null,
        ];
    }

    // lo que le queda por llevar del ciclo I segun las notas que se van escribiendo
    private function resumen(AvanceCiclos $avance): array
    {
        $cursos = $avance->cursos(1)->count();
        $aprobados = $avance->aprobados(1)->count();
        $llevando = $avance->llevando(1)->count();
        $faltan = $avance->faltantes(1)->pluck('curso.curso_nombre');

        if (!$cursos) {
            return ['color' => 'warning', 'titulo' => 'Este proceso todavía no tiene cursos del ciclo I.', 'texto' => 'El alumno podrá matricularse cuando estén cargados.'];
        }

        $siLleva = $llevando ? ($llevando == 1 ? ' El otro ya lo está llevando.' : " Los otros $llevando ya los está llevando.") : '';
        if ($faltan->isEmpty()) {
            return [
                'color' => 'success',
                'titulo' => $llevando ? "Aprobó $aprobados de $cursos cursos del ciclo I." : "Aprobó los $cursos cursos del ciclo I.",
                'texto' => trim($siLleva . ' No le falta nada. ' . $this->siguienteMatricula($avance)),
            ];
        }
        if (!$aprobados && !$llevando) {
            return ['color' => 'warning', 'titulo' => 'No tiene cursos aprobados.', 'texto' => "Llevará los $cursos del ciclo I."];
        }

        return [
            'color' => 'primary',
            'titulo' => "Aprobó $aprobados de $cursos cursos del ciclo I.",
            'texto' => ($faltan->count() == 1 ? 'Le falta: ' : 'Le faltan: ') . $faltan->join(', ', ' y ') . '.' . $siLleva,
        ];
    }

    public function render()
    {
        $reingresos = Reingreso::join('admitido', 'reingreso.id_admitido', 'admitido.id_admitido')
            ->join('persona', 'admitido.id_persona', 'persona.id_persona')
            ->with('admitido.persona', 'programa_proceso.admision', 'programa_proceso.programa_plan.plan', 'programa_proceso.programa_plan.programa')
            ->where(function ($query) {
                $query->where('reingreso.reingreso_codigo', 'like', '%' . $this->search . '%')
                    ->orWhere('persona.nombre_completo', 'like', '%' . $this->search . '%');
            })
            ->where('reingreso.id_tipo_reingreso', 1) // Individual
            ->orderBy('id_reingreso', 'desc')
            ->select('reingreso.*')
            ->paginate(20);

        $estudiantes = Admitido::join('programa_proceso', 'admitido.id_programa_proceso', 'programa_proceso.id_programa_proceso')
            ->join('programa_plan', 'programa_proceso.id_programa_plan', 'programa_plan.id_programa_plan')
            ->join('programa', 'programa_plan.id_programa', 'programa.id_programa')
            ->join('persona', 'admitido.id_persona', 'persona.id_persona')
            ->where('admitido.admitido_estado', 2)
            ->orderBy('persona.nombre_completo', 'asc')
            ->get();

        // obtener planes y procesos del programa del estudiante, en cualquier modalidad
        $planes = $this->estudiante ? ProgramaPlan::join('programa', 'programa_plan.id_programa', 'programa.id_programa')
            ->join('plan', 'programa_plan.id_plan', 'plan.id_plan')
            ->orderBy('plan.plan', 'asc')
            ->select('plan.id_plan', 'plan.plan')
            ->distinct()
            ->get() : collect();
        $procesos = $this->estudiante && $this->plan
            ? RegistroReingreso::procesosDestino(Admitido::find($this->estudiante), $this->plan)
            : collect();

        // grupos del proceso con sus cupos
        $proceso_elegido = $procesos->firstWhere('id_programa_proceso', $this->proceso);
        $cupos = $proceso_elegido ? CuposDeGrupo::libres($proceso_elegido->id_programa_proceso) : [];
        $grupos = ProgramaProcesoGrupo::whereIn('id_programa_proceso_grupo', array_keys($cupos))->orderBy('grupo_detalle')->get();

        // cursos del proceso y lo que le falta del ciclo I
        $avance = $proceso_elegido && $this->paso > 1 ? $this->avance() : null;

        return view('livewire.modulo-administrador.gestion-reingreso.individual.index', [
            'reingresos' => $reingresos,
            'reingreso_fecha' => Reingreso::find($this->id_reingreso),
            'estados_matricula' => $reingresos->mapWithKeys(fn ($reingreso) => [$reingreso->id_reingreso => $this->estadoMatricula($reingreso)]),
            'estudiantes' => $estudiantes,
            'aviso_deuda' => $this->paso == 1 ? $this->avisoDeuda() : null,
            'planes' => $planes,
            'procesos' => $procesos,
            'proceso_elegido' => $proceso_elegido,
            'grupos' => $grupos,
            'cupos' => $cupos,
            'cursos' => $this->paso == 2 ? $this->cursos() : collect(),
            'avance' => $avance,
            'resumen' => $avance ? $this->resumen($avance) : null,
            'siguiente_matricula' => $avance ? $this->siguienteMatricula($avance) : null,
            'costos' => $avance ? $this->costos($proceso_elegido, $avance) : null,
        ]);
    }

    public function mount()
    {
        $this->matriculas = collect();
    }

    public function abrirModalAsignarResolucion($idReingreso)
    {
        $reingreso = Reingreso::find($idReingreso);
        $this->id_reingreso = $reingreso->id_reingreso;
        $this->title_modal = 'Asignar Resolución a los Cursos de este reingreso';

        $this->nombreResolucion = 'RESOLUCION DE REINGRESO ' . $reingreso->reingreso_resolucion;

        // obtebnemos las matriculas y cursos
        $this->cargarMatriculas($reingreso->id_admitido, $reingreso);

        // abrir modal
        $this->dispatchBrowserEvent('modal', [
            'modal' => '#modalAsiganarResolucion',
            'action' => 'show',
        ]);
    }

    public function cargarMatriculas($idAdmitido, $reingreso = null)
    {
        $matriculas = ModelMatricula::query()
            ->with([
                'cursos' => function ($query) {
                    $query->with([
                        'cursoProgramaPlan' => function ($query) {
                            $query->with('curso');
                        }
                    ]);
                }
            ])
            ->where('id_admitido', $idAdmitido)
            ->get();

        $this->matriculas = $matriculas;

        // cargar los cursos seleccionados
        $cursosSeleccionados = [];
        foreach ($matriculas as $matricula) {
            foreach ($matricula->cursos as $curso) {
                if ($curso->id_reingreso == $reingreso->id_reingreso) {
                    $cursosSeleccionados[] = $curso->id_matricula_curso;
                }
            }
        }

        $this->cursosSeleccionados = $cursosSeleccionados;
    }

    public function limpiarModalAsignarResolucion()
    {
        $this->reset([
            'title_modal',
            'nombreResolucion',
            'matriculas',
            'cursosSeleccionados',
            'id_reingreso',
        ]);
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function cerrarModalAsignarResolucion()
    {
        $this->dispatchBrowserEvent('modal', [
            'modal' => '#modalAsiganarResolucion',
            'action' => 'hide',
        ]);

        $this->limpiarModalAsignarResolucion();
    }

    public function asignarResolucion()
    {
        if (count($this->cursosSeleccionados) == 0) {
            $this->dispatchBrowserEvent('alerta-basica', [
                'title' => '¡Error!',
                'text' => 'Debe seleccionar al menos un curso para asignar la resolución.',
                'icon' => 'error',
                'confirmButtonText' => 'Aceptar',
                'color' => 'danger'
            ]);
            return;
        }

        // $reingreso = Reingreso::find($this->id_reingreso);
        // $admitido = Admitido::find($reingreso->id_admitido);

        foreach ($this->cursosSeleccionados as $id_matricula_curso) {
            $matriculaCurso = ModelMatriculaCurso::find($id_matricula_curso);
            if ($matriculaCurso) {
                $matriculaCurso->id_reingreso = $this->id_reingreso;
                $matriculaCurso->save();
            }
        }

        $this->dispatchBrowserEvent('alerta-basica', [
            'title' => '¡Éxito!',
            'text' => 'Resolución asignada correctamente.',
            'icon' => 'success',
            'confirmButtonText' => 'Aceptar',
            'color' => 'success'
        ]);

        $this->cerrarModalAsignarResolucion();
    }

    public function eliminarCursoSeleccionado($id_matricula_curso)
    {
        $matriculaCurso = ModelMatriculaCurso::find($id_matricula_curso);
        if ($matriculaCurso) {
            $matriculaCurso->id_reingreso = null;
            $matriculaCurso->save();
        }

        $reingreso = Reingreso::find($this->id_reingreso);
        $this->cargarMatriculas($reingreso->id_admitido, $reingreso);
    }
}
