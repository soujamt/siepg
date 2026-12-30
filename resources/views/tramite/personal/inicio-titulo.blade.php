{{-- El título de la ruta en el inicio, según cuántos hay en trámite. Usa $enTramite --}}
@switch ($enTramite)
    @case (0) No hay ninguno en trámite @break
    @case (1) Dónde está el que hay en trámite @break
    @default Dónde están los {{ $enTramite }} en trámite
@endswitch
