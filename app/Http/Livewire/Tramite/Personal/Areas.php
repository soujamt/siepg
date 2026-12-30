<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\Equipo;
use App\Services\Tramite\Informes;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Personal de cada área del trámite, solo para Administración (gate tramite.administrar).
 *
 * Un usuario pertenece a un área de dos maneras (Area::scopeDelUsuario):
 *   - asignado aquí, en tramite_area_usuario, con un cargo opcional: así entran Coordinación y quien no es administrativo de SIEPG. Se
 *     agrega en otra página (AgregarPersona) y se quita en esta;
 *   - por su área administrativa de SIEPG (Contabilidad, Secretaría, Soporte informático): se cambia en Gestión de trabajadores. Aquí
 *     solo se le registra un cargo, que no lo asigna (por_siepg).
 *
 * Las áreas que evalúan tienen un responsable, que firma los informes del área aunque los genere otra persona. Se elige al editar a
 * alguien del área; su firma se carga en su página (SubirFirma).
 *
 * También se registran aquí el director, a quien van los informes, y el nombre del año (Ajuste), y con qué número sigue la próxima
 * constancia o el próximo informe de cada área: así continúan la numeración que llevaban en Word.
 *
 * Todo se cambia en su mismo sitio, una cosa a la vez ($editando).
 */
class Areas extends Component
{
    use AuthorizesRequests;

    /** Secretaría numera las constancias; Contabilidad y Coordinación, sus informes. */
    private const NUMERAN = [Area::SECRETARIA, Area::CONTABILIDAD, Area::COORDINACION];

    /** Lo que se está cambiando: 'persona', 'numero' o 'direccion'. */
    public string $editando = '';

    public ?int $idArea = null;

    public ?int $idUsuario = null;

    public string $cargo = '';

    public bool $responsable = false;

    public string $siguienteNumero = '';

    public string $directorNombre = '';

    public string $directorCargo = '';

    public string $nombreAnio = '';

    public function mount(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.administrar');
    }

    /* ------------------------------------------------------------------ Una persona del área */

    /** Su cargo y, donde se firman informes, si es responsable. */
    public function editar(int $idArea, int $idUsuario): void
    {
        $area = Area::query()->activas()->findOrFail($idArea);
        $usuario = Usuario::query()->findOrFail($idUsuario);

        $this->limpiar();
        $this->editando = 'persona';
        $this->idArea = $area->id_tramite_area;
        $this->idUsuario = $usuario->id_usuario;
        $this->cargo = (string) $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->value('cargo');
        $this->responsable = (int) $area->id_usuario_responsable === (int) $usuario->id_usuario;
        $this->enfocar("cargo-{$area->id_tramite_area}-{$usuario->id_usuario}");
    }

    public function guardar(): void
    {
        $area = Area::query()->activas()->findOrFail((int) $this->idArea);
        $usuario = Usuario::query()->findOrFail((int) $this->idUsuario);
        $this->cargo = trim($this->cargo);

        $this->validate(['cargo' => ['nullable', 'string', 'max:150']], [], ['cargo' => 'cargo']);

        $nombre = Equipo::nombre($usuario);

        if (! $area->tieneUsuario($usuario)) {
            $this->limpiar();
            $this->avisar('warning', "{$nombre} ya no pertenece a {$area->nombre}.");

            return;
        }

        $cargo = $this->cargo !== '' ? $this->cargo : null;

        // Con el área bloqueada, dos administradores que guardan a la vez no se pisan
        $ahoraResponsable = DB::transaction(function () use ($area, $usuario, $cargo) {
            $area = Area::query()->whereKey($area->getKey())->lockForUpdate()->first();
            $registrado = $area->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->first();

            if ($registrado && ! $registrado->pivot->por_siepg) {
                $area->usuarios()->updateExistingPivot($usuario->id_usuario, ['cargo' => $cargo]);
            } elseif ($cargo !== null) {
                $area->usuarios()->syncWithoutDetaching([$usuario->id_usuario => ['cargo' => $cargo, 'por_siepg' => true]]);
            } else {
                $area->usuarios()->detach($usuario->id_usuario);   // pertenece por SIEPG: sin cargo no hay nada que guardar
            }

            $era = (int) $area->id_usuario_responsable === (int) $usuario->id_usuario;

            if (! $area->puedeTenerResponsable() || $this->responsable === $era) {
                return null;
            }

            $area->update(['id_usuario_responsable' => $this->responsable ? $usuario->id_usuario : null]);

            return $this->responsable;
        });

        $this->cerrar();
        $this->avisar('success', match ($ahoraResponsable) {
            true => "{$nombre} es ahora responsable de {$area->nombre}: sus informes saldrán a su nombre.",
            false => "{$nombre} ya no es responsable de {$area->nombre}. Elige a otra persona para que firme sus informes.",
            null => "Se guardaron los datos de {$nombre}.",
        });
    }

    /** Lo saca del área. Si también pertenece por SIEPG, sigue en ella sin cargo. */
    public function quitar(int $idArea, int $idUsuario): void
    {
        $area = Area::query()->findOrFail($idArea);
        $usuario = Usuario::query()->findOrFail($idUsuario);
        $porSiepg = $area->id_area_administrativo !== null && Area::areaSiepgDe($usuario) === (int) $area->id_area_administrativo;

        if ($area->codigo === Area::ADMINISTRACION && ! $porSiepg && $usuario->is(Auth::guard(AccesoPersonal::GUARD)->user())) {
            $this->avisar('warning', 'No puedes quitarte tú: perderías el acceso a esta pantalla. Pídeselo a otro administrador.');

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

        $nombre = Equipo::nombre($usuario);
        $this->limpiar();
        $this->enfocar("agregar-{$area->id_tramite_area}");
        $this->avisar('success', match (true) {
            $porSiepg => "Se borró el cargo de {$nombre}. Sigue en {$area->nombre} por su área de SIEPG.",
            $sinResponsable => "{$nombre} ya no pertenece a {$area->nombre}, que queda sin responsable: elige a otra persona para que firme sus informes.",
            default => "{$nombre} ya no pertenece a {$area->nombre}.",
        });
    }

    /* ------------------------------------------------------------------ Con qué número sigue */

    public function editarNumeracion(int $idArea, Informes $informes): void
    {
        $area = $this->areaQueNumera($idArea);
        $this->limpiar();
        $this->editando = 'numero';
        $this->idArea = $area->id_tramite_area;
        $this->siguienteNumero = (string) ($area->codigo === Area::SECRETARIA ? Constancia::siguienteCorrelativo() : $informes->siguienteDelArea($area));
        $this->enfocar("numero-{$area->id_tramite_area}");
    }

    public function guardarNumeracion(Informes $informes): void
    {
        $area = $this->areaQueNumera((int) $this->idArea);
        $constancias = $area->codigo === Area::SECRETARIA;
        $maximo = $constancias ? Constancia::MAXIMO_NUMERO : Informes::MAXIMO_NUMERO;
        $this->siguienteNumero = trim($this->siguienteNumero);

        $this->validate(['siguienteNumero' => ['required', 'integer', "between:1,{$maximo}"]], [
            'siguienteNumero.required' => 'Escribe con qué número sigue.',
            'siguienteNumero.integer' => 'Escribe solo el número, sin letras ni signos.',
            'siguienteNumero.between' => 'Escribe un número entre 1 y '.number_format($maximo, 0, '', '').'.',
        ]);

        try {
            $constancias
                ? Constancia::fijarSiguiente((int) $this->siguienteNumero)
                : $informes->fijarSiguiente($area, (int) $this->siguienteNumero);
        } catch (TramiteException $e) {
            $this->addError('siguienteNumero', $e->getMessage());

            return;
        }

        ['numero' => $numero, 'resto' => $resto] = $this->numeracion($area, $informes);
        $this->cerrar();
        $this->avisar('success', $constancias
            ? "La próxima constancia será la N° {$numero}, con la sigla de su tipo."
            : "El próximo informe de {$area->nombre} será el N° {$numero}{$resto}.");
    }

    /* ------------------------------------------------------------------ Dirección */

    public function editarDireccion(): void
    {
        $this->limpiar();
        $this->editando = 'direccion';
        $this->directorNombre = (string) Ajuste::valor(Ajuste::DIRECTOR_NOMBRE);
        $this->directorCargo = Ajuste::cargoDelDirector();
        $this->nombreAnio = (string) Ajuste::nombreDelAnio((int) now()->year);
        $this->enfocar('dir-nombre');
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
        ], ['directorCargo.required' => 'Escribe el cargo: a él van dirigidos los informes.'],
            ['directorNombre' => 'director', 'directorCargo' => 'cargo', 'nombreAnio' => 'nombre del año']);

        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();
        Ajuste::guardar(Ajuste::DIRECTOR_NOMBRE, $this->directorNombre, $usuario);
        Ajuste::guardar(Ajuste::DIRECTOR_CARGO, $this->directorCargo === Ajuste::CARGO_DIRECTOR ? '' : $this->directorCargo, $usuario);
        Ajuste::guardar(Ajuste::claveDelAnio((int) now()->year), $this->nombreAnio, $usuario);

        $this->cerrar();
        $this->avisar('success', 'Los informes nuevos saldrán con estos datos.');
    }

    /* ------------------------------------------------------------------ La pantalla */

    /** Deja de editar y el foco vuelve al botón con que se abrió. */
    public function cerrar(): void
    {
        $boton = match ($this->editando) {
            'persona' => "editar-{$this->idArea}-{$this->idUsuario}",
            'numero' => "cambiar-numero-{$this->idArea}",
            'direccion' => 'editar-direccion',
            default => null,
        };
        $this->limpiar();

        if ($boton) {
            $this->enfocar($boton);
        }
    }

    public function render(Informes $informes)
    {
        $areas = Area::query()->activas()
            ->with([
                'usuarios.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo',
                'areaAdministrativo',
                'responsable.trabajador_tipo_trabajador.trabajador.administrativo',
            ])
            ->orderBy('id_tramite_area')
            ->get();
        $equipos = $areas->mapWithKeys(fn (Area $area) => [$area->id_tramite_area => Equipo::de($area)]);
        $anio = (int) now()->year;

        return view('tramite.livewire.personal.areas', [
            'areas' => $areas,
            'equipos' => $equipos,
            // De todos, por id_usuario: al cambiar de responsable, la firma de quien ya la tenía sigue sirviendo
            'firmas' => Firma::query()->whereIn('id_usuario', $equipos->flatten(1)->pluck('id')->unique())->get()->keyBy('id_usuario'),
            'numeraciones' => $areas->filter(fn (Area $area) => in_array($area->codigo, self::NUMERAN, true))
                ->mapWithKeys(fn (Area $area) => [$area->id_tramite_area => $this->numeracion($area, $informes)]),
            'idSesion' => (int) Auth::guard(AccesoPersonal::GUARD)->id(),
            'director' => ['nombre' => Ajuste::valor(Ajuste::DIRECTOR_NOMBRE), 'cargo' => Ajuste::cargoDelDirector()],
            'anio' => $anio,
            'delAnio' => Ajuste::nombreDelAnio($anio),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function areaQueNumera(int $idArea): Area
    {
        return Area::query()->activas()->whereKey($idArea)->whereIn('codigo', self::NUMERAN)->firstOrFail();
    }

    /**
     * Cómo saldrá lo próximo que numere el área: "273" y "/JBDP", "673" y "-2026-CPC" o, la constancia, "818" con la sigla de su tipo.
     *
     * @return array{numero: string, resto: string, nota: ?string}
     */
    private function numeracion(Area $area, Informes $informes): array
    {
        if ($area->codigo === Area::SECRETARIA) {
            return ['numero' => sprintf('%03d', Constancia::siguienteCorrelativo()), 'resto' => '', 'nota' => 'con la sigla de su tipo'];
        }

        preg_match('/^(\d+)(.*)$/u', $informes->siguienteNumeroDelArea($area), $partes);

        return ['numero' => $partes[1], 'resto' => $partes[2], 'nota' => $area->quienFirma() ? null : 'y las iniciales de quien lo genere'];
    }

    private function limpiar(): void
    {
        $this->reset('editando', 'idArea', 'idUsuario', 'cargo', 'responsable', 'siguienteNumero', 'directorNombre', 'directorCargo', 'nombreAnio');
        $this->resetErrorBag();
    }

    private function enfocar(string $id): void
    {
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => $id]);
    }

    private function avisar(string $tipo, string $mensaje): void
    {
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje]);
    }
}
