{{-- El botón nombra lo que abre: «Corregir mi récord», «Ver mi trámite». --}}
@props(['href'])
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 26px;">
    <tr>
        <td style="border-radius:8px;background-color:#FFB80A;"><a href="{{ $href }}" target="_blank" style="display:inline-block;padding:14px 24px;font-size:16px;font-weight:600;color:#141414;text-decoration:none;">{{ $slot }}</a></td>
    </tr>
</table>
