<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Usuario;
use App\Services\Tramite\Actor;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Personal de cada área del trámite, solo para Administración (gate tramite.administrar).
 *
 * Un usuario pertenece a un área de dos maneras (Area::scopeDelUsuario):
 *   - asignado aquí, en tramite_area_usuario, con un cargo opcional: así entran Coordinación y quien no es
 *     administrativo de SIEPG;
 *   - por su área administrativa de SIEPG (Contabilidad, Secretaría, Soporte informático): esos se cambian en
 *     Gestión de trabajadores; aquí solo se les puede registrar un cargo.
 * Quitar a alguien borra su asignación; si además pertenece por SIEPG, sigue en el área sin cargo.
 */
class Areas extends Component
{
    use AuthorizesRequests;

    private const TIPO_DOCENTE = 1;

    private const TIPO_COORDINADOR = 2;

    private const TIPO_ADMINISTRATIVO = 3;

    /** Área a la que se agrega o en la que se edita el cargo. */
    public ?int $idArea = null;

    /** id_usuario. Sin tipo de dato: llega como texto desde select2. */
    public $idUsuario = null;

    public string $cargo = '';

    /** true al editar el cargo de alguien que ya está en el área: no se elige persona. */
    public bool $editando = false;

    /** Cambia en cada apertura del modal, para que el select de personas se arme con las opciones del área. */
    public int $apertura = 0;

    public function mount(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function nuevo(int $idArea): void
    {
        $area = Area::query()->activas()->findOrFail($idArea);

        $this->limpiarFormulario();
        $this->idArea = $area->id_tramite_area;
        $this->apertura++;
        $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'abrir']);
    }

    /** Cargo de alguien del área: el asignado, o uno nuevo si hasta ahora pertenecía solo por SIEPG. */
    public function editar(int $idArea, int $idUsuario): void
    {
        $area = Area::query()->activas()->findOrFail($idArea);
        $usuario = Usuario::query()->findOrFail($idUsuario);

        $this->limpiarFormulario();
        $this->idArea = $area->id_tramite_area;
        $this->idUsuario = (string) $usuario->id_usuario;
        $this->cargo = (string) $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->value('cargo');
        $this->editando = true;
        $this->apertura++;
        $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'abrir']);
    }

    public function guardar(): void
    {
        $area = Area::query()->activas()->findOrFail((int) $this->idArea);
        $this->cargo = trim($this->cargo);

        // Al editar solo cambia el cargo: no se vuelve a exigir que el usuario esté activo
        $this->validate([
            'idUsuario' => $this->editando
                ? ['required', Rule::exists('usuario', 'id_usuario')->whereNull('deleted_at')]
                : [
                    'required',
                    Rule::exists('usuario', 'id_usuario')->where(fn ($q) => $q
                        ->whereNull('deleted_at')
                        ->where('usuario_estado', '!=', 0)
                        ->whereNotNull('id_trabajador_tipo_trabajador')),
                    Rule::unique('tramite_area_usuario', 'id_usuario')->where('id_tramite_area', $area->id_tramite_area),
                ],
            'cargo' => ['nullable', 'string', 'max:150'],
        ], [
            'idUsuario.required' => 'Elige a la persona.',
            'idUsuario.exists' => 'Ese usuario no está activo en SIEPG o no tiene un trabajador asignado.',
            'idUsuario.unique' => "Ya está en {$area->nombre}.",
        ], ['cargo' => 'cargo']);

        $usuario = Usuario::query()->findOrFail((int) $this->idUsuario);
        $cargo = $this->cargo !== '' ? $this->cargo : null;

        // Con el área bloqueada, dos administradores que guardan a la vez no se pisan
        DB::transaction(function () use ($area, $usuario, $cargo) {
            Area::query()->whereKey($area->getKey())->lockForUpdate()->first();
            $asignado = $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->exists();

            $asignado
                ? $area->usuarios()->updateExistingPivot($usuario->id_usuario, ['cargo' => $cargo])
                : $area->usuarios()->attach($usuario->id_usuario, ['cargo' => $cargo]);
        });

        $nombre = self::nombre($usuario);
        $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => $this->editando ? "Se guardó el cargo de {$nombre}." : "{$nombre} ya forma parte de {$area->nombre}.",
        ]);
        $this->limpiarFormulario();
    }

    /** Borra la asignación. Si también pertenece por SIEPG, sigue en el área sin cargo. */
    public function quitar(int $idArea, int $idUsuario): void
    {
        $area = Area::query()->findOrFail($idArea);
        $usuario = Usuario::query()->findOrFail($idUsuario);
        $porSiepg = Area::areaSiepgDe($usuario) === (int) $area->id_area_administrativo && $area->id_area_administrativo !== null;

        if ($area->codigo === Area::ADMINISTRACION && ! $porSiepg && $usuario->is(Auth::guard(AccesoPersonal::GUARD)->user())) {
            $this->dispatchBrowserEvent('toast', [
                'tipo' => 'warning',
                'mensaje' => 'No puedes quitarte de Administración: perderías el acceso a esta pantalla. Pídeselo a otro administrador.',
            ]);

            return;
        }

        DB::transaction(function () use ($area, $usuario) {
            Area::query()->whereKey($area->getKey())->lockForUpdate()->first();
            $area->usuarios()->detach($usuario->id_usuario);
        });

        $nombre = self::nombre($usuario);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => $porSiepg
                ? "Se quitó el cargo de {$nombre}. Sigue en {$area->nombre} por su área de SIEPG."
                : "{$nombre} ya no forma parte de {$area->nombre}.",
        ]);
    }

    public function render()
    {
        $areas = Area::query()->activas()
            ->with([
                'usuarios.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo',
                'areaAdministrativo',
                'tipos' => fn ($q) => $q->orderBy('orden'),
            ])
            ->orderBy('id_tramite_area')
            ->get();

        $miembros = $areas->mapWithKeys(fn (Area $area) => [$area->id_tramite_area => $this->miembros($area)]);
        $areaModal = $areas->firstWhere('id_tramite_area', $this->idArea);

        return view('tramite.livewire.personal.areas', [
            'areas' => $areas,
            'miembros' => $miembros,
            'areaModal' => $areaModal,
            'personaModal' => $this->editando && $this->idUsuario
                ? $miembros->get($this->idArea, collect())->firstWhere('id', (int) $this->idUsuario)
                : null,
            'candidatos' => $areaModal && ! $this->editando
                ? $this->candidatos($miembros->get($areaModal->id_tramite_area, collect())->pluck('id')->all())
                : collect(),
            'idSesion' => Auth::guard(AccesoPersonal::GUARD)->id(),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /**
     * Quienes pertenecen al área, por asignación o por SIEPG, ordenados por nombre.
     *
     * @return Collection<int, array{id: int, nombre: string, correo: string, perfil: string, cargo: ?string, asignado: bool, porSiepg: bool, inactivo: bool}>
     */
    private function miembros(Area $area): Collection
    {
        $asignados = $area->usuarios->keyBy('id_usuario');
        $porSiepg = $area->usuariosPorAreaSiepg()
            ->load('trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->keyBy('id_usuario');

        return $asignados->union($porSiepg)
            ->map(fn (Usuario $usuario) => self::persona($usuario) + [
                'cargo' => $asignados->get($usuario->id_usuario)?->pivot->cargo,
                'asignado' => $asignados->has($usuario->id_usuario),
                'porSiepg' => $porSiepg->has($usuario->id_usuario),
                'inactivo' => (int) $usuario->usuario_estado === 0,
            ])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Usuarios de SIEPG que pueden entrar al módulo (activos y con trabajador, como pide el login) y aún no están en el área.
     *
     * @param  list<int>  $excluir
     * @return Collection<int, array{id: int, nombre: string, correo: string, perfil: string}>
     */
    private function candidatos(array $excluir): Collection
    {
        return Usuario::query()
            ->where('usuario_estado', '!=', 0)
            ->whereNotNull('id_trabajador_tipo_trabajador')
            ->whereNotIn('id_usuario', $excluir)
            ->with('trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->get()
            ->map(fn (Usuario $usuario) => self::persona($usuario))
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** @return array{id: int, nombre: string, correo: string, perfil: string} */
    private static function persona(Usuario $usuario): array
    {
        $trabajadorTipo = $usuario->trabajador_tipo_trabajador;
        $areaSiepg = $trabajadorTipo?->trabajador?->administrativo?->area_administrativo?->area_administrativo;

        return [
            'id' => (int) $usuario->id_usuario,
            'nombre' => self::nombre($usuario),
            'correo' => (string) $usuario->usuario_correo,
            'perfil' => match ((int) $trabajadorTipo?->id_tipo_trabajador) {
                self::TIPO_DOCENTE => 'Docente',
                self::TIPO_COORDINADOR => 'Coordinador de unidad',
                self::TIPO_ADMINISTRATIVO => 'Administrativo'.($areaSiepg ? ' · '.self::titulo($areaSiepg) : ''),
                default => 'Sin trabajador asignado',
            },
        ];
    }

    private static function nombre(Usuario $usuario): string
    {
        return self::titulo(Actor::personal($usuario)->nombre);
    }

    /** "AREA DE SOPORTE INFORMATICO" → "Area de Soporte Informatico": SIEPG guarda los nombres en mayúsculas. */
    public static function titulo(?string $texto): string
    {
        $titulo = mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE);

        return preg_replace_callback('/(?<=\s)(De|Del|La|Las|Los|Y|E|En)(?=\s)/u', fn ($m) => mb_strtolower($m[1]), $titulo);
    }

    private function limpiarFormulario(): void
    {
        $this->reset('idArea', 'idUsuario', 'cargo', 'editando');
        $this->resetErrorBag();
    }
}
