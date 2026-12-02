<?php

namespace App\Http\Livewire\Tramite\Preview;

use Livewire\Component;

/**
 * Bandeja de Secretaría con datos de ejemplo, para revisar el diseño y la experiencia del módulo.
 * Solo se usa en local (/tramite/preview/personal) y no toca la base de datos.
 */
class Bandeja extends Component
{
    public array $expedientes = [];

    public ?string $seleccionado = null;

    public $motivo = null;

    public string $observacion = '';

    public const ESTADOS = [
        'recibir' => ['Por recibir', 'warning', 'time'],
        'evaluacion' => ['En evaluación', 'primary', 'questionnaire-tablet'],
        'observado' => ['Observado', 'danger', 'cross-circle'],
        'emitir' => ['Listo para emitir', 'success', 'check-circle'],
    ];

    public const MOTIVOS = [
        'ilegible' => 'Documento ilegible',
        'record' => 'Récord académico desactualizado',
        'pago' => 'Pago no corresponde al trámite',
        'solicitud' => 'Solicitud incompleta',
        'otro' => 'Otro motivo',
    ];

    public function mount(): void
    {
        abort_unless(app()->environment('local'), 404);

        $this->expedientes = [
            ['codigo' => 'EXP-2026-000124', 'nombre' => 'Estudiante de ejemplo 1', 'programa' => 'Maestría en Gestión Pública', 'tipo' => 'Constancia de egresado', 'fecha' => '02/12/2026 10:15', 'estado' => 'recibir', 'monto' => 70],
            ['codigo' => 'EXP-2026-000123', 'nombre' => 'Estudiante de ejemplo 2', 'programa' => 'Doctorado en Educación', 'tipo' => 'Constancia de matrícula', 'fecha' => '02/12/2026 09:40', 'estado' => 'recibir', 'monto' => 30],
            ['codigo' => 'EXP-2026-000122', 'nombre' => 'Estudiante de ejemplo 6', 'programa' => 'Maestría en Educación', 'tipo' => 'Constancia de no adeudo', 'fecha' => '01/12/2026 18:05', 'estado' => 'recibir', 'monto' => 30],
            ['codigo' => 'EXP-2026-000121', 'nombre' => 'Estudiante de ejemplo 3', 'programa' => 'Maestría en Salud Pública', 'tipo' => 'Constancia de no adeudo', 'fecha' => '01/12/2026 16:02', 'estado' => 'evaluacion', 'monto' => 30],
            ['codigo' => 'EXP-2026-000119', 'nombre' => 'Estudiante de ejemplo 4', 'programa' => 'Maestría en Educación', 'tipo' => 'Constancia de estudios', 'fecha' => '01/12/2026 11:27', 'estado' => 'observado', 'monto' => 30],
            ['codigo' => 'EXP-2026-000117', 'nombre' => 'Estudiante de ejemplo 5', 'programa' => 'Maestría en Gestión Pública', 'tipo' => 'Constancia de matrícula', 'fecha' => '30/11/2026 15:48', 'estado' => 'emitir', 'monto' => 30],
        ];
    }

    public function ver(string $codigo): void
    {
        $this->simularEspera();
        $this->seleccionado = $codigo;
        $this->reset('motivo', 'observacion');
        $this->resetErrorBag();
    }

    public function recibir(): void
    {
        $this->simularEspera(600);
        $this->cambiarEstado('evaluacion');
        $this->dispatchBrowserEvent('modal', ['id' => 'modalExpediente', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => "Expediente {$this->seleccionado} recibido y enviado a evaluación.",
        ]);
    }

    public function observar(): void
    {
        $this->validate([
            'motivo' => 'required|in:' . implode(',', array_keys(self::MOTIVOS)),
            'observacion' => 'required|string|min:10|max:500',
        ], [], [
            'motivo' => 'motivo',
            'observacion' => 'detalle de la observación',
        ]);

        $this->simularEspera(600);
        $this->cambiarEstado('observado');
        $this->dispatchBrowserEvent('modal', ['id' => 'modalExpediente', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'warning',
            'mensaje' => "Se notificó la observación del expediente {$this->seleccionado} al estudiante.",
            'titulo' => 'Expediente observado',
        ]);
    }

    public function exportar(): void
    {
        $this->simularEspera(900);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'info',
            'mensaje' => 'En el módulo real se descargará el Excel de la bandeja.',
            'titulo' => 'Vista de muestra',
        ]);
    }

    private function cambiarEstado(string $estado): void
    {
        foreach ($this->expedientes as $i => $expediente) {
            if ($expediente['codigo'] === $this->seleccionado) {
                $this->expedientes[$i]['estado'] = $estado;
            }
        }
    }

    /** Simula la demora del servidor para poder ver los estados de carga. */
    private function simularEspera(int $milisegundos = 400): void
    {
        usleep($milisegundos * 1000);
    }

    public function render()
    {
        $actual = collect($this->expedientes)->firstWhere('codigo', $this->seleccionado);

        return view('tramite.livewire.preview.bandeja', [
            'estados' => self::ESTADOS,
            'motivos' => self::MOTIVOS,
            'actual' => $actual,
            'resumen' => collect($this->expedientes)->countBy('estado'),
            'tipos' => collect($this->expedientes)->pluck('tipo')->unique()->sort()->values(),
        ]);
    }
}
