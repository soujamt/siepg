@extends('tramite.correos.layout')

@section('resumen', "{$area} observó tu expediente {$expediente->codigo}. Corrige lo indicado desde la plataforma.")

@section('contenido')
    <p style="margin: 0 0 16px;">
        {{ $area }} revisó tu expediente <strong>{{ $expediente->codigo }}</strong> ({{ $tipo }})
        y encontró algo que debes corregir:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td style="background-color: #FFEEF3; border-left: 4px solid #F8285A; border-radius: 8px; padding: 16px; color: #252F4A;">
                {!! nl2br(e($observacion)) !!}
            </td>
        </tr>
    </table>

    <p style="margin: 16px 0 0;">
        @if (str_contains($observacion, \App\Services\Tramite\CarpetaDeIngreso::AVISO))
            <strong>Qué hacer:</strong> entrega los documentos en la Escuela de Posgrado; luego ingresa a la plataforma, abre tu
            expediente y avisa con un comentario que ya los entregaste. Si te pidieron corregir un archivo, adjúntalo ahí mismo.
        @else
            <strong>Qué hacer:</strong> ingresa a la plataforma, abre tu expediente y adjunta el documento corregido.
        @endif
        {{ $area }} lo revisará otra vez y tu trámite seguirá su curso.
    </p>
@endsection

@section('boton', 'Ir a la plataforma')
