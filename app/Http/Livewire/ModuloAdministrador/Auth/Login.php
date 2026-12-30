<?php

namespace App\Http\Livewire\ModuloAdministrador\Auth;

use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

class Login extends Component
{
    public $email; // sirve para el login es la variable de email que se envia al controlador
    public $password; // sirve para el login es la variable de password que se envia al controlador

    // nombres de los campos en los mensajes de validacion
    private const CAMPOS = ['email' => 'correo electrónico', 'password' => 'contraseña'];

    public function updated($field)
    {
        $this->validateOnly($field, [
            'email' => 'required|email',
            'password' => 'required',
        ], [], self::CAMPOS);
    }

    public function ingresar()
    {
        // validacion de los campos
        $this->validate([
            'email' => 'required|email',
            'password' => 'required',
        ], [], self::CAMPOS);

        // simulamos un retraso de 3 segundos para evitar ataques de fuerza bruta
        sleep(3);

        // primero la contraseña: a quien no la sabe no se le dice si el usuario existe o esta inactivo
        $usuario = Usuario::where('usuario_correo', $this->email)->first();
        if (!$usuario || !Hash::check($this->password, $usuario->usuario_password)) {
            return $this->noPudo('El correo o la contraseña no son correctos', 'Revisa que la contraseña esté escrita tal cual, con sus mayúsculas.');
        }

        // el usuario esta inactivo
        if ($usuario->usuario_estado == 0) {
            return $this->noPudo('Tu usuario está inactivo', 'La contraseña es correcta, pero no puedes ingresar. Pide que lo activen a quien administra SIEPG.');
        }

        // el usuario no tiene un trabajador asignado
        if (!$usuario->id_trabajador_tipo_trabajador) {
            return $this->noPudo('Tu usuario no tiene un trabajador asignado', 'La contraseña es correcta, pero no puedes ingresar. Pide que te lo asigne quien administra SIEPG.');
        }

        // cada tipo de trabajador (y cada area de los administrativos) tiene su vista: Usuario::rutaInicio
        $ruta = $usuario->rutaInicio();
        if (!$ruta) {
            return $this->noPudo('Tu área no tiene una página en SIEPG', 'La contraseña es correcta, pero no hay qué mostrarte. Consulta con quien administra SIEPG.');
        }

        auth('usuario')->login($usuario);
        return redirect()->route($ruta);
    }

    /** Se queda en el ingreso y dice por que no pudo entrar y que hacer (x-acceso.aviso) */
    private function noPudo(string $titulo, string $texto)
    {
        session()->flash('acceso', ['titulo' => $titulo, 'texto' => $texto]);
        return redirect()->back();
    }

    public function render()
    {
        return view('livewire.modulo-administrador.auth.login');
    }
}
