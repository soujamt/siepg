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

        // realizamos la consulta a la base de datos para verificar si el usuario existe
        $usuario = Usuario::where('usuario_correo',$this->email)->first();

        if(!$usuario)
        {
            // si no existe el usuario retornamos un mensaje de error
            session()->flash('message', 'El correo o la contraseña no son correctos.');
            return redirect()->back();
        }
        else
        {
            if($usuario->usuario_estado == 0)
            {
                // si el usuario esta inactivo retornamos un mensaje de error
                session()->flash('message', 'Usuario inactivo');
                return redirect()->back();
            }
            else
            {
                // si el usuario esta activo verificamos la contraseña
                if(Hash::check($this->password, $usuario->usuario_password))
                {
                    // si la contraseña es correcta verificamos si el usuario tiene asiganado un trabajador
                    if(!$usuario->id_trabajador_tipo_trabajador)
                    {
                        // si el usuario logueado no tiene un trabajador asignado mostrar un mensaje de error
                        session()->flash('message', 'Usuario no asignado');
                        return redirect()->back();
                    }

                    // cada tipo de trabajador (y cada area de los administrativos) tiene su vista: Usuario::rutaInicio
                    $ruta = $usuario->rutaInicio();
                    if(!$ruta)
                    {
                        // si es de otra area sin vista mostrar un mensaje de error
                        session()->flash('message', 'Usuario administrativo sin vista');
                        return redirect()->back();
                    }

                    auth('usuario')->login($usuario);
                    return redirect()->route($ruta);
                }
                else
                {
                    // si la contraseña es incorrecta retornamos un mensaje de error
                    session()->flash('message', 'El correo o la contraseña no son correctos.');
                    return redirect()->back();
                }
            }
        }

    }

    public function render()
    {
        return view('livewire.modulo-administrador.auth.login');
    }
}
