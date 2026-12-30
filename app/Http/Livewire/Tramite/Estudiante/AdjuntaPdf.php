<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Models\Tramite\Requisito;
use App\Services\Tramite\ProblemaDeArchivo;
use App\Services\Tramite\Texto;
use Illuminate\Support\Collection;
use Livewire\WithFileUploads;

/**
 * Los PDF que adjunta el estudiante, uno por requisito, cada uno en su fila (x-tramite.archivo).
 *
 * Un archivo que no sirve se dice en su misma fila, con la forma de arreglarlo, y el documento sigue faltando hasta que elija otro. Se
 * revisa al elegirlo, para que no espere a que suba, y ya subido. Mientras sube, todo pasa en el navegador (tramite.js).
 */
trait AdjuntaPdf
{
    use WithFileUploads {
        startUpload as private pedirLaSubida;
    }

    /** @var array<string, \Livewire\TemporaryUploadedFile|null> código del requisito => PDF */
    public array $archivos = [];

    /** @var array<string, array{archivo: string, problema: string, arreglo: string, corto: string}> código => por qué no sirvió el último que eligió */
    public array $problemas = [];

    /** @return Collection<int, Requisito> los documentos que puede adjuntar ahora */
    abstract protected function porAdjuntar(): Collection;

    /** Livewire lo llama antes de subir el archivo, con su nombre y su peso. Si no sirve, no se sube. */
    public function startUpload($nombre, $archivo, $varios): void
    {
        $requisito = $this->requisitoDe($nombre);

        if ($requisito === null) {
            $this->emit('upload:errored', $nombre)->self();

            return;
        }

        $elegido = (string) ($archivo[0]['name'] ?? '');

        if ($problema = ProblemaDeArchivo::alElegirlo($requisito, $elegido, (int) ($archivo[0]['size'] ?? 0))) {
            $this->emit('upload:errored', $nombre)->self();
            $this->noSirve($requisito, $problema, $elegido);

            return;
        }

        $this->pedirLaSubida($nombre, $archivo, $varios);
    }

    /** Livewire lo llama si el servidor no aceptó el archivo o la subida se cortó. */
    public function uploadErrored($nombre, $errores, $varios): void
    {
        $this->emit('upload:errored', $nombre)->self();

        if ($requisito = $this->requisitoDe($nombre)) {
            $this->noSirve($requisito, ProblemaDeArchivo::noSubio());
        }
    }

    public function updatedArchivos($archivo, ?string $codigo = null): void
    {
        $requisito = $this->requisitoDe("archivos.{$codigo}");

        if ($requisito === null) {
            $this->archivos = array_intersect_key($this->archivos, array_flip($this->porAdjuntar()->pluck('codigo')->all()));

            return;
        }

        if ($problema = ProblemaDeArchivo::en($requisito, $archivo)) {
            $this->noSirve($requisito, $problema, is_object($archivo) ? $archivo->getClientOriginalName() : '');

            return;
        }

        unset($this->problemas[$codigo]);
        $this->resetErrorBag("archivos.{$codigo}");
    }

    /** Solo donde el documento es opcional: lo que se adjuntó en la fila equivocada. */
    public function quitarArchivo(string $codigo): void
    {
        unset($this->archivos[$codigo], $this->problemas[$codigo]);
        $this->resetErrorBag("archivos.{$codigo}");
    }

    private function requisitoDe(string $nombre): ?Requisito
    {
        return str_starts_with($nombre, 'archivos.') ? $this->porAdjuntar()->firstWhere('codigo', substr($nombre, strlen('archivos.'))) : null;
    }

    /** El que hubiera antes se queda fuera: lo iba a reemplazar. */
    private function noSirve(Requisito $requisito, ProblemaDeArchivo $problema, string $archivo = ''): void
    {
        unset($this->archivos[$requisito->codigo]);
        $this->problemas[$requisito->codigo] = $problema->deArchivo($archivo);
        $this->resetErrorBag("archivos.{$requisito->codigo}");
    }

    /** @return Collection<int, Requisito> los que todavía no tienen su PDF */
    private function sinAdjuntar(): Collection
    {
        return $this->porAdjuntar()->reject(fn (Requisito $requisito) => isset($this->archivos[$requisito->codigo]))->values();
    }

    /** "adjunta tu solicitud simple y tu récord académico" o, si eligió uno que no sirve, "cambia el récord académico". Vacío si no falta nada. */
    private function loQueFaltaAdjuntar(): string
    {
        [$cambiar, $adjuntar] = $this->sinAdjuntar()->partition(fn (Requisito $requisito) => isset($this->problemas[$requisito->codigo]));

        return Texto::enumerar(array_filter([
            $cambiar->isEmpty() ? '' : 'cambia '.Texto::enumerar($cambiar->map(fn (Requisito $r) => Texto::conArticulo($r->nombre))),
            $adjuntar->isEmpty() ? '' : 'adjunta '.Texto::enumerar($adjuntar->map(fn (Requisito $r) => Texto::conArticulo($r->nombre, 'tu'))),
        ]));
    }
}
