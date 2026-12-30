<?php

namespace App\Http\Livewire\Tramite\Cuenta;

use App\Exceptions\Tramite\TramiteException;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * El último paso del registro: escribe el código que le llegó a su correo, y con eso se crea la cuenta e ingresa. Si no le llega, pide otro
 * o corrige el correo. El registro sale de su sesión: la dirección de la página no dice de quién es.
 */
class Confirmar extends Component
{
    public string $codigo = '';

    /** La dirección corregida. */
    public string $correo = '';

    public bool $corrige = false;

    /** Quiso ingresar sin haber confirmado su correo. */
    public bool $vuelve = false;

    /** @var array{tono: string, texto: string}|null cómo fue el último envío */
    public ?array $envio = null;

    public function mount(): void
    {
        $this->vuelve = (bool) session('registro-sin-confirmar');
        $this->envio = session('registro-envio');
    }

    public function confirmar(RegistroDeCuenta $registro)
    {
        $this->resetErrorBag();
        $this->envio = null;

        if (! $enCurso = RegistroDeCuenta::enCurso()) {
            return redirect()->route('tramite.cuenta.nueva');
        }

        $cuantos = strlen((string) preg_replace('/\D/', '', $this->codigo));

        if ($cuantos !== 6) {
            $this->addError('codigo', $cuantos === 0 ? 'Escribe el código que te enviamos.' : 'Son 6 números. Cópialo tal como está en el correo.');

            return;
        }

        try {
            $cuenta = $registro->confirmar($enCurso, $this->codigo);
        } catch (TramiteException $e) {
            // Mientras confirmaba, alguien creó una cuenta con su número o con su correo
            if ($e->campo === 'numero') {
                RegistroDeCuenta::olvidar();

                return redirect()->route('tramite.cuenta.nueva')->with('registro-ya-tiene', $enCurso->numero_documento);
            }

            $this->corrige = $e->campo === 'correo';
            $this->correo = $this->corrige ? $enCurso->correo : '';
            $this->addError($e->campo ?? 'codigo', $e->getMessage());

            return;
        }

        RegistroDeCuenta::olvidar();
        auth('plataforma')->login($cuenta);
        session()->flash('tramite-bienvenida', $cuenta->usuario_estudiante);

        return redirect()->route('tramite.estudiante.inicio');
    }

    public function otraVez(RegistroDeCuenta $registro)
    {
        $this->resetErrorBag();
        $this->codigo = '';

        return $this->enviar(fn ($enCurso) => $registro->enviarCodigo($enCurso));
    }

    /** «Corregir mi correo» y «Volver». */
    public function corregir(bool $corrige): void
    {
        $this->resetErrorBag();
        $this->envio = null;
        $this->corrige = $corrige;
        $this->correo = $corrige ? (string) RegistroDeCuenta::enCurso()?->correo : '';
        $this->dispatchBrowserEvent('registro-pagina');
    }

    public function guardarCorreo(RegistroDeCuenta $registro)
    {
        $this->resetErrorBag();
        $this->correo = mb_strtolower(trim($this->correo));

        if (filter_var($this->correo, FILTER_VALIDATE_EMAIL) === false || strlen($this->correo) > 150) {
            $this->addError('correo', 'Escríbelo completo, como nombre@correo.com.');

            return;
        }

        if (RegistroDeCuenta::correoUsado($this->correo)) {
            $this->addError('correo', Crear::CORREO_USADO);

            return;
        }

        return $this->enviar(function ($enCurso) use ($registro) {
            $registro->corregirCorreo($enCurso, $this->correo);
            $this->corrige = false;
            $this->vuelve = false;
            $this->codigo = '';
            $this->dispatchBrowserEvent('registro-pagina');
        });
    }

    public function render(): View
    {
        return view('tramite.livewire.cuenta.confirmar', ['destino' => (string) RegistroDeCuenta::enCurso()?->correo]);
    }

    private function enviar(callable $envia)
    {
        if (! $enCurso = RegistroDeCuenta::enCurso()) {
            return redirect()->route('tramite.cuenta.nueva');
        }

        try {
            $envia($enCurso);
            $this->envio = ['tono' => 'exito', 'texto' => 'Te enviamos otro código. Si no lo ves, mira en correo no deseado.'];
        } catch (TramiteException $e) {
            $this->envio = ['tono' => 'peligro', 'texto' => $e->getMessage()];
        }
    }
}
