<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Admitido;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Tramite\Documento;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\ProgramaDeclarado;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que Secretaría compara con el récord académico la primera vez: los datos de quien creó su cuenta con el registro corto (RegistroDeCuenta)
 * o, si ya tenía una, los del programa que agregó para pedir la constancia. Al recibir la solicitud quedan comprobados y no se repite.
 *
 * Mientras nadie la comprueba, de una cuenta nueva se puede corregir todo; y si el récord es de otra persona, se cierra. De quien ya tenía
 * sus datos en SIEPG solo se corrige el programa: lo demás es de Administración, como siempre.
 *
 * FlujoExpediente da los pasos (recibir, corregirDatos, cerrarCuenta), con su transacción, su permiso y su línea en el historial.
 */
final class CuentaNueva
{
    private ?bool $esNueva = null;

    private function __construct(
        public readonly Expediente $expediente,
        public readonly ProgramaDeclarado $declarado,
    ) {
    }

    /** Null si no hay nada que comprobar: su programa es de SIEPG, ya se comprobó o la cuenta se cerró. Usa persona y Estudios::USA. */
    public static function de(Expediente $expediente): ?self
    {
        $declarado = $expediente->id_tramite_programa_declarado !== null ? $expediente->programaDeclarado : null;

        return $declarado !== null && $declarado->comprobado_at === null && $declarado->cerrado_at === null
            ? new self($expediente, $declarado)
            : null;
    }

    /**
     * La creó con el registro corto y todavía nadie la ha dado por buena. Si no, ya tenía sus datos en SIEPG y agregó un programa. Quien
     * después postuló o fue admitido también es ya de SIEPG: su cuenta no se cierra desde aquí.
     */
    public function esNueva(): bool
    {
        return $this->esNueva ??= $this->sinComprobar();
    }

    /** @return list<string> 'programa', 'codigo': sin ellos no se puede recibir */
    public function falta(): array
    {
        return $this->expediente->estudios()->falta();
    }

    /** "su programa y su código": lo que falta, para decirlo. */
    public function loQueFalta(): string
    {
        return Texto::enumerar(array_map(fn (string $dato) => ['programa' => 'su programa', 'codigo' => 'su código'][$dato], $this->falta()));
    }

    /** Alguien de Secretaría ya cambió algo de lo que escribió. */
    public function corregida(): bool
    {
        return $this->declarado->corregido_at !== null;
    }

    /** Cambia cada vez que se corrige: así no se confirma algo distinto de lo que se tenía a la vista. */
    public function version(): string
    {
        return (string) $this->declarado->corregido_at;
    }

    /* ------------------------------------------------------------------ Para compararlos */

    /**
     * @param  bool  $respondio  acaba de corregir lo que Secretaría le observó
     * @return array{0: string, 1: string} título y texto de la alerta
     */
    public function aviso(bool $respondio): array
    {
        $corto = $this->expediente->nombreCorto();
        $falta = $this->falta();
        $nueva = $this->esNueva();
        $que = $nueva ? 'Cuenta nueva' : 'Programa que agregó';

        return match (true) {
            $falta === ['codigo'] => ["{$que}: falta su código",
                'Está en su récord. Sale en la constancia, así que hay que completarlo antes de recibir la solicitud.'],
            $falta === ['programa'] => [$nueva ? "{$que}: falta su programa" : "{$que}: no está en SIEPG",
                'Escribió uno que no está en la lista. Si ahí tiene otro nombre, complétalo; si no, Administración lo agrega en SIEPG y después recibes la solicitud.'],
            $falta !== [] => ["{$que}: faltan {$this->loQueFalta()}",
                'Salen en la constancia, así que hay que completarlos antes de recibir la solicitud. Si su programa no está en la lista, Administración lo agrega en SIEPG.'],
            $this->corregida() => [$this->completada() ? 'Sus datos ya están completos' : 'Sus datos ya están corregidos',
                'Si coinciden con su récord, y el pago y los documentos corresponden, recíbela: pasa a Coordinación Académica.'],
            $respondio => ["{$corto} corrigió lo que observaste", $nueva
                ? 'Comprueba lo que envió y, como su cuenta es nueva, compara sus datos con su récord: se hace solo esta vez.'
                : 'Comprueba lo que envió y compara el programa que agregó con su récord: se hace solo esta vez.'],
            $nueva => ["{$que}: comprueba sus datos",
                "{$corto} la creó ".self::dia($this->declarado->created_at).'. Además del pago y los documentos, compara sus datos con su récord: se hace solo esta vez.'],
            default => ["{$que}: compruébalo",
                "{$corto} lo agregó para pedir esta constancia. Además del pago y los documentos, compáralo con su récord: se hace solo esta vez."],
        };
    }

    /** Lo que encabeza sus datos. */
    public function encabezado(): string
    {
        return match (true) {
            $this->esNueva() => $this->corregida() ? 'Los datos de su cuenta' : 'Lo que escribió al registrarse',
            default => $this->corregida() ? 'Los datos del programa' : 'Lo que agregó',
        };
    }

    /**
     * Sus datos, uno por línea, con lo que Secretaría tiene que saber de cada uno.
     *
     * @return list<array{que: string, dato: ?string, notas: list<string>}> dato: null si falta
     */
    public function filas(Usuario $usuario): array
    {
        $persona = $this->expediente->persona;
        $estudios = $this->expediente->estudios();
        $escribio = $this->escribio();
        $ahora = $this->datos();
        $notas = fn (?string ...$notas) => array_values(array_filter($notas, 'filled'));
        $codigo = ListaDeCodigos::comprobacion($estudios->codigo(), $persona);
        $codigoCambio = $this->cambio($usuario, $escribio['codigo'], $ahora['codigo']);

        return [
            ['que' => 'Nombre', 'dato' => $this->expediente->nombreEstudiante(), 'notas' => $this->esNueva()
                ? $notas($this->cambio($usuario, self::nombreCompleto($escribio), self::nombreCompleto($ahora)))
                : ['El que tiene en SIEPG']],
            ['que' => 'Código', 'dato' => $estudios->codigo(), 'notas' => $notas(
                $codigoCambio,
                // Una vez corregido basta decir que se corrigió, salvo que el nuevo sea de otra persona
                $codigoCambio === null || str_starts_with($codigo, 'Ojo') ? $codigo : null,
            )],
            ['que' => 'Programa', 'dato' => $estudios->programa ? $estudios->nombre() : null, 'notas' => $notas($estudios->programa
                ? $this->cambio($usuario, $escribio['programa_nombre'], $ahora['programa_nombre'])
                : "Escribió «{$ahora['programa_nombre']}», que no está en la lista de SIEPG")],
            ['que' => 'Ingresó en', 'dato' => self::ingreso($ahora['ingreso']), 'notas' => $notas(
                $this->cambio($usuario, self::ingreso($escribio['ingreso']), self::ingreso($ahora['ingreso'])))],
            ...($this->esNueva() ? [['que' => Identidad::tipo($persona), 'dato' => Identidad::numero($persona), 'notas' => $notas(
                $this->cambio($usuario, $escribio['numero'], $ahora['numero']),
                $this->adjunto('dni') ? 'Compáralo con el que adjuntó' : 'No está en el récord: se lo pides al entregar',
            )]] : []),
        ];
    }

    /** El documento vigente de un requisito de esta solicitud, para abrirlo al lado de sus datos. Null si la constancia no lo pide. */
    public function adjunto(string $requisito): ?Documento
    {
        return $this->expediente->documentos->first(fn (Documento $documento) => $documento->vigente && $documento->requisito?->codigo === $requisito);
    }

    /* ------------------------------------------------------------------ Para corregirlos */

    /**
     * Lo que tiene ahora, en la forma en que se escribe en el formulario.
     *
     * @return array{paterno: string, materno: string, nombres: string, numero: string, programa: string, programa_nombre: string, ingreso: string, codigo: string}
     */
    public function datos(): array
    {
        $persona = $this->expediente->persona;

        return [
            'paterno' => Texto::titulo($persona->apellido_paterno),
            'materno' => Texto::titulo($persona->apellido_materno),
            'nombres' => Texto::titulo($persona->nombre),
            'numero' => Identidad::numero($persona),
            'programa' => (string) ProgramasDeLaEscuela::enLaLista($this->declarado->id_programa),
            'programa_nombre' => $this->expediente->estudios()->nombre(),
            'ingreso' => $this->declarado->anio ? (string) $this->declarado->anio : ProgramasDeLaEscuela::ANTES,
            'codigo' => (string) $this->declarado->codigo,
        ];
    }

    /** Lo que escribió la persona, aunque después se haya corregido: con las mismas claves que datos(). */
    public function escribio(): array
    {
        return ($this->declarado->declarado ?? []) + $this->datos();
    }

    /**
     * Lo que se escribe distinto y es lo mismo: espacios de más, un código en minúsculas. Deja solo lo que se puede corregir.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    public function ordenar(array $datos): array
    {
        $deSuCuenta = $this->esNueva() ? ['paterno', 'materno', 'nombres', 'numero'] : [];
        $ordenados = [];

        foreach ([...$deSuCuenta, 'programa', 'ingreso', 'codigo'] as $campo) {
            $dato = Str::squish(is_scalar($datos[$campo] ?? null) ? (string) $datos[$campo] : '');
            $ordenados[$campo] = match ($campo) {
                'numero' => (string) preg_replace('/[\s.\-]+/u', '', $dato),
                'codigo' => mb_strtoupper((string) preg_replace('/\s+/u', '', $dato)),
                default => $dato,
            };
        }

        return $ordenados;
    }

    /**
     * Qué tiene mal cada dato ya ordenado, para decirlo en su campo.
     *
     * @return array<string, string>
     */
    public function problemas(array $datos): array
    {
        $nombre = fn (string $dato, ?string $falta) => match (true) {
            $dato === '' => $falta,
            ! preg_match(Identidad::LETRAS, $dato) => 'Solo lleva letras.',
            mb_strlen($dato) > 100 => 'Es demasiado largo.',
            default => null,
        };
        $deSuCuenta = ! $this->esNueva() ? [] : [
            'paterno' => $nombre($datos['paterno'], 'Escríbelo como está en el récord.'),
            'materno' => $nombre($datos['materno'], null),   // hay quien tiene uno solo
            'nombres' => $nombre($datos['nombres'], 'Escríbelos como están en el récord.'),
            'numero' => $datos['numero'] === '' ? 'Escríbelo.' : (Identidad::problema((int) $this->expediente->persona->id_tipo_documento, $datos['numero'])
                ?? (Persona::query()->where('numero_documento', $datos['numero'])->where('id_persona', '!=', $this->expediente->id_persona)->exists()
                    ? 'Ya es el de otra persona en SIEPG.' : null)),
        ];

        return array_filter($deSuCuenta + [
            'programa' => isset(ProgramasDeLaEscuela::nombres()[$datos['programa']]) ? null : 'Elígelo de la lista. Si no está, Administración lo agrega en SIEPG.',
            'ingreso' => isset(ProgramasDeLaEscuela::ingresos()[$datos['ingreso']]) ? null : 'Elígelo de la lista.',
            'codigo' => match (true) {
                $datos['codigo'] === '' => 'Escríbelo: sale en la constancia y está en su récord.',
                ! preg_match(ListaDeCodigos::FORMATO, $datos['codigo']) => 'Son 6 números y letras o más, sin espacios.',
                default => null,
            },
        ]);
    }

    /**
     * Deja sus datos como están en el récord. Lo que escribió la persona se guarda la primera vez que se le cambia algo.
     *
     * @return array{que: string, tus: string}|null  lo que cambió, dicho para la oficina y para el estudiante; null si no cambió nada
     */
    public function corregir(array $datos, Usuario $usuario): ?array
    {
        $datos = $this->ordenar($datos);

        foreach ($this->problemas($datos) as $campo => $problema) {
            throw new TramiteException($problema, $campo);
        }

        $antes = $this->datos();
        $escribio = $this->escribio();
        $cambios = array_filter($datos, fn (string $dato, string $campo) => $dato !== $antes[$campo], ARRAY_FILTER_USE_BOTH);

        if ($cambios === []) {
            return null;
        }

        $persona = $this->expediente->persona;

        if (array_intersect_key($cambios, ['paterno' => 1, 'materno' => 1, 'nombres' => 1]) !== []) {
            [$paterno, $materno, $nombres] = array_map('mb_strtoupper', [$datos['paterno'], $datos['materno'], $datos['nombres']]);
            $persona->fill([
                'apellido_paterno' => $paterno,
                'apellido_materno' => $materno,
                'nombre' => $nombres,
                'nombre_completo' => Str::squish("{$paterno} {$materno} {$nombres}"),
            ]);
        }

        if (isset($cambios['numero'])) {
            // SIEPG busca los pagos de cada uno por su número: los que registró con el que estaba mal siguen siendo suyos
            Pago::query()->where('id_persona', $persona->id_persona)->where('pago_documento', $antes['numero'])->update(['pago_documento' => $datos['numero']]);
            $persona->numero_documento = $datos['numero'];
        }

        $persona->save();
        $this->declarado->fill(['declarado' => $escribio, 'corregido_at' => now(), 'corregido_por' => $usuario->id_usuario]);

        if (isset($cambios['programa']) || isset($cambios['ingreso'])) {
            $anio = ProgramasDeLaEscuela::anio($datos['ingreso']);
            $this->declarado->fill([
                'id_programa' => ProgramasDeLaEscuela::elegido($datos['programa'], $anio)?->id_programa,
                'programa_escrito' => null,
                'anio' => $anio,
            ]);
        }

        $this->reservarCodigo($datos['codigo'], $persona);
        $this->declarado->save();
        $this->expediente->setRelation('programaDeclarado', $this->declarado->load('programa'));

        return $this->contar(array_keys($cambios), $antes);
    }

    /* ------------------------------------------------------------------ Para cerrarla */

    /** Con qué ingresa. */
    public function usuario(): ?string
    {
        return UsuarioEstudiante::query()->where('id_persona', $this->expediente->id_persona)->value('usuario_estudiante');
    }

    /**
     * Las que se anulan con la cuenta: casi siempre, solo la que se está mirando.
     *
     * @return Collection<int, Expediente>
     */
    public function solicitudes(): Collection
    {
        return Expediente::query()
            ->where('id_persona', $this->expediente->id_persona)
            ->enEstado(EstadoExpediente::abiertos())
            ->orderBy('id_tramite_expediente')
            ->get()
            ->toBase();
    }

    /**
     * Ya no puede ingresar con ella; y su documento y sus códigos quedan libres para quien le corresponden. La ficha no se borra: la usan
     * su pago y sus solicitudes anuladas.
     */
    public function cerrar(Usuario $usuario, string $motivo): void
    {
        $persona = $this->expediente->persona;

        ProgramaDeclarado::query()->where('id_persona', $persona->id_persona)->vigentes()->get()->each(function (ProgramaDeclarado $programa) use ($usuario, $motivo) {
            ListaDeCodigos::liberar($programa->id_codigo_estudiante);
            $programa->update(['cerrado_at' => now(), 'cerrado_por' => $usuario->id_usuario, 'motivo_cierre' => $motivo]);
        });
        UsuarioEstudiante::query()->where('id_persona', $persona->id_persona)->get()->each(function (UsuarioEstudiante $cuenta) {
            $cuenta->update(['usuario_estudiante_estado' => 0]);
            $cuenta->delete();
        });
        $persona->update(['numero_documento' => Identidad::libre(Identidad::numero($persona), now())]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function sinComprobar(): bool
    {
        $idPersona = $this->expediente->id_persona;
        $programas = ProgramaDeclarado::query()->where('id_persona', $idPersona)->get();

        return $programas->contains('cuenta_nueva', true)
            && $programas->every(fn (ProgramaDeclarado $programa) => $programa->comprobado_at === null)
            && Admitido::query()->where('id_persona', $idPersona)->doesntExist()
            && Inscripcion::query()->where('id_persona', $idPersona)->doesntExist();
    }

    /** Al corregirlos, algo de lo que faltaba ya está. */
    private function completada(): bool
    {
        $escribio = $this->escribio();

        return $escribio['codigo'] === '' || $escribio['programa'] === '';
    }

    /** "Corregido hoy · escribió «Nunez»" o "Lo completaste hoy". Null si sigue como lo escribió. */
    private function cambio(Usuario $usuario, string $escribio, string $ahora): ?string
    {
        if (! $this->corregida() || $escribio === $ahora) {
            return null;
        }

        $dia = self::dia($this->declarado->corregido_at);

        return match (true) {
            $escribio !== '' => "Corregido {$dia} · escribió «{$escribio}»",
            (int) $this->declarado->corregido_por === (int) $usuario->id_usuario => "Lo completaste {$dia}",
            default => "Se completó {$dia}",
        };
    }

    /** El código nuevo se marca como usado si es suyo en la lista; el que tenía queda libre. */
    private function reservarCodigo(string $codigo, Persona $persona): void
    {
        if ($codigo !== (string) $this->declarado->codigo) {
            ListaDeCodigos::liberar($this->declarado->id_codigo_estudiante);
            $this->declarado->fill(['codigo' => $codigo, 'id_codigo_estudiante' => null]);
        }

        // También si el código estaba bien y lo que no coincidía con la lista era su nombre
        if ($this->declarado->id_codigo_estudiante === null) {
            $suyo = ListaDeCodigos::suyo($codigo, (string) $persona->apellido_paterno, (string) $persona->apellido_materno, (string) $persona->nombre);
            ListaDeCodigos::usar($suyo?->getKey());
            $this->declarado->id_codigo_estudiante = $suyo?->getKey();
        }
    }

    /**
     * Para el historial: "el apellido materno decía «Nunez» y faltaba el código" y "corrigió tu apellido materno y completó tu código".
     *
     * @param  list<string>  $campos
     * @return array{que: string, tus: string}
     */
    private function contar(array $campos, array $antes): array
    {
        $nombres = [
            'paterno' => 'apellido paterno', 'materno' => 'apellido materno', 'nombres' => 'nombre', 'numero' => Identidad::nombre($this->expediente->persona),
            'programa' => 'programa', 'ingreso' => 'año de ingreso', 'codigo' => 'código',
        ];
        $que = $corrigio = $completo = [];

        foreach ($campos as $campo) {
            $tenia = match ($campo) {
                'programa' => $antes['programa_nombre'],
                'ingreso' => self::ingreso($antes['ingreso']),
                default => $antes[$campo],
            };
            $que[] = $tenia === '' ? "faltaba el {$nombres[$campo]}" : "el {$nombres[$campo]} decía «{$tenia}»";
            $tenia === '' ? $completo[] = "tu {$nombres[$campo]}" : $corrigio[] = "tu {$nombres[$campo]}";
        }

        $partes = array_filter([
            $corrigio !== [] ? 'corrigió '.Texto::enumerar($corrigio) : '',
            $completo !== [] ? 'completó '.Texto::enumerar($completo) : '',
        ]);

        return ['que' => Texto::enumerar($que), 'tus' => implode(count($corrigio) > 1 ? ', y ' : ' y ', $partes)];
    }

    /** @param  array{paterno: string, materno: string, nombres: string}  $datos */
    private static function nombreCompleto(array $datos): string
    {
        return Str::squish("{$datos['nombres']} {$datos['paterno']} {$datos['materno']}");
    }

    /** "2014" o "Antes de 2010". */
    private static function ingreso(string $elegido): string
    {
        return ProgramasDeLaEscuela::ingresos()[$elegido] ?? $elegido;
    }

    /** "hoy", "ayer" o "el 23/12". */
    private static function dia(CarbonInterface $fecha): string
    {
        return match (true) {
            $fecha->isToday() => 'hoy',
            $fecha->isYesterday() => 'ayer',
            default => 'el '.$fecha->format($fecha->isCurrentYear() ? 'd/m' : 'd/m/Y'),
        };
    }
}
