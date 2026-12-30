<?php

namespace App\Http\Livewire\ModuloInscripcion;

use App\Models\Inscripcion;
use Livewire\Component;

class Gracias extends Component
{
    public $id_inscripcion; // Este es el id de la inscripcion que realizo su inscripcion
    public $inscripcion; // Este es el objeto de la inscripcion que realizo su inscripcion
    public $ver_ficha = false; // Quien ya estaba registrado no ve aqui su ficha: le llega a su correo

    public function mount()
    {
        $this->inscripcion = Inscripcion::find($this->id_inscripcion);
    }

    // La pagina no tiene campos: desde el navegador no se puede cambiar de quien es la ficha
    public function updating($name, $value)
    {
        abort(403);
    }

    public function descargar_pdf()
    {
        abort_unless($this->ver_ficha, 403);

        return response()->download($this->inscripcion->inscripcion_ficha_url);
    }

    public function render()
    {
        return view('livewire.modulo-inscripcion.gracias');
    }
}
