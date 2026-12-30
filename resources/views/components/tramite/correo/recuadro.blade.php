{{--
    Lo que importa del correo, en un recuadro del color de su tono: lo que falta corregir o pagar, para recogerla, el motivo.
    Uso: <x-tramite.correo.recuadro tono="peligro" titulo="Lo que falta pagar"> … </x-tramite.correo.recuadro>
--}}
@props(['titulo', 'tono' => 'cerrado'])
@php
    [$fondo, $borde, $fuerte] = [
        'peligro' => ['#FCEEF1', '#F2C9D2', '#A5183A'],
        'exito' => ['#EAF5EE', '#C2E2CE', '#0B6E35'],
        'cerrado' => ['#F4F5F8', '#DBDFE8', '#4B5675'],
    ][$tono];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border-collapse:separate;">
    <tr>
        <td style="padding:18px 20px;border:1px solid {{ $borde }};border-radius:10px;background-color:{{ $fondo }};">
            <p style="margin:0 0 6px;font-size:14px;font-weight:600;color:{{ $fuerte }};">{{ $titulo }}</p>
            {{ $slot }}
        </td>
    </tr>
</table>
