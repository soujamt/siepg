<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Models\Tramite\Area;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\Equipo;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Agregar a una persona a un área del trámite, en tres preguntas: a qué área, quién (un usuario activo de SIEPG con trabajador
 * asignado: entra al módulo con su mismo correo y contraseña) y qué hace, con su cargo y si es responsable. Al lado, lo que podrá
 * hacer. Solo Administración (gate tramite.administrar). Al terminar vuelve a Personal por área (Areas), donde se edita o se quita.
 */
class AgregarPersona extends Component
{
    use AuthorizesRequests;

    /** Cuántas personas muestra la búsqueda, y desde cuántas letras busca. */
    private const RESULTADOS = 8;

    private const MINIMO = 2;

    /** Lo que podrá hacer quien se agregue a cada área: lo que permiten las políticas del módulo (ExpedientePolicy y los gates). */
    private const PODRA = [
        Area::SECRETARIA => [
            'Recibir las solicitudes y enviarlas a la revisión académica',
            'Generar las constancias y registrar su firma y entrega',
            'Ver todos los expedientes y anularlos',
            'Ver las constancias emitidas y los reportes',
        ],
        Area::ADMINISTRACION => [
            'Configurar los tipos de constancia',
            'Agregar y quitar personal de las áreas',
            'Cargar y cambiar las firmas de los responsables',
            'Ver los expedientes, las constancias emitidas y los reportes',
        ],
        Area::COORDINACION => [
            'Hacer la revisión académica: aprobar u observar',
            'Hacer el informe para Dirección, después de la revisión de pagos',
            'Ver los expedientes que pasan por su área',
        ],
        Area::CONTABILIDAD => [
            'Revisar los pagos: sin deuda, o con deuda y cuánto debe',
            'Dar por pagada la deuda cuando el pago esté validado',
            'Ver los expedientes que pasan por su área',
        ],
    ];

    /** Código del área elegida. Llega en ?area= desde la tarjeta del área. */
    public string $area = '';

    public string $buscar = '';

    public ?int $idUsuario = null;

    public string $cargo = '';

    public bool $responsable = false;

    protected $queryString = ['area' => ['except' => '']];

    public function mount(): void
    {
        $this->authorize('tramite.administrar');

        if (! Area::query()->activas()->where('codigo', $this->area)->exists()) {
            $this->area = '';
        }
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function elegirArea(string $codigo): void
    {
        $area = Area::query()->activas()->where('codigo', $codigo)->firstOrFail();
        $this->area = $area->codigo;
        $this->responsable = false;
        $this->resetErrorBag();

        // Si la persona elegida ya está en esa área, hay que elegir a otra
        $usuario = $this->idUsuario ? Usuario::query()->find($this->idUsuario) : null;
        if ($usuario && $area->tieneUsuario($usuario)) {
            $this->idUsuario = null;
        }
    }

    public function updatedCargo(): void
    {
        $this->resetErrorBag('cargo');
    }

    public function elegirPersona(int $idUsuario): void
    {
        $this->idUsuario = Usuario::query()->findOrFail($idUsuario)->id_usuario;
        $this->resetErrorBag('idUsuario');
    }

    public function guardar()
    {
        $this->cargo = trim($this->cargo);

        $this->validate([
            'area' => ['required', Rule::exists('tramite_area', 'codigo')->where('activo', 1)],
            'idUsuario' => [
                'required',
                Rule::exists('usuario', 'id_usuario')->where(fn ($q) => $q
                    ->whereNull('deleted_at')
                    ->where('usuario_estado', '!=', 0)
                    ->whereNotNull('id_trabajador_tipo_trabajador')),
            ],
            'cargo' => ['nullable', 'string', 'max:150'],
        ], [
            'area.required' => 'Elige el área.',
            'area.exists' => 'Elige el área.',
            'idUsuario.required' => 'Busca a la persona y elígela.',
            'idUsuario.exists' => 'Ese usuario no está activo en SIEPG o no tiene un trabajador asignado.',
        ], ['cargo' => 'cargo']);

        $area = Area::query()->activas()->where('codigo', $this->area)->firstOrFail();
        $usuario = Usuario::query()->findOrFail($this->idUsuario);
        $responsable = $this->responsable && $area->puedeTenerResponsable();
        $cargo = $this->cargo !== '' ? $this->cargo : null;

        // Con el área bloqueada, dos administradores que agregan a la misma persona a la vez no chocan
        $agregado = DB::transaction(function () use ($area, $usuario, $responsable, $cargo) {
            $area = Area::query()->whereKey($area->getKey())->lockForUpdate()->first();

            if ($area->tieneUsuario($usuario)) {
                return false;
            }

            // Pudo quedar su cargo de cuando pertenecía por SIEPG: ahora sí se la asigna
            $area->usuarios()->syncWithoutDetaching([$usuario->id_usuario => ['cargo' => $cargo, 'por_siepg' => false]]);

            if ($responsable) {
                $area->update(['id_usuario_responsable' => $usuario->id_usuario]);
            }

            return true;
        });

        if (! $agregado) {
            $this->addError('idUsuario', "Ya está en {$area->nombre}. Elige a otra persona.");

            return null;
        }

        // Personal por área lo dice en su alerta
        session()->flash('tramite-areas', [
            'titulo' => Equipo::nombre($usuario)." ya pertenece a {$area->nombre}",
            'texto' => 'Entra con su mismo correo y contraseña de SIEPG.'.($responsable
                ? ' Es su responsable: los informes del área salen a su nombre'.($this->tieneFirma($usuario) ? ' y con su firma.' : ' y los firma a mano hasta que cargues su firma.')
                : ''),
        ]);

        return redirect()->route('tramite.personal.areas');
    }

    public function render()
    {
        $areas = Area::query()->activas()
            ->with(['usuarios.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo', 'areaAdministrativo'])
            ->orderBy('id_tramite_area')
            ->get();

        $equipos = $areas->mapWithKeys(fn (Area $area) => [$area->codigo => Equipo::de($area)]);
        $elegida = $areas->firstWhere('codigo', $this->area);
        $usuario = $this->idUsuario
            ? Usuario::query()->with('trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')->find($this->idUsuario)
            : null;
        [$resultados, $mas] = $this->resultados($areas, $equipos);

        return view('tramite.livewire.personal.agregar-persona', [
            'areas' => $areas,
            'equipos' => $equipos,
            'elegida' => $elegida,
            'persona' => $usuario ? Equipo::persona($usuario) : null,
            'conFirma' => $usuario && $this->tieneFirma($usuario),
            // Las otras áreas en las que ya está: seguirá en ellas
            'tambienEn' => $usuario
                ? $areas->filter(fn (Area $area) => ! $area->is($elegida) && $equipos[$area->codigo]->contains('id', (int) $usuario->id_usuario))->pluck('nombre')
                : collect(),
            'resultados' => $resultados,
            'mas' => $mas,
            // Los cargos que ya se usan en el área: el navegador los sugiere al escribir
            'sugeridos' => $elegida ? $equipos[$elegida->codigo]->pluck('cargo')->filter()->unique()->values() : collect(),
            'responsableActual' => $elegida ? $equipos[$elegida->codigo]->firstWhere('responsable', true)['nombre'] ?? null : null,
            'podra' => $elegida ? (self::PODRA[$elegida->codigo] ?? []) : [],
        ]);
    }

    /**
     * Usuarios activos de SIEPG con trabajador cuyo nombre, correo o DNI tiene todas las palabras buscadas (sin
     * importar tildes ni mayúsculas), con las áreas en que ya están. Devuelve los primeros y cuántos más hay;
     * null si aún no se escribió lo suficiente para buscar.
     *
     * @param  Collection<string, Collection>  $equipos  código del área => sus personas (Equipo::de)
     * @return array{0: ?Collection, 1: int}
     */
    private function resultados(Collection $areas, Collection $equipos): array
    {
        $palabras = array_filter(explode(' ', self::normalizar($this->buscar)));

        if (mb_strlen(implode('', $palabras)) < self::MINIMO) {
            return [null, 0];
        }

        $encontrados = Usuario::query()
            ->where('usuario_estado', '!=', 0)
            ->whereNotNull('id_trabajador_tipo_trabajador')
            ->with('trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->get()
            ->filter(function (Usuario $usuario) use ($palabras) {
                $trabajador = $usuario->trabajador_tipo_trabajador?->trabajador;
                $texto = self::normalizar(implode(' ', [Equipo::nombre($usuario), $usuario->usuario_correo, $trabajador?->trabajador_numero_documento]));

                return collect($palabras)->every(fn (string $palabra) => str_contains($texto, $palabra));
            })
            ->map(fn (Usuario $usuario) => Equipo::persona($usuario) + [
                'en' => $areas->filter(fn (Area $area) => $equipos[$area->codigo]->contains('id', (int) $usuario->id_usuario))
                    ->pluck('nombre', 'codigo')
                    ->all(),
            ])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [$encontrados->take(self::RESULTADOS), max(0, $encontrados->count() - self::RESULTADOS)];
    }

    private function tieneFirma(Usuario $usuario): bool
    {
        return Firma::query()->where('id_usuario', $usuario->id_usuario)->exists();
    }

    private static function normalizar(?string $texto): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $texto))));
    }
}
