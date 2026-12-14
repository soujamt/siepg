<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Tipo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Tipos de constancia, solo para Administración (TipoPolicy): una tarjeta por tipo, en el orden en que los ven
 * los estudiantes. Aquí se publican, despublican y ordenan; se crean y editan en su propia página (EditarTipo).
 * No se borran: el que ya no se ofrece se despublica.
 */
class Tipos extends Component
{
    use AuthorizesRequests;

    public function mount(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    public function hydrate(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    /** Publica o retira el tipo: los estudiantes solo pueden pedir los activos. */
    public function cambiarEstado(int $idTipo): void
    {
        // Lo que falta para publicarlo se revisa con el tipo bloqueado, en la misma transacción que lo cambia
        [$tipo, $falta] = DB::transaction(function () use ($idTipo) {
            $tipo = Tipo::query()->with('conceptoPago')->lockForUpdate()->findOrFail($idTipo);
            $this->authorize('update', $tipo);

            if (! $tipo->activo && ($falta = $tipo->faltaParaActivar()) !== []) {
                return [$tipo, $falta];
            }

            $tipo->update(['activo' => ! $tipo->activo]);

            return [$tipo, []];
        });

        if ($falta !== []) {
            $this->dispatchBrowserEvent('toast', [
                'tipo' => 'warning',
                'mensaje' => "Para que los estudiantes puedan pedir la {$tipo->nombre} falta ".collect($falta)->join(', ', ' y ').'.',
            ]);

            return;
        }

        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => $tipo->activo
                ? "Los estudiantes ya pueden pedir la {$tipo->nombre}."
                : "Los estudiantes ya no pueden pedir la {$tipo->nombre}."
                    .($tipo->expedientes()->abiertos()->exists() ? ' Las solicitudes en trámite siguen su curso.' : ''),
        ]);
    }

    /** Sube (-1) o baja (+1) el tipo en la lista que ven los estudiantes. */
    public function mover(int $idTipo, int $paso): void
    {
        // Se lee el orden con las filas bloqueadas: dos clics seguidos no dejan dos tipos con el mismo número
        DB::transaction(function () use ($idTipo, $paso) {
            $tipos = Tipo::query()->orderBy('orden')->orderBy('id_tramite_tipo')->lockForUpdate()->get()->values();
            $posicion = $tipos->search(fn (Tipo $tipo) => $tipo->id_tramite_tipo === $idTipo);

            if ($posicion === false) {
                return;
            }

            $this->authorize('update', $tipos[$posicion]);
            $destino = $posicion + ($paso < 0 ? -1 : 1);

            if (! $tipos->has($destino)) {
                return;
            }

            $orden = $tipos->all();
            [$orden[$posicion], $orden[$destino]] = [$orden[$destino], $orden[$posicion]];

            foreach (array_values($orden) as $i => $tipo) {
                if ($tipo->orden !== $i + 1) {
                    $tipo->update(['orden' => $i + 1]);
                }
            }
        });
    }

    public function render()
    {
        $anio = now()->year;

        return view('tramite.livewire.personal.tipos', [
            'anio' => $anio,
            'tipos' => Tipo::query()
                ->with('conceptoPago', 'requisitos', 'areas')
                ->withCount([
                    'expedientes as en_tramite_count' => fn (Builder $q) => $q->abiertos(),
                    // Las de este año que siguen vigentes: una anulada después de emitida no cuenta
                    'expedientes as emitidas_count' => fn (Builder $q) => $q
                        ->where('estado', '!=', EstadoExpediente::Anulado->value)
                        ->whereHas('constancia', fn (Builder $c) => $c->delAnio($anio)),
                ])
                ->orderBy('orden')->orderBy('id_tramite_tipo')
                ->get(),
        ]);
    }
}
