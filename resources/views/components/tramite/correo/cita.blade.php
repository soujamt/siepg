{{-- Las palabras de la oficina, tal como las escribió. --}}
@props(['texto'])
<p style="margin:0;font-size:16px;line-height:1.55;color:#071437;">«{!! nl2br(e(trim($texto))) !!}»</p>
