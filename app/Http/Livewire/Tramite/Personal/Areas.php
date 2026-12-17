<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\Actor;
use App\Services\Tramite\Informes;
use App\Services\Tramite\Texto;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Personal de cada área del trámite, solo para Administración (gate tramite.administrar).
 *
 * Un usuario pertenece a un área de dos maneras (Area::scopeDelUsuario):
 *   - asignado aquí, en tramite_area_usuario, con un cargo opcional: así entran Coordinación y quien no es
 *     administrativo de SIEPG. Se agrega en otra página (AgregarPersona);
 *   - por su área administrativa de SIEPG (Contabilidad, Secretaría, Soporte informático): esos se cambian en
 *     Gestión de trabajadores; aquí solo se les puede registrar un cargo.
 * Quitar a alguien borra su asignación; si además pertenece por SIEPG, sigue en el área sin cargo.
 *
 * Las áreas que evalúan tienen un responsable, que firma los informes del área aunque los genere otra persona.
 * Se elige al editar a alguien del área; su firma se carga en la página de la firma (Firma).
 *
 * En la tarjeta de Dirección se registran el director, a quien van los informes, y el nombre del año (Ajuste).
 * En las de Contabilidad y Coordinación, con qué número sigue su informe este año: así continúan la numeración que
 * llevaban en Word.
 */
class Areas extends Component
{
    use AuthorizesRequests;

    private const TIPO_DOCENTE = 1;

    /** Áreas que numeran sus documentos: Secretaría, las constancias; Contabilidad y Coordinación, sus informes. */
    private const AREAS_CON_NUMERACION = [Area::SECRETARIA, Area::CONTABILIDAD, Area::COORDINACION];

    private const TIPO_COORDINADOR = 2;

    private const TIPO_ADMINISTRATIVO = 3;

    /** Área y persona que se editan en el modal. */
    public ?int $idArea = null;

    public ?int $idUsuario = null;

    public string $cargo = '';

    public bool $responsable = false;

    /** Dirección y nombre del año, en el modal de Dirección. */
    public string $directorNombre = '';

    public string $directorCargo = '';

    public string $nombreAnio = '';

    /** Área cuyo siguiente número (de constancia o de informe) se cambia, y ese número, en el modal de numeración. */
    public ?int $idAreaNumeracion = null;

    public string $siguienteNumero = '';

    public function mount(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.administrar');
    }

    /** Cargo y responsable de alguien del área: el cargo asignado, o uno nuevo si hasta ahora pertenecía solo por SIEPG. */
    public function editar(int $idArea, int $idUsuario): void
    {
        $area = Area::query()->activas()->findOrFail($idArea);
        $usuario = Usuario::query()->findOrFail($idUsuario);

        $this->limpiarFormulario();
        $this->idArea = $area->id_tramite_area;
        $this->idUsuario = $usuario->id_usuario;
        $this->cargo = (string) $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->value('cargo');
        $this->responsable = (int) $area->id_usuario_responsable === (int) $usuario->id_usuario;
        $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'abrir']);
    }

    public function guardar(): void
    {
        $area = Area::query()->activas()->findOrFail((int) $this->idArea);
        $usuario = Usuario::query()->findOrFail((int) $this->idUsuario);
        $this->cargo = trim($this->cargo);

        $this->validate(['cargo' => ['nullable', 'string', 'max:150']], [], ['cargo' => 'cargo']);

        if (! $area->tieneUsuario($usuario)) {
            $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'cerrar']);
            $this->dispatchBrowserEvent('toast', ['tipo' => 'warning', 'mensaje' => self::nombre($usuario)." ya no forma parte de {$area->nombre}."]);

            return;
        }

        $cargo = $this->cargo !== '' ? $this->cargo : null;

        // Con el área bloqueada, dos administradores que guardan a la vez no se pisan
        $ahoraResponsable = DB::transaction(function () use ($area, $usuario, $cargo) {
            $area = Area::query()->whereKey($area->getKey())->lockForUpdate()->first();
            $asignado = $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->exists();

            $asignado
                ? $area->usuarios()->updateExistingPivot($usuario->id_usuario, ['cargo' => $cargo])
                : $area->usuarios()->attach($usuario->id_usuario, ['cargo' => $cargo]);

            $eraResponsable = (int) $area->id_usuario_responsable === (int) $usuario->id_usuario;

            if ($area->puedeTenerResponsable() && $this->responsable !== $eraResponsable) {
                $area->update(['id_usuario_responsable' => $this->responsable ? $usuario->id_usuario : null]);

                return $this->responsable;
            }

            return null;
        });

        $nombre = self::nombre($usuario);
        $this->dispatchBrowserEvent('modal', ['id' => 'modalPersonal', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => match ($ahoraResponsable) {
                true => "{$nombre} es ahora responsable de {$area->nombre}: firma sus informes.",
                false => "{$nombre} ya no es responsable de {$area->nombre}. Elige a otra persona para que firme sus informes.",
                null => "Se guardó el cargo de {$nombre}.",
            },
        ]);
        $this->limpiarFormulario();
    }

    public function editarDireccion(): void
    {
        $this->resetErrorBag();
        $this->directorNombre = (string) Ajuste::valor(Ajuste::DIRECTOR_NOMBRE);
        $this->directorCargo = Ajuste::cargoDelDirector();
        $this->nombreAnio = (string) Ajuste::nombreDelAnio((int) now()->year);
    }

    public function guardarDireccion(): void
    {
        $this->directorNombre = trim($this->directorNombre);
        $this->directorCargo = trim($this->directorCargo);
        // Las comillas las pone el informe
        $this->nombreAnio = trim(preg_replace('/^[\s"“”«»\']+|[\s"“”«»\']+$/u', '', preg_replace('/\s+/u', ' ', $this->nombreAnio)));

        $this->validate([
            'directorNombre' => ['nullable', 'string', 'max:150'],
            'directorCargo' => ['required', 'string', 'max:150'],
            'nombreAnio' => ['nullable', 'string', 'max:250'],
        ], [], ['directorNombre' => 'director', 'directorCargo' => 'cargo', 'nombreAnio' => 'nombre del año']);

        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();
        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, $this->directorNombre, $usuario);
        Ajuste::guardar(Ajuste::DIRECTOR_CARGO, $this->directorCargo === Ajuste::CARGO_DIRECTOR ? '' : $this->directorCargo, $usuario);
        Ajuste::guardar(Ajuste::claveDelAnio((int) now()->year), $this->nombreAnio, $usuario);

        $this->dispatchBrowserEvent('modal', ['id' => 'modalDireccion', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', ['tipo' => 'success', 'mensaje' => 'Se guardaron los datos de Dirección. Los próximos informes los usarán.']);
    }

    public function editarNumeracion(int $idArea, Informes $informes): void
    {
        $area = $this->areaConNumeracion($idArea);
        $this->resetErrorBag();
        $this->idAreaNumeracion = $area->id_tramite_area;
        $this->siguienteNumero = (string) ($area->codigo === Area::SECRETARIA ? Constancia::siguienteCorrelativo() : $informes->siguienteDelArea($area));
    }

    public function guardarNumeracion(Informes $informes): void
    {
        $area = $this->areaConNumeracion((int) $this->idAreaNumeracion);
        $constancias = $area->codigo === Area::SECRETARIA;
        $this->siguienteNumero = trim($this->siguienteNumero);
        $maximo = $constancias ? Constancia::MAXIMO_NUMERO : Informes::MAXIMO_NUMERO;
        $this->validate(['siguienteNumero' => ['required', 'integer', 'between:1,'.$maximo]], [], ['siguienteNumero' => 'número']);

        try {
            $constancias
                ? Constancia::fijarSiguiente((int) $this->siguienteNumero)
                : $informes->fijarSiguiente($area, (int) $this->siguienteNumero);
        } catch (TramiteException $e) {
            $this->addError('siguienteNumero', $e->getMessage());

            return;
        }

        $this->dispatchBrowserEvent('modal', ['id' => 'modalNumeracion', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => $constancias
                ? 'La próxima constancia será la '.self::numeroDeConstancia().', con la sigla de su tipo.'
                : "El próximo informe de {$area->nombre} será el {$informes->siguienteNumeroDelArea($area->fresh('responsable'))}.",
        ]);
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

        // Si deja el área y era su responsable, el área queda sin responsable
        $sinResponsable = DB::transaction(function () use ($area, $usuario) {
            $area = Area::query()->whereKey($area->getKey())->lockForUpdate()->first();
            $area->usuarios()->detach($usuario->id_usuario);

            if ((int) $area->id_usuario_responsable === (int) $usuario->id_usuario && ! $area->tieneUsuario($usuario)) {
                $area->update(['id_usuario_responsable' => null]);

                return true;
            }

            return false;
        });

        $nombre = self::nombre($usuario);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => match (true) {
                $porSiepg => "Se quitó el cargo de {$nombre}. Sigue en {$area->nombre} por su área de SIEPG.",
                $sinResponsable => "{$nombre} ya no forma parte de {$area->nombre}, que queda sin responsable: elige a otra persona para que firme sus informes.",
                default => "{$nombre} ya no forma parte de {$area->nombre}.",
            },
        ]);
    }

    public function render()
    {
        $areas = Area::query()->activas()
            ->with([
                'usuarios.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo',
                'areaAdministrativo',
                'responsable.trabajador_tipo_trabajador.trabajador',
            ])
            ->orderBy('id_tramite_area')
            ->get();

        $miembros = $areas->mapWithKeys(fn (Area $area) => [$area->id_tramite_area => self::miembros($area)]);
        $areaModal = $areas->firstWhere('id_tramite_area', $this->idArea);
        $personaModal = $areaModal ? $miembros->get($areaModal->id_tramite_area, collect())->firstWhere('id', $this->idUsuario) : null;
        $firmantes = $areas->filter(fn (Area $area) => $area->puedeTenerResponsable());

        return view('tramite.livewire.personal.areas', [
            'areas' => $areas,
            'miembros' => $miembros,
            // Firmas de los responsables, por id_usuario
            'firmas' => Firma::query()->whereIn('id_usuario', $firmantes->pluck('id_usuario_responsable')->filter())->get()->keyBy('id_usuario'),
            'firmantes' => $firmantes,
            'areaModal' => $areaModal,
            'personaModal' => $personaModal,
            // Quien es responsable ahora, si es otra persona: al marcar a la del modal, deja de serlo
            'otroResponsable' => $areaModal && $areaModal->id_usuario_responsable && (int) $areaModal->id_usuario_responsable !== (int) $this->idUsuario
                ? $miembros->get($areaModal->id_tramite_area, collect())->firstWhere('id', (int) $areaModal->id_usuario_responsable)['nombre'] ?? null
                : null,
            'idSesion' => Auth::guard(AccesoPersonal::GUARD)->id(),
            // Cómo saldrá la siguiente constancia ("Nº 817", sin la sigla, que es del tipo) o el siguiente informe ("Nº 271/JBDP")
            'numeracion' => $areas->filter(fn (Area $area) => in_array($area->codigo, self::AREAS_CON_NUMERACION, true))
                ->mapWithKeys(fn (Area $area) => [$area->id_tramite_area => $area->codigo === Area::SECRETARIA
                    ? self::numeroDeConstancia()
                    : 'Nº '.app(Informes::class)->siguienteNumeroDelArea($area)]),
            'areaNumeracion' => $this->idAreaNumeracion ? $areas->firstWhere('id_tramite_area', $this->idAreaNumeracion) : null,
            'direccion' => [
                'nombre' => Ajuste::valor(Ajuste::DIRECTOR_NOMBRE),
                'cargo' => Ajuste::cargoDelDirector(),
                'anio' => (int) now()->year,
                'nombreAnio' => Ajuste::nombreDelAnio((int) now()->year),
            ],
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function areaConNumeracion(int $idArea): Area
    {
        return Area::query()->whereKey($idArea)->whereIn('codigo', self::AREAS_CON_NUMERACION)->firstOrFail();
    }

    /** "Nº 817": el número de la siguiente constancia, que lleva antes la sigla de su tipo (CNA817). */
    private static function numeroDeConstancia(): string
    {
        return sprintf('Nº %03d', Constancia::siguienteCorrelativo());
    }

    /**
     * Quienes pertenecen al área, por asignación o por SIEPG: primero el responsable, luego por nombre.
     *
     * @return Collection<int, array{id: int, nombre: string, iniciales: string, correo: string, perfil: string, cargo: ?string, asignado: bool, porSiepg: bool, inactivo: bool, responsable: bool}>
     */
    public static function miembros(Area $area): Collection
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
                'responsable' => (int) $area->id_usuario_responsable === (int) $usuario->id_usuario,
            ])
            ->sortBy([['responsable', 'desc'], fn (array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre'])])
            ->values();
    }

    /** @return array{id: int, nombre: string, iniciales: string, correo: string, perfil: string} */
    public static function persona(Usuario $usuario): array
    {
        $trabajadorTipo = $usuario->trabajador_tipo_trabajador;
        $areaSiepg = $trabajadorTipo?->trabajador?->administrativo?->area_administrativo?->area_administrativo;
        $nombre = self::nombre($usuario);

        return [
            'id' => (int) $usuario->id_usuario,
            'nombre' => $nombre,
            'iniciales' => self::iniciales($nombre),
            'correo' => (string) $usuario->usuario_correo,
            'perfil' => match ((int) $trabajadorTipo?->id_tipo_trabajador) {
                self::TIPO_DOCENTE => 'Docente',
                self::TIPO_COORDINADOR => 'Coordinador de unidad',
                self::TIPO_ADMINISTRATIVO => 'Administrativo'.($areaSiepg ? ' · '.Texto::titulo($areaSiepg) : ''),
                default => 'Sin trabajador asignado',
            },
        ];
    }

    public static function nombre(Usuario $usuario): string
    {
        return Texto::titulo(Actor::personal($usuario)->nombre);
    }

    /** "Carmen Prueba Coordinación" → "CP" */
    private static function iniciales(string $nombre): string
    {
        $palabras = array_values(array_filter(preg_split('/\s+/u', $nombre) ?: [], fn (string $p) => ! str_ends_with($p, '.')));

        return mb_strtoupper(mb_substr($palabras[0] ?? '?', 0, 1).mb_substr($palabras[1] ?? '', 0, 1));
    }

    private function limpiarFormulario(): void
    {
        $this->reset('idArea', 'idUsuario', 'cargo', 'responsable');
        $this->resetErrorBag();
    }
}
