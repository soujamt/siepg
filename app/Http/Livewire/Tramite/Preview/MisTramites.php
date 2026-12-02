<?php

namespace App\Http\Livewire\Tramite\Preview;

use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * "Mis trámites" del estudiante con datos de ejemplo, para revisar el diseño y la experiencia del módulo.
 * Solo se usa en local (/tramite/preview/estudiante) y no toca la base de datos.
 * Los archivos quedan en la carpeta temporal de Livewire y no se guardan.
 */
class MisTramites extends Component
{
    use WithFileUploads;

    public array $tramites = [];

    // Nueva solicitud
    public $tipo = null;

    public $pago = null;

    public $solicitud = null;

    public $record = null;

    public string $comentario = '';

    // Subsanación
    public ?string $subsanando = null;

    public $recordNuevo = null;

    public const TIPOS = [
        'matricula' => ['Constancia de matrícula', 30],
        'egresado' => ['Constancia de egresado', 70],
        'noadeudo' => ['Constancia de no adeudo', 30],
        'estudios' => ['Constancia de estudios', 30],
    ];

    public const PAGOS = [
        '15872' => 'Operación 15872 · S/ 70.00 · 01/12/2026',
        '15901' => 'Operación 15901 · S/ 30.00 · 02/12/2026',
    ];

    public const PASOS = ['Solicitud', 'Recepción', 'Evaluación', 'Emitida'];

    public function mount(): void
    {
        abort_unless(app()->environment('local'), 404);

        $this->tramites = [
            ['codigo' => 'EXP-2026-000124', 'tipo' => 'Constancia de egresado', 'fecha' => '02/12/2026', 'paso' => 1, 'estado' => 'recibir', 'nota' => null],
            ['codigo' => 'EXP-2026-000119', 'tipo' => 'Constancia de estudios', 'fecha' => '01/12/2026', 'paso' => 2, 'estado' => 'observado', 'nota' => 'Coordinación: el récord académico adjunto no corresponde al semestre 2026-I. Adjunta el récord actualizado.'],
            ['codigo' => 'EXP-2026-000098', 'tipo' => 'Constancia de matrícula', 'fecha' => '18/11/2026', 'paso' => 4, 'estado' => 'emitida', 'nota' => null],
        ];
    }

    public function enviar(): void
    {
        $this->validate([
            'tipo' => 'required|in:' . implode(',', array_keys(self::TIPOS)),
            'pago' => 'required|in:' . implode(',', array_keys(self::PAGOS)),
            'solicitud' => 'required|file|mimes:pdf|max:5120',
            'record' => 'required|file|mimes:pdf|max:5120',
            'comentario' => 'nullable|string|max:300',
        ], [], [
            'tipo' => 'tipo de constancia',
            'pago' => 'pago',
            'solicitud' => 'solicitud simple',
            'record' => 'récord académico',
        ]);

        usleep(700 * 1000); // simula la demora del servidor

        $codigo = 'EXP-2026-' . str_pad((string) random_int(125, 999), 6, '0', STR_PAD_LEFT);
        array_unshift($this->tramites, [
            'codigo' => $codigo,
            'tipo' => self::TIPOS[$this->tipo][0],
            'fecha' => now()->format('d/m/Y'),
            'paso' => 1,
            'estado' => 'recibir',
            'nota' => null,
        ]);

        $this->reset('tipo', 'pago', 'solicitud', 'record', 'comentario');
        $this->resetErrorBag();
        $this->dispatchBrowserEvent('modal', ['id' => 'modalSolicitud', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'titulo' => 'Solicitud enviada',
            'mensaje' => "Tu expediente es {$codigo}. Te avisaremos por correo cada avance.",
        ]);
    }

    public function abrirSubsanacion(string $codigo): void
    {
        $this->subsanando = $codigo;
        $this->reset('recordNuevo');
        $this->resetErrorBag();
    }

    public function subsanar(): void
    {
        $this->validate(['recordNuevo' => 'required|file|mimes:pdf|max:5120'], [], ['recordNuevo' => 'récord académico']);

        usleep(600 * 1000);

        foreach ($this->tramites as $i => $tramite) {
            if ($tramite['codigo'] === $this->subsanando) {
                $this->tramites[$i] = array_merge($tramite, ['estado' => 'recibir', 'paso' => 1, 'nota' => null]);
            }
        }

        $this->dispatchBrowserEvent('modal', ['id' => 'modalSubsanar', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => "Enviaste la corrección del expediente {$this->subsanando}. Secretaría la revisará.",
        ]);
        $this->reset('subsanando', 'recordNuevo');
    }

    public function descargar(string $codigo): void
    {
        usleep(800 * 1000);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'info',
            'titulo' => 'Vista de muestra',
            'mensaje' => "En el módulo real se descargará el PDF de la constancia del expediente {$codigo}.",
        ]);
    }

    public function render()
    {
        return view('tramite.livewire.preview.mis-tramites', [
            'tipos' => self::TIPOS,
            'pagos' => self::PAGOS,
            'pasos' => self::PASOS,
            'estados' => [
                'recibir' => ['Por recibir', 'warning'],
                'observado' => ['Observado', 'danger'],
                'emitida' => ['Emitida', 'success'],
            ],
        ]);
    }
}
