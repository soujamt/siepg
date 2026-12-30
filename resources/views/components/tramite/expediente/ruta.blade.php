{{--
    La ruta del expediente (las 7 etapas de App\Services\Tramite\Ruta) y, en el pie de la misma tarjeta, lo que le toca a quien la
    mira o el resultado de lo que acaba de hacer: el contenido, que es una <x-tramite.alerta>.

    Uso: <x-tramite.expediente.ruta :expediente="$expediente" :situacion="$situacion" :avanza="$avanza">…</x-tramite.expediente.ruta>
    avanza: acaba de llegar a esta etapa y se le ve llegar.

    Cada etapa lleva su marca (el check, el «!», el círculo tachado o su ícono), quién la hace y cuándo. En el celular quedan
    las marcas y la etapa de ahora; «Ver todos» abre la lista (tramite-teclado.js). Usa evaluaciones.area.
--}}
@props(['expediente', 'situacion', 'avanza' => false])
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\Ruta;

    $estado = $expediente->estado;
    $actual = Ruta::etapa($expediente);
    $fechas = Ruta::fechas($expediente);
    $anulado = $estado === EstadoExpediente::Anulado;
    $claseActual = match ($estado) {
        EstadoExpediente::Anulado => 'anulado',
        EstadoExpediente::Observado, EstadoExpediente::ConDeuda => 'observado',
        default => 'actual',
    };
    $clase = fn (int $n) => match (true) {
        $n === $actual => $claseActual,
        $n < $actual || $fechas[$n] !== null => 'hecho',
        default => $anulado ? 'nunca' : 'pendiente',
    };
    $signos = ['hecho' => 'exito', 'observado' => 'peligro', 'anulado' => 'cerrado'];
    $ultima = min($actual, count(Ruta::ETAPAS) - 1);
@endphp
<div class="card tramite-ruta mb-6 mb-xl-8">
    <div class="card-body">
        <div data-ruta>
            <ol @class(['tramite-pasos ruta', 'avanza' => $avanza]) id="ruta" aria-label="Ruta del expediente">
                @foreach (Ruta::ETAPAS as $n => [$nombre, $oficina, $icono])
                    @php($suya = $clase($n))
                    <li class="{{ $suya }}" data-paso="{{ $n + 1 }}" @if (in_array($suya, ['actual', 'observado'], true)) aria-current="step" @endif>
                        <div class="tramite-paso-marca" aria-hidden="true">
                            @if (isset($signos[$suya]))
                                <x-tramite.signo :tipo="$signos[$suya]" />
                            @else
                                <x-tramite.icon :name="$icono" />
                            @endif
                        </div>
                        <div class="tramite-paso-texto">
                            <div class="tramite-paso-titulo"><span class="visually-hidden">Paso {{ $n + 1 }}: </span><span data-titulo>{{ $nombre }}</span></div>
                            <div class="tramite-paso-quien"><span data-oficina>{{ Str::remove(' Académica', $oficina) }}</span>
                                @if ($n === $actual)
                                    <span class="pastilla">{{ $situacion->pildora }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="tramite-paso-cuando">
                            @if ($suya === 'hecho')
                                <span class="visually-hidden">Hecho: </span>{{ $fechas[$n]?->format('d/m') }} <span class="hora">{{ $fechas[$n]?->format('H:i') }}</span>
                            @elseif ($suya === 'anulado')
                                {{ $expediente->anulado_at?->format('d/m') }} <span class="hora">{{ $expediente->anulado_at?->format('H:i') }}</span>
                            @elseif ($n === $actual)
                                {{ $situacion->desde }}
                            @else
                                <span class="visually-hidden">{{ $anulado ? 'Ya no se hará' : 'Pendiente' }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="tramite-pasos-resumen" data-resumen>
                <div class="tramite-resumen-ahora {{ $clase($ultima) }}" aria-hidden="true" data-r-ahora>
                    <div class="tramite-paso-titulo" data-r-titulo>{{ Ruta::ETAPAS[$ultima][0] }}</div>
                    <div class="tramite-resumen-estado" data-r-estado>
                        @if ($estado === EstadoExpediente::Entregado)
                            Hecho · {{ $expediente->entregado_at?->format('d/m H:i') }}
                        @else
                            {{ $situacion->pildora }} · {{ $anulado ? $expediente->anulado_at?->format('d/m H:i') : $situacion->desde }}
                        @endif
                    </div>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0 fw-semibold" aria-controls="ruta" aria-expanded="false" data-ver-pasos><span>Ver todos</span><span class="visually-hidden"> los pasos</span><x-tramite.icon name="chevron-down" class="ti-fin" /></button>
            </div>
        </div>
    </div>
    <div class="card-footer tramite-te-toca">{{ $slot }}</div>
</div>
