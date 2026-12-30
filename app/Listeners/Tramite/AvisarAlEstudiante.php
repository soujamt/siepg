<?php

namespace App\Listeners\Tramite;

use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\CuentaCerrada;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Mail\Tramite\ConstanciaListaMail;
use App\Mail\Tramite\CorreoTramite;
use App\Mail\Tramite\CuentaCerradaMail;
use App\Mail\Tramite\ExpedienteAnuladoMail;
use App\Mail\Tramite\ExpedienteConDeudaMail;
use App\Mail\Tramite\ExpedienteObservadoMail;
use App\Models\Tramite\Expediente;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envía por correo los avisos del trámite al estudiante, al correo de su ficha en SIEPG (persona.correo).
 *
 * Va en la cola, como los demás correos de SIEPG: el paso del trámite termina sin esperar al servidor
 * de correo, y si este falla el envío se reintenta sin afectar el expediente. Necesita el worker de la
 * cola (php artisan queue:work); en local los correos llegan al servidor de pruebas configurado en .env.
 */
class AvisarAlEstudiante implements ShouldQueue
{
    /** Intentos por correo, esperando 1 y luego 5 minutos entre ellos. */
    public int $tries = 3;

    public array $backoff = [60, 300];

    public function subscribe(): array
    {
        return [
            ExpedienteObservado::class => 'expedienteObservado',
            ExpedienteConDeuda::class => 'expedienteConDeuda',
            ConstanciaLista::class => 'constanciaLista',
            ExpedienteAnulado::class => 'expedienteAnulado',
            CuentaCerrada::class => 'cuentaCerrada',
        ];
    }

    public function expedienteObservado(ExpedienteObservado $evento): void
    {
        $this->enviar($evento->expediente, new ExpedienteObservadoMail($evento->expediente));
    }

    public function expedienteConDeuda(ExpedienteConDeuda $evento): void
    {
        $this->enviar($evento->expediente, new ExpedienteConDeudaMail($evento->expediente));
    }

    public function constanciaLista(ConstanciaLista $evento): void
    {
        $this->enviar($evento->expediente, new ConstanciaListaMail($evento->expediente));
    }

    public function expedienteAnulado(ExpedienteAnulado $evento): void
    {
        $this->enviar($evento->expediente, new ExpedienteAnuladoMail($evento->expediente, $evento->area, $evento->motivo));
    }

    public function cuentaCerrada(CuentaCerrada $evento): void
    {
        $this->enviar($evento->expediente, new CuentaCerradaMail($evento->expediente, $evento->area, $evento->motivo, $evento->anulados));
    }

    private function enviar(Expediente $expediente, CorreoTramite $correo): void
    {
        $destino = trim((string) $expediente->persona?->correo);

        if (filter_var($destino, FILTER_VALIDATE_EMAIL) === false) {
            Log::warning("Trámite: no se envió «{$correo->envelope()->subject}» porque el estudiante del expediente {$expediente->codigo} no tiene un correo válido.");

            return;
        }

        Mail::to($destino)->send($correo);
    }
}
