{{-- La última deuda que Contabilidad le informó: el total y, debajo, ciclo por ciclo. Es un <dd>. Usa $expediente. --}}
@php
    use App\Services\Tramite\Saldo;
    use App\Services\Tramite\Texto;

    $saldo = Saldo::de($expediente);
@endphp
<dd class="cifra">{{ $saldo->monto('No se anotó') }}
    @if ($saldo->ciclos)
        <div class="tramite-aclara">{{ implode(' · ', array_map(fn (array $fila) => $fila['ciclo'] . ' ' . Texto::soles($fila['saldo']), $saldo->ciclos)) }}</div>
    @endif</dd>
