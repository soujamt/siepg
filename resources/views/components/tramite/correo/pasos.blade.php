{{-- Qué hacer, numerado: los correos se leen por encima y los números se ven. :pasos es una lista de textos (HtmlString si llevan negrita). --}}
@props(['pasos', 'titulo' => 'Qué hacer'])
<p style="margin:0 0 10px;font-size:16px;font-weight:600;color:#071437;">{{ $titulo }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;border-collapse:collapse;">
    @foreach ($pasos as $paso)
        <tr>
            <td width="26" valign="top" style="padding:0 0 10px;font-size:16px;line-height:1.55;font-weight:600;color:#071437;">{{ $loop->iteration }}.</td>
            <td valign="top" style="padding:0 0 10px;font-size:16px;line-height:1.55;color:#252F4A;">{{ $paso }}</td>
        </tr>
    @endforeach
</table>
