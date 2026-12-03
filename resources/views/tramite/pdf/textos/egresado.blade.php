{{-- Constancia de egresado. Variables: ver App\Services\Tramite\ConstanciaPdf::datos() --}}
<strong>{{ $estudiante }}</strong>, {{ $identificacion }}, ingresó {{ $programa['a'] }}
<strong>{{ $programa['nombre'] }}</strong> de la Escuela de Posgrado de la Universidad Nacional de
Ucayali{{ $admision ? " en el proceso de {$admision}" : '' }} y ha culminado satisfactoriamente su plan de estudios, por lo que tiene la condición de <strong>EGRESAD{{ mb_strtoupper($o) }}</strong>.
