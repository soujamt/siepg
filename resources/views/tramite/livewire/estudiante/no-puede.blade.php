{{--
    Todavía no puede pedir ninguna constancia: por qué y qué puede hacer mientras tanto.
    $porque: 'sin-constancias' (la Escuela no publica ninguna) o 'no-admitido' (no tiene ningún programa) · $regresa: el botón de volver
--}}
@php
    use App\Models\Inscripcion;
    use App\Services\Tramite\Contacto;
    use Illuminate\Support\HtmlString;

    $correo = '<a href="mailto:' . Contacto::MESA_DE_PARTES . '" class="tramite-enlace">' . Contacto::MESA_DE_PARTES . '</a>';
    // Quien se inscribió a la admisión puede ver cómo va; si no, solo le queda su plataforma
    $postula = $porque === 'no-admitido' && Inscripcion::query()->where('id_persona', auth()->user()->id_persona)->exists();
@endphp
@if ($porque === 'sin-constancias')
    <x-tramite.mensaje icono="file-certificate" titulo="Todavía no se pueden pedir constancias en línea"
        :texto="new HtmlString('La Escuela de Posgrado aún no publica ninguna. Mientras tanto, pídela en Secretaría Académica o escribe a ' . $correo . '.')">
        @if ($regresa ?? false)
            <x-tramite.enlace :href="route('tramite.estudiante.inicio')" icono="arrow-left">Volver a Mis trámites</x-tramite.enlace>
        @endif
    </x-tramite.mensaje>
@else
    <x-tramite.mensaje icono="school" titulo="Podrás pedirlas cuando te admitan"
        :texto="'Las constancias son para quienes ya fueron admitidos en un programa de la Escuela de Posgrado.' . ($postula ? ' Tu postulación sigue su curso en la Plataforma.' : '')">
        @if ($postula)
            <x-tramite.enlace :href="route('plataforma.admision')" icono="arrow-right" color="light-primary">Ver mi postulación</x-tramite.enlace>
        @else
            <x-tramite.enlace :href="route('plataforma.inicio')" icono="arrow-left">Volver a la Plataforma</x-tramite.enlace>
        @endif
        <x-slot name="nota">¿Ya estudiaste en la Escuela y necesitas esa constancia?<br><a class="tramite-enlace text-nowrap" href="{{ route('tramite.estudiante.nueva', ['programa' => 'otro']) }}">Agrega tu programa</a></x-slot>
    </x-tramite.mensaje>
@endif
