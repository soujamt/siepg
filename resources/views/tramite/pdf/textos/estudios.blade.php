{{-- Constancia de estudios. Variables: ver App\Services\Tramite\ConstanciaPdf::datos() --}}
<strong>{{ $estudiante }}</strong>, {{ $identificacion }}, ha realizado estudios {{ $programa['en'] }}
<strong>{{ $programa['nombre'] }}</strong> de la Escuela de Posgrado de la Universidad Nacional de
Ucayali{{ $admision ? ", habiendo ingresado en el proceso de {$admision}" : '' }}.
