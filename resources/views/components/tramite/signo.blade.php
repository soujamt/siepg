{{--
    Los signos de las alertas y de la ruta: el check de lo que salió bien, el «!» de lo que necesita atención y el círculo
    tachado de lo que se anuló. Van dibujados, no con la fuente de íconos: son más gruesos y el check se traza al aparecer.
    Son los mismos de tramite.js (confirmaciones). Uso: <x-tramite.signo tipo="exito" />  (exito, peligro o cerrado)
--}}
@props(['tipo'])
@switch($tipo)
    @case('exito')
        <svg viewBox="0 0 24 24"><path pathLength="1" d="M5.4 12.9l4.3 4.2L18.7 7.8" /></svg>
    @break

    @case('peligro')
        <svg viewBox="0 0 24 24"><path d="M12 5.7v8.1" /><path d="M12 18.2v.01" /></svg>
    @break

    @default
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="7.8" /><path d="M6.5 6.5l11 11" /></svg>
@endswitch
