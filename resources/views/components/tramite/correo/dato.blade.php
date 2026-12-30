{{-- Una fila de datos dentro de una tabla del correo. En el celular, el dato va debajo de su nombre. --}}
@props(['nombre'])
<tr class="correo-dato">
    <td width="92" valign="top" style="padding:5px 12px 5px 0;font-size:15px;color:#5F6982;">{{ $nombre }}</td>
    <td valign="top" style="padding:5px 0;font-size:16px;line-height:1.5;color:#071437;">{{ $slot }}</td>
</tr>
