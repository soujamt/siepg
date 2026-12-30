{{--
    Una oficina le pidió corregir sus PDF, traer documentos en físico o las dos cosas. Los que se traen no se suben: por eso van
    aparte, con la dirección. Usa $pedido (App\Services\Tramite\Pedido).
--}}
@extends('tramite.correos.layout')
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\HtmlString;

    $nombres = $pedido->requisitos->pluck('nombre')->all();
    $lo = count($pedido->fisico) === 1 ? 'lo' : 'los';
    $negrita = fn (string $texto) => '<b style="font-weight:600;">' . e($texto) . '</b>';
    $pasos = [
        "Entréga{$lo} en físico en la {$firma} de la Escuela de Posgrado: " . Contacto::DIRECCION . '.',
        new HtmlString($pedido->soloFisico()
            ? 'Entra a tu trámite y pulsa ' . $negrita("Ya {$lo} entregué") . '.'
            : 'Entra a tu trámite, pulsa ' . $negrita('Corregir ahora') . ' y envía juntos ' . e($pedido->queCorregir()) . ' y el aviso de lo que entregaste.'),
    ];
@endphp

@section('resumen', $pedido->soloFisico()
    ? "Entréga{$lo} en físico en la Escuela de Posgrado. No hace falta que {$lo} subas."
    : 'Lo demás de tu solicitud queda igual y no pagas de nuevo.')

@section('contenido')
    <x-tramite.correo.parrafo>
        Revisamos tu solicitud de <b style="font-weight:600;">{{ $constancia }}</b>, expediente <span style="white-space:nowrap;">{{ $expediente->codigo }}</span>{{ $pedido->soloFisico() ? '.' : ', y falta corregir algo.' }}
        @if ($pedido->soloFisico())
            {{ $pedido->texto ?: 'Para seguir, falta completar tu carpeta de ingreso.' }}
        @endif
    </x-tramite.correo.parrafo>

    @unless ($pedido->soloFisico())
        <x-tramite.correo.recuadro tono="peligro" titulo="Lo que tienes que corregir">
            <x-tramite.correo.cita :texto="$pedido->texto" />
        </x-tramite.correo.recuadro>
    @endunless

    @if ($pedido->fisico !== [])
        <x-tramite.correo.recuadro tono="peligro" titulo="Lo que tienes que traer">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                @foreach ($pedido->fisico as $documento)
                    <tr>
                        <td width="18" valign="top" style="padding:3px 0;font-size:16px;line-height:1.5;color:#071437;">•</td>
                        <td valign="top" style="padding:3px 0;font-size:16px;line-height:1.5;color:#071437;">{{ $documento }}</td>
                    </tr>
                @endforeach
            </table>
        </x-tramite.correo.recuadro>
        <x-tramite.correo.pasos :pasos="$pasos" />
    @else
        <x-tramite.correo.parrafo>
            {{ $nombres ? 'Súbel' . Texto::terminacion($nombres) . ' en PDF desde tu trámite.' : 'Corrígelo desde tu trámite.' }} Lo demás de tu solicitud queda igual y no pagas de nuevo.
        </x-tramite.correo.parrafo>
    @endif

    <x-tramite.correo.boton :href="$enlace">{{ $boton }}</x-tramite.correo.boton>
@endsection
