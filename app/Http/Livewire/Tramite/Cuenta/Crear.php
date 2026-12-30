<?php

namespace App\Http\Livewire\Tramite\Cuenta;

use App\Exceptions\Tramite\TramiteException;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\ListaDeCodigos;
use App\Services\Tramite\ProgramasDeLaEscuela;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * El registro corto, en tres pasos: 1) sus datos, como en su documento; 2) qué estudió; 3) cómo se le avisa y con qué contraseña ingresa.
 * Después confirma su correo (Confirmar) y recién entonces existe la cuenta.
 *
 * Solo pregunta lo que lleva la constancia. Si su número ya tiene una cuenta, no sigue: se le dice cómo ingresar. Al final se revisa todo
 * otra vez, desde el primer paso.
 */
class Crear extends Component
{
    /** Lo que vale «No sé cuál es» cuando hay más de un código a su nombre. */
    public const NO_SE = 'no-se';

    public const CORREO_USADO = 'Este correo ya tiene una cuenta.';

    public int $paso = 1;

    /** Su documento: Identidad::DNI o Identidad::CARNE. */
    public int $documento = Identidad::DNI;

    public string $numero = '';

    public string $paterno = '';

    public string $materno = '';

    public bool $unApellido = false;

    public string $nombres = '';

    /** genero de SIEPG: "1" masculino, "2" femenino. */
    public string $sexo = '';

    /** ProgramasDeLaEscuela::nombres(); si no está en la lista, lo escribe. */
    public string $programa = '';

    public bool $fueraDeLista = false;

    public string $escrito = '';

    public string $ingreso = '';

    /** El código que escribe, si no hay ninguno a su nombre o no es el suyo. */
    public string $codigo = '';

    public bool $noEsMio = false;

    /** El que elige, si hay más de uno; o NO_SE. */
    public string $elegido = '';

    public string $correo = '';

    public string $celular = '';

    public string $clave = '';

    /** @var array{documento: string, correo: string|null, ingresa: bool}|null su número ya está en SIEPG */
    public ?array $yaTiene = null;

    /** Por qué no pudo seguir, cuando no es por lo que escribió. */
    public string $aviso = '';

    private ?Collection $aSuNombre = null;

    public function mount(): void
    {
        // Confirmó su correo, pero ya había una cuenta con su número
        if ($numero = session('registro-ya-tiene')) {
            $this->numero = $numero;
            $this->mirarSiYaTiene();
        }
    }

    public function continuar(): void
    {
        if (! $this->bien($this->paso) || ($this->paso === 1 && $this->mirarSiYaTiene())) {
            return;
        }

        $this->irA(min(3, $this->paso + 1));
    }

    public function atras(): void
    {
        $this->irA(max(1, $this->paso - 1));
    }

    public function crear(RegistroDeCuenta $registro)
    {
        foreach ([1, 2, 3] as $paso) {
            if (! $this->bien($paso)) {
                return $this->paso === $paso ? null : $this->irA($paso, false);
            }
        }

        if ($this->mirarSiYaTiene()) {
            return;
        }

        $codigo = $this->suCodigo();

        try {
            $nuevo = $registro->empezar([
                'id_tipo_documento' => $this->documento,
                'numero_documento' => $this->numero,
                'apellido_paterno' => $this->paterno,
                'apellido_materno' => $this->unApellido ? '' : $this->materno,
                'nombres' => $this->nombres,
                'id_genero' => (int) $this->sexo,
                'id_programa' => $this->fueraDeLista ? null : ProgramasDeLaEscuela::elegido($this->programa, ProgramasDeLaEscuela::anio($this->ingreso))?->id_programa,
                'programa_escrito' => $this->fueraDeLista ? $this->escrito : null,
                'anio' => ProgramasDeLaEscuela::anio($this->ingreso),
                'codigo' => $codigo,
                'id_codigo_estudiante' => $this->aSuNombre()->firstWhere('codigo_estudiante', $codigo)?->getKey(),
                'correo' => $this->correo,
                'celular' => $this->celular,
                'clave' => $this->clave,
            ]);
        } catch (TramiteException $e) {
            $this->aviso = $e->getMessage();

            return;
        }

        RegistroDeCuenta::recordar($nuevo);

        return redirect()->route('tramite.cuenta.confirmar');
    }

    /* ------------------------------------------------------------------ Lo que cambia el formulario */

    public function conDocumento(int $documento): void
    {
        $this->documento = $documento === Identidad::CARNE ? Identidad::CARNE : Identidad::DNI;
        $this->resetErrorBag('numero');
    }

    public function soloUnApellido(): void
    {
        $this->unApellido = true;
        $this->resetErrorBag('materno');
    }

    public function noEsElMio(): void
    {
        $this->noEsMio = true;
        $this->enfocar('codigo');
    }

    /** «No encuentro mi programa» y «Volver a la lista». */
    public function escribirPrograma(bool $escribe): void
    {
        $this->fueraDeLista = $escribe;
        $this->resetErrorBag(['programa', 'escrito']);
        $this->enfocar('programa');
    }

    /** Se equivocó de número y encontró la cuenta de otra persona. */
    public function corregirNumero(): void
    {
        $this->yaTiene = null;
        $this->irA(1, false);
        $this->enfocar('numero');
    }

    public function render(): View
    {
        return view('tramite.livewire.cuenta.crear', [
            'carne' => $this->documento === Identidad::CARNE,
            'codigos' => $this->paso === 2 ? $this->aSuNombre() : collect(),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** Revisa un paso y marca lo que esté mal en su campo. */
    private function bien(int $paso): bool
    {
        $this->resetErrorBag();
        $this->aviso = '';
        $this->ordenar();
        $problemas = array_filter(match ($paso) {
            1 => $this->malEnSusDatos(),
            2 => $this->malEnSuPrograma(),
            default => $this->malEnSuCuenta(),
        });

        foreach ($problemas as $campo => $problema) {
            $this->addError($campo, $problema);
        }

        return $problemas === [];
    }

    /** Lo que se escribe distinto y es lo mismo: espacios de más, un celular separado, un correo con mayúsculas. */
    private function ordenar(): void
    {
        foreach (['paterno', 'materno', 'nombres', 'escrito'] as $campo) {
            $this->{$campo} = Str::squish($this->{$campo});
        }

        $this->documento = $this->documento === Identidad::CARNE ? Identidad::CARNE : Identidad::DNI;
        $this->numero = (string) preg_replace('/[\s.\-]+/u', '', $this->numero);
        $this->codigo = mb_strtoupper((string) preg_replace('/\s+/u', '', $this->codigo));
        $this->correo = mb_strtolower(trim($this->correo));
        $this->celular = (string) preg_replace('/^\+?51(?=9\d{8}$)|[\s.\-]+/u', '', (string) preg_replace('/[\s.\-]+/u', '', $this->celular));
    }

    /** @return array<string, string|null> */
    private function malEnSusDatos(): array
    {
        $nombre = fn (string $dato, string $falta) => match (true) {
            $dato === '' => $falta,
            ! preg_match(Identidad::LETRAS, $dato) => 'Solo lleva letras.',
            mb_strlen($dato) > 100 => 'Es demasiado largo.',
            default => null,
        };

        return [
            'numero' => Identidad::problema($this->documento, $this->numero),
            'paterno' => $nombre($this->paterno, 'Escríbelo.'),
            'materno' => $this->unApellido ? null : $nombre($this->materno, 'Escríbelo.'),
            'nombres' => $nombre($this->nombres, 'Escríbelos.'),
            'sexo' => in_array($this->sexo, ['1', '2'], true) ? null : 'Elige una de las dos.',
        ];
    }

    /** @return array<string, string|null> */
    private function malEnSuPrograma(): array
    {
        $elige = $this->aSuNombre()->count() > 1;
        $escribe = $this->aSuNombre()->isEmpty() || ($this->noEsMio && ! $elige);

        return [
            'programa' => ! $this->fueraDeLista && ! isset(ProgramasDeLaEscuela::nombres()[$this->programa]) ? 'Elígelo de la lista.' : null,
            'escrito' => match (true) {
                ! $this->fueraDeLista => null,
                $this->escrito === '' => 'Escríbelo.',
                mb_strlen($this->escrito) > 200 => 'Es demasiado largo.',
                default => null,
            },
            'ingreso' => isset(ProgramasDeLaEscuela::ingresos()[$this->ingreso]) ? null : 'Elígelo de la lista.',
            'elegido' => $elige && $this->elegido !== self::NO_SE && ! $this->aSuNombre()->contains('codigo_estudiante', $this->elegido) ? 'Elige uno, o «No sé cuál es».' : null,
            'codigo' => $escribe && $this->codigo !== '' && ! preg_match(ListaDeCodigos::FORMATO, $this->codigo) ? ListaDeCodigos::MAL_ESCRITO : null,
        ];
    }

    /** @return array<string, string|null> */
    private function malEnSuCuenta(): array
    {
        $celular = strlen($this->celular);

        return [
            'correo' => match (true) {
                $this->correo === '' => 'Escríbelo: ahí te llega el código para ingresar.',
                filter_var($this->correo, FILTER_VALIDATE_EMAIL) === false || strlen($this->correo) > 150 => 'Escríbelo completo, como nombre@correo.com.',
                RegistroDeCuenta::correoUsado($this->correo) => self::CORREO_USADO,
                default => null,
            },
            'celular' => match (true) {
                $this->celular === '' => 'Escríbelo.',
                ! ctype_digit($this->celular) => 'Solo lleva números.',
                $celular === 8 => 'Le falta un número: el celular tiene 9.',
                $celular === 10 => 'Le sobra un número: el celular tiene 9.',
                $celular !== 9 => 'Son 9 números, como 900 000 010.',
                default => null,
            },
            'clave' => self::problemaDeClave($this->clave) ?? ($this->clave === $this->numero ? 'Elige una que no sea tu número de documento.' : null),
        ];
    }

    /** Qué tiene mal una contraseña recién elegida, aquí y al recuperarla. */
    public static function problemaDeClave(string $clave): ?string
    {
        [$minimo, $maximo] = RegistroDeCuenta::CLAVE;
        $faltan = $minimo - mb_strlen($clave);

        return match (true) {
            $clave === '' => 'Elige una contraseña.',
            $faltan > 0 => ($faltan === 1 ? 'Le falta 1 carácter' : "Le faltan {$faltan} caracteres").": son {$minimo} o más.",
            strlen($clave) > $maximo => 'Es demasiado larga: usa una más corta.',
            default => null,
        };
    }

    /** Si su número ya está en SIEPG, se le dice cómo ingresar en lugar de seguir. */
    private function mirarSiYaTiene(): bool
    {
        // Para que nadie averigüe probando un número tras otro quién tiene cuenta
        $lugar = 'tramite-cuenta:'.request()->ip();

        if (RateLimiter::tooManyAttempts($lugar, 40)) {
            $this->aviso = 'Hubo muchos intentos seguidos desde este lugar. Espera unos minutos y continúa: lo que escribiste sigue aquí.';

            return true;
        }

        RateLimiter::hit($lugar, 600);
        $persona = RegistroDeCuenta::conNumero($this->numero);

        if ($persona === null) {
            return false;
        }

        $correo = RegistroDeCuenta::correoOculto($persona);
        $this->yaTiene = ['documento' => Identidad::de($persona), 'correo' => $correo, 'ingresa' => $correo !== null];
        $this->clave = '';
        $this->irA(1, false);

        return true;
    }

    /** @return Collection<int, \App\Models\CodigoEstudiante> los de la lista de la Escuela que están a su nombre */
    private function aSuNombre(): Collection
    {
        return $this->aSuNombre ??= ListaDeCodigos::deNombre($this->paterno, $this->unApellido ? '' : $this->materno, $this->nombres);
    }

    /** El que se encontró, el que eligió o el que escribió. Null si no lo sabe: lo completa Secretaría. */
    private function suCodigo(): ?string
    {
        return match (true) {
            $this->aSuNombre()->count() > 1 => $this->elegido === self::NO_SE ? null : $this->elegido,
            $this->aSuNombre()->count() === 1 && ! $this->noEsMio => $this->aSuNombre()->first()->codigo_estudiante,
            default => $this->codigo ?: null,
        };
    }

    private function irA(int $paso, bool $limpia = true): void
    {
        $this->paso = $paso;

        if ($limpia) {
            $this->resetErrorBag();
            $this->aviso = '';
        }

        $this->dispatchBrowserEvent('registro-pagina');
    }

    private function enfocar(string $id): void
    {
        $this->dispatchBrowserEvent('registro-enfocar', ['id' => $id]);
    }
}
