<?php

namespace App\Http\Livewire\Tramite\Cuenta;

use App\Services\Tramite\ClaveOlvidada;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * «Olvidé mi contraseña»: escribe su correo y le llega un enlace para crear otra. Responde lo mismo haya o no una cuenta con ese correo.
 */
class Olvide extends Component
{
    public string $correo = '';

    /** A dónde se envió, si hay una cuenta. */
    public string $enviado = '';

    /** Ya lo pidió otra vez. */
    public bool $repetido = false;

    public string $aviso = '';

    public function enviar(ClaveOlvidada $olvidada): void
    {
        $this->resetErrorBag();
        $this->aviso = '';
        $this->correo = mb_strtolower(trim($this->correo));

        if (filter_var($this->correo, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError('correo', $this->correo === '' ? 'Escribe el correo con el que ingresas.' : 'Escríbelo completo, como nombre@correo.com.');

            return;
        }

        $lugar = 'tramite-clave:'.request()->ip();

        if (RateLimiter::tooManyAttempts($lugar, 30)) {
            $this->aviso = 'Se pidieron muchos enlaces seguidos desde este lugar. Espera una hora y vuelve a intentarlo.';

            return;
        }

        RateLimiter::hit($lugar, 3600);
        $olvidada->pedir($this->correo);
        $this->repetido = $this->enviado === $this->correo;
        $this->enviado = $this->correo;

        if (! $this->repetido) {
            $this->dispatchBrowserEvent('registro-pagina');
        }
    }

    /** Se registró con otro. */
    public function otroCorreo(): void
    {
        $this->reset();
        $this->dispatchBrowserEvent('registro-enfocar', ['id' => 'correo']);
    }

    public function render(): View
    {
        return view('tramite.livewire.cuenta.olvide');
    }
}
