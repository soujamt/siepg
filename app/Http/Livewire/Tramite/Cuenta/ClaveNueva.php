<?php

namespace App\Http\Livewire\Tramite\Cuenta;

use App\Exceptions\Tramite\TramiteException;
use App\Services\Tramite\ClaveOlvidada;
use App\Services\Tramite\Identidad;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Crea su contraseña nueva con el enlace que le llegó. Después ingresa con ella: el enlace por sí solo no abre su cuenta. */
class ClaveNueva extends Component
{
    public string $token = '';

    public string $clave = '';

    public function guardar(ClaveOlvidada $olvidada)
    {
        $this->resetErrorBag();
        $cuenta = $olvidada->cuenta($this->token);

        if ($cuenta === null) {
            return;   // la página dice que venció
        }

        $problema = Crear::problemaDeClave($this->clave) ?? ($this->clave === Identidad::numero($cuenta->persona) ? 'Elige una que no sea tu número de documento.' : null);

        if ($problema !== null) {
            $this->addError('clave', $problema);

            return;
        }

        try {
            $cuenta = $olvidada->guardar($this->token, $this->clave);
        } catch (TramiteException) {
            return;
        }

        // En esta computadora puede haber quedado abierta otra cuenta
        auth('plataforma')->logout();

        return redirect()->route('plataforma.login')
            ->with('acceso-correo', $cuenta->usuario_estudiante)
            ->with('acceso-listo', ['titulo' => 'Guardaste tu contraseña nueva', 'texto' => 'Ya puedes ingresar con ella.']);
    }

    public function render(ClaveOlvidada $olvidada): View
    {
        return view('tramite.livewire.cuenta.clave-nueva', ['correo' => $olvidada->cuenta($this->token)?->usuario_estudiante]);
    }
}
