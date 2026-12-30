{{--
    Mis trámites, la primera vez: qué constancias puede pedir, qué necesita tener a la mano y cómo sigue el trámite.
    Usa $nombre (sus nombres de pila), $tipos (los disponibles, con requisitos y conceptoPago) y $cuentaNueva (cuenta-lista).
--}}
@php
    use App\Services\Tramite\Texto;
    use Illuminate\Support\HtmlString;

    $titulo = new HtmlString('<span class="saludo">Hola, ' . e($nombre) . '.</span> ¿Qué constancia necesitas?');
    $requisitos = $tipos->flatMap->requisitos->unique('codigo');
    $pasos = [
        ['file-plus', 'La pides aquí', 'Eliges tu pago y adjuntas los PDF'],
        ['building-community', 'La revisan tres oficinas', 'Secretaría, Coordinación y Contabilidad'],
        ['writing-sign', 'La firma el director', 'Te escribimos cuando esté lista'],
        ['id', 'La recoges', 'En Secretaría Académica, con tu DNI'],
    ];
@endphp
<x-tramite.pagina :titulo="$titulo" descripcion="Pídela desde aquí y mira en todo momento qué oficina la tiene." ilustra="estudiante">
    @include('tramite.livewire.estudiante.cuenta-lista')
    <div class="tramite-dos">
        <x-tramite.tarjeta titulo="Constancias que puedes pedir" cuerpo="pt-1 pb-4">
            <div class="tramite-pedidos">
                @foreach ($tipos as $tipo)
                    <div class="tramite-pedir">
                        <x-tramite.icon :name="$tipo->simbolo" />
                        <div class="que">
                            <div class="nombre">{{ $tipo->nombre }}</div>
                            <div class="detalle">{{ $tipo->descripcion }}</div>
                        </div>
                        <div class="precio">{{ Texto::soles($tipo->costo) }}</div>
                        <a href="{{ route('tramite.estudiante.nueva', ['tipo' => $tipo->getKey()]) }}" class="btn btn-sm btn-light-primary stretched-link"
                            aria-label="Pedir la {{ mb_strtolower($tipo->nombre) }}">Pedir<x-tramite.icon name="chevron-right" class="ti-fin" /></a>
                    </div>
                @endforeach
            </div>
        </x-tramite.tarjeta>
        <x-tramite.tarjeta titulo="Ten esto a la mano" cuerpo="pt-4">
            <ul class="tramite-a-la-mano">
                <li><x-tramite.icon name="credit-card" /><div>
                    <div class="nombre">Tu pago, ya validado</div>
                    <div class="detalle">Paga en el banco y registra el voucher en <a href="{{ route('plataforma.pago') }}" class="fw-semibold text-nowrap">Mis pagos</a>. Contabilidad lo valida.</div>
                </div></li>
                @foreach ($requisitos as $requisito)
                    <li><x-tramite.icon name="file-type-pdf" /><div>
                        <div class="nombre">{{ ucfirst(Texto::conArticulo($requisito->nombre, 'tu')) }}</div>
                        <div class="detalle">En PDF. {{ $requisito->descripcion }}</div>
                    </div></li>
                @endforeach
            </ul>
        </x-tramite.tarjeta>
    </div>
    <x-tramite.tarjeta titulo="Cómo sigue tu trámite" cuerpo="pt-4">
        <ol class="tramite-pasos explica" style="--columnas: {{ count($pasos) }}">
            @foreach ($pasos as [$icono, $paso, $detalle])
                <li>
                    <div class="tramite-paso-marca" aria-hidden="true"><x-tramite.icon :name="$icono" /></div>
                    <div class="tramite-paso-texto"><div class="tramite-paso-titulo">{{ $paso }}</div><div class="tramite-paso-quien">{{ $detalle }}</div></div>
                </li>
            @endforeach
        </ol>
    </x-tramite.tarjeta>
</x-tramite.pagina>
