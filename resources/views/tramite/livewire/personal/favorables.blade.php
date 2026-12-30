{{-- Lo que dijeron las dos oficinas: con eso Secretaría genera la constancia. Usa $expediente. --}}
@php
    use App\Enums\Tramite\ClaseInforme;

    $dicen = [ClaseInforme::NoAdeudo->value => 'no tiene deuda', ClaseInforme::Direccion->value => 'recomienda emitirla'];
@endphp
<ul class="tramite-lista">
    @foreach ($dicen as $clase => $dice)
        @if ($informe = $expediente->informes->where('clase', ClaseInforme::from($clase))->last())
            <li><x-tramite.icon name="circle-check" class="text-success" /><span><b>{{ $informe->area?->nombre }}:</b> {{ $dice }} · Informe N°&nbsp;{{ $informe->numero }}</span></li>
        @endif
    @endforeach
</ul>
