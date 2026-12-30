<?php

namespace App\Http\Livewire\ModuloPlataforma\Auth;

use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Contacto;
use App\Services\Tramite\EnLaPlataforma;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

class Login extends Component
{
    public $usuario = ''; // este es el nombre del campo en el formulario
    public $password = ''; // este es el nombre del campo en el formulario

    // nombres de los campos en los mensajes de validacion (el usuario es el correo con el que se registro)
    private const CAMPOS = ['usuario' => 'correo electrónico', 'password' => 'contraseña'];

    // si acaba de cambiar su contraseña, llega con su correo puesto
    public function mount()
    {
        $this->usuario = (string) session('acceso-correo', '');
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName, [
            'usuario' => 'required',
            'password' => 'required',
        ], [], self::CAMPOS);
    }

    public function ingresar_plataforma()
    {
        // validamos los campos del formulario
        $this->validate([
            'usuario' => 'required',
            'password' => 'required',
        ], [], self::CAMPOS);

        // simulamos un retraso en la autenticacion
        sleep(3);

        // aqui buscamos el usuario en la base de datos
        $usuario = UsuarioEstudiante::where('usuario_estudiante', $this->usuario)->first();

        // verificamos si no existe el usuario o si sus credenciales son incorrectas
        if (!$usuario || !Hash::check($this->password, $usuario->usuario_estudiante_password)) {
            return $this->no_pudo_ingresar();
        }

        auth('plataforma')->login($usuario); // autenticamos al usuario en la plataforma
        // redireccionamos al usuario a la pagina de inicio de la plataforma o, si venia del boton de un correo del tramite, a su tramite.
        // quien creo su cuenta solo para sus tramites empieza en ellos
        return redirect()->to(session()->pull(AccesoEstudiante::DESTINO, EnLaPlataforma::inicio($usuario)));
    }

    // la cuenta que creo para sus tramites puede estar sin confirmar o cerrada: solo se le dice a quien escribe bien su contraseña
    private function no_pudo_ingresar()
    {
        $registro = RegistroDeCuenta::sinConfirmar(mb_strtolower(trim($this->usuario)), $this->password);
        if ($registro) {
            RegistroDeCuenta::recordar($registro);
            session()->flash('registro-sin-confirmar', true);
            // si se le envio uno hace un momento, ese sigue sirviendo
            if (!$registro->enviado_at?->gt(now()->subMinute())) {
                try {
                    app(RegistroDeCuenta::class)->enviarCodigo($registro);
                } catch (TramiteException $e) {
                    session()->flash('registro-envio', ['tono' => 'peligro', 'texto' => $e->getMessage()]);
                }
            }
            return redirect()->route('tramite.cuenta.confirmar');
        }

        $cerrada = UsuarioEstudiante::onlyTrashed()->where('usuario_estudiante', $this->usuario)->where('usuario_estudiante_estado', 0)->latest('id_usuario_estudiante')->first();
        session()->flash('acceso', $cerrada && Hash::check($this->password, $cerrada->usuario_estudiante_password)
            ? ['titulo' => 'Esta cuenta se cerró', 'texto' => 'El motivo te llegó por correo. ¿Es un error? Escribe a ' . Contacto::MESA_DE_PARTES . '.']
            : ['titulo' => 'El correo o la contraseña no son correctos', 'texto' => 'Revisa que la contraseña esté escrita tal cual, con sus mayúsculas.']);
        return redirect()->back();
    }

    public function render()
    {
        return view('livewire.modulo-plataforma.auth.login');
    }
}
