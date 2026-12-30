<?php

namespace App\Services\Tramite;

use App\Models\Tramite\Ajuste;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use Illuminate\Support\Collection;

/**
 * Lo que falta para abrir el trámite, antes de la primera solicitud: quién atiende cada oficina, lo que llevan los informes y las
 * constancias publicadas. Lo muestra el inicio de Administración, con el lugar donde se hace cada cosa.
 */
final class Preparacion
{
    /** @var array<string, Collection> código del área => las personas que pueden entrar */
    private array $equipos = [];

    /**
     * Null si el trámite ya se abrió: hay alguna solicitud o no falta nada.
     *
     * @return array{cosas: list<array{lista: bool, titulo: string, detalle: string, boton: ?array{0: string, 1: string, 2: string}}>, listas: int, faltan: int, siguiente: string, empieza: bool, pasos: list<array{titulo: string, oficina: string, icono: string, quien: ?string}>}|null
     */
    public function pendiente(): ?array
    {
        if (Expediente::query()->exists()) {
            return null;
        }

        $cosas = [$this->revisores(), $this->secretaria(), $this->informes(), $this->constancias()];
        $listas = count(array_filter(array_column($cosas, 'lista')));

        if ($listas === count($cosas)) {
            return null;
        }

        $siguiente = Constancia::siguienteCorrelativo();

        return [
            'cosas' => $cosas,
            'listas' => $listas,
            'faltan' => count($cosas) - $listas,
            'siguiente' => sprintf('N° %03d', $siguiente),
            'empieza' => $siguiente === 1,
            'pasos' => array_map(fn (array $etapa) => [
                'titulo' => $etapa[0],
                'oficina' => str_replace(' Académica', '', $etapa[1]),
                'icono' => $etapa[2],
                'quien' => $this->quien(match ($etapa[1]) {
                    'Coordinación Académica' => Area::COORDINACION,
                    'Contabilidad' => Area::CONTABILIDAD,
                    default => Area::SECRETARIA,
                }),
            ], array_slice(Ruta::ETAPAS, 1)),
        ];
    }

    private function equipo(string $codigo): Collection
    {
        return $this->equipos[$codigo] ??= Equipo::activos($codigo);
    }

    /** "Carmen Prueba" o "Carmen Prueba y 2 más"; null si no hay nadie. */
    private function quien(string $codigo): ?string
    {
        $equipo = $this->equipo($codigo);

        return $equipo->isEmpty() ? null : $equipo->first()['nombre'].($equipo->count() > 1 ? ' y '.($equipo->count() - 1).' más' : '');
    }

    private function revisores(): array
    {
        $areas = [Area::COORDINACION => 'Coordinación', Area::CONTABILIDAD => 'Contabilidad'];
        $sinNadie = array_filter($areas, fn (string $codigo) => $this->equipo($codigo)->isEmpty(), ARRAY_FILTER_USE_KEY);

        if ($sinNadie !== []) {
            return $this->cosa(false, 'Agrega a quien atenderá en '.Texto::enumerar($sinNadie), 'Coordinación revisa los documentos y hace los informes; Contabilidad verifica los pagos.',
                ['Agregar persona', 'user-plus', route('tramite.personal.areas.agregar', ['area' => array_key_first($sinNadie)])]);
        }

        $porSiepg = collect($areas)->keys()->every(fn (string $codigo) => $this->equipo($codigo)->every('porSiepg'));

        return $this->cosa(true, 'Coordinación y Contabilidad ya tienen quién las atienda', $porSiepg
            ? 'Entran con el área que tienen en SIEPG: no hay que agregarlos.'
            : 'Revisan los documentos, verifican los pagos y hacen los informes.');
    }

    private function secretaria(): array
    {
        return $this->equipo(Area::SECRETARIA)->isNotEmpty()
            ? $this->cosa(true, 'Secretaría Académica ya tiene quién la atienda', 'Recibe las solicitudes, genera las constancias y las entrega.')
            : $this->cosa(false, 'Agrega a quien atenderá en Secretaría Académica', 'Recibe las solicitudes y entrega las constancias: sin nadie, todo esperaría ahí.',
                ['Agregar persona', 'user-plus', route('tramite.personal.areas.agregar', ['area' => Area::SECRETARIA])]);
    }

    private function informes(): array
    {
        $anio = (int) now()->year;
        $areas = Area::query()->activas()->evaluadoras()->with('responsable')->get()->keyBy('codigo');
        $sinCoordinacion = ! $areas->get(Area::COORDINACION)?->quienFirma();
        $sinContabilidad = ! $areas->get(Area::CONTABILIDAD)?->quienFirma();
        $faltan = array_keys(array_filter([
            'los responsables de Coordinación y Contabilidad' => $sinCoordinacion && $sinContabilidad,
            'el responsable de Coordinación' => $sinCoordinacion && ! $sinContabilidad,
            'el responsable de Contabilidad' => $sinContabilidad && ! $sinCoordinacion,
            'el director' => Ajuste::valor(Ajuste::DIRECTOR_NOMBRE) === null,
            "el nombre del año {$anio}" => Ajuste::nombreDelAnio($anio) === null,
        ]));

        return $faltan === []
            ? $this->cosa(true, 'Los informes ya tienen todos sus datos', "El responsable de cada área, el director y el nombre del año {$anio}.")
            : $this->cosa(false, 'Completa lo que llevan los informes', (count($faltan) === 1 && ! str_starts_with($faltan[0], 'los ') ? 'Falta ' : 'Faltan ').Texto::enumerar($faltan).'.',
                ['Personal por área', 'users-group', route('tramite.personal.areas')]);
    }

    private function constancias(): array
    {
        $publicadas = Tipo::query()->disponibles()->get();
        $preparadas = Tipo::query()->count();

        return $publicadas->isNotEmpty()
            ? $this->cosa(true, $publicadas->count() === 1 ? 'Ya hay una constancia publicada' : 'Ya hay '.Texto::cuantos($publicadas->count(), 'constancia').' publicadas',
                Texto::enumerar($publicadas->map(fn (Tipo $tipo) => $tipo->corto)).'.')
            : $this->cosa(false, 'Publica las constancias', match ($preparadas) {
                0 => 'Todavía no hay ninguna creada.',
                1 => 'Hay una preparada y todavía no se puede pedir.',
                default => 'Hay '.Texto::cuantos($preparadas, 'preparada').' y todavía no se puede pedir ninguna.',
            }, ['Tipos de constancia', 'file-settings', route('tramite.personal.tipos')]);
    }

    /** @param  ?array{0: string, 1: string, 2: string}  $boton  [texto, ícono, dirección] */
    private function cosa(bool $lista, string $titulo, string $detalle, ?array $boton = null): array
    {
        return compact('lista', 'titulo', 'detalle', 'boton');
    }
}
