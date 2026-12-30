<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\Texto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Tipos de constancia, solo para Administración (TipoPolicy): una fila por tipo, en el orden en que los ven los
 * estudiantes. Aquí se publican, despublican y ordenan; se crean y editan en su propia página (EditarTipo).
 * No se borran: el que ya no se ofrece se deja sin publicar.
 */
class Tipos extends Component
{
    use AuthorizesRequests;

    /** Lo que se anuncia al lector de pantalla después de cambiar el orden. */
    protected string $anuncio = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    public function hydrate(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    /**
     * Publica el tipo o deja de publicarlo: los estudiantes solo pueden pedir los publicados. Se dice cómo debe quedar, no
     * que cambie: así dos clics seguidos no lo publican y lo quitan.
     */
    public function publicar(int $idTipo, bool $si): void
    {
        // Lo que falta para publicarlo se revisa con el tipo bloqueado, en la misma transacción que lo cambia
        [$tipo, $falta] = DB::transaction(function () use ($idTipo, $si) {
            $tipo = Tipo::query()->with('conceptoPago')->lockForUpdate()->findOrFail($idTipo);
            $this->authorize('update', $tipo);

            if ($si && ! $tipo->activo && ($falta = $tipo->faltaParaActivar()) !== []) {
                return [$tipo, $falta];
            }

            $tipo->update(['activo' => $si]);

            return [$tipo, []];
        });
        $nombre = Texto::minuscula($tipo->nombre);

        $this->dispatchBrowserEvent('toast', match (true) {
            $falta !== [] => ['tipo' => 'warning', 'mensaje' => "Para que los estudiantes puedan pedir la {$nombre} falta ".Texto::enumerar($falta).'.'],
            $si => ['tipo' => 'success', 'mensaje' => "Los estudiantes ya pueden pedir la {$nombre}."],
            default => ['tipo' => 'success', 'mensaje' => "Los estudiantes ya no pueden pedir la {$nombre}."],
        });
    }

    /** Sube (-1) o baja (+1) el tipo en la lista que ven los estudiantes. */
    public function mover(int $idTipo, int $paso): void
    {
        // Se lee el orden con las filas bloqueadas: dos clics seguidos no dejan dos tipos con el mismo número
        $lugar = DB::transaction(function () use ($idTipo, $paso) {
            $tipos = Tipo::query()->orderBy('orden')->orderBy('id_tramite_tipo')->lockForUpdate()->get()->values();
            $posicion = $tipos->search(fn (Tipo $tipo) => $tipo->id_tramite_tipo === $idTipo);

            if ($posicion === false) {
                return null;
            }

            $this->authorize('update', $tipos[$posicion]);
            $destino = $posicion + ($paso < 0 ? -1 : 1);

            if (! $tipos->has($destino)) {
                return null;
            }

            $orden = $tipos->all();
            [$orden[$posicion], $orden[$destino]] = [$orden[$destino], $orden[$posicion]];

            foreach (array_values($orden) as $i => $tipo) {
                if ($tipo->orden !== $i + 1) {
                    $tipo->update(['orden' => $i + 1]);
                }
            }

            return ['nombre' => $tipos[$posicion]->nombre, 'numero' => $destino + 1, 'de' => count($orden)];
        });

        if ($lugar === null) {
            return;
        }

        $this->anuncio = "{$lugar['nombre']}: ahora en el lugar {$lugar['numero']} de {$lugar['de']}.";

        // El foco sigue en la misma fila; si llegó al tope, pasa a la otra flecha
        $sube = $paso < 0 ? $lugar['numero'] > 1 : $lugar['numero'] === $lugar['de'];
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => ($sube ? 'subir-' : 'bajar-').$idTipo]);
    }

    public function render()
    {
        return view('tramite.livewire.personal.tipos', [
            'tipos' => Tipo::query()
                ->with('conceptoPago', 'requisitos')
                ->withCount([
                    'expedientes as en_tramite_count' => fn (Builder $q) => $q->abiertos(),
                    // Las de este año que siguen vigentes: una anulada después de emitida no cuenta
                    'expedientes as emitidas_count' => fn (Builder $q) => $q
                        ->where('estado', '!=', EstadoExpediente::Anulado->value)
                        ->whereHas('constancia', fn (Builder $c) => $c->delAnio(now()->year)),
                ])
                ->orderBy('orden')->orderBy('id_tramite_tipo')
                ->get(),
            'anuncio' => $this->anuncio,
        ]);
    }

    /** Lo que le falta para publicarse, dicho en su fila; null si no le falta nada. */
    public static function loQueFalta(Tipo $tipo): ?string
    {
        $concepto = match (true) {
            $tipo->conceptoPago === null => 'ninguno',
            (int) $tipo->conceptoPago->concepto_pago_estado !== 1 => 'inactivo',
            default => null,
        };
        $pide = $tipo->requisitos->isNotEmpty();

        $dice = match (true) {
            $concepto === null && $pide => null,
            $concepto === null => 'falta al menos un requisito.',
            $concepto === 'ninguno' && $pide => 'falta el concepto de pago: de ahí sale su costo.',
            $concepto === 'ninguno' => 'falta el concepto de pago, de donde sale su costo, y al menos un requisito.',
            $pide => 'falta activar en SIEPG su concepto de pago: hoy nadie podría pagarla.',
            default => 'falta activar en SIEPG su concepto de pago y agregarle al menos un requisito.',
        };

        return $dice === null ? null : "Para publicarla {$dice}".(blank($tipo->descripcion) ? ' Tampoco tiene descripción.' : '');
    }
}
