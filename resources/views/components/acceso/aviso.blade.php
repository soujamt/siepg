{{--
    Lo que hay que saber antes de seguir, con el sello de las alertas del trámite: por qué no pudo ingresar o que ya puede.
    tono: peligro (entre la contraseña y el botón, donde está mirando) o exito (arriba, si acaba de cambiar su contraseña)
    aviso: ['titulo' => …, 'texto' => …]
--}}
@props(['aviso', 'tono' => 'peligro'])
<div {{ $attributes->class(['acceso-aviso', 'exito' => $tono === 'exito']) }} role="{{ $tono === 'exito' ? 'status' : 'alert' }}">
    <span class="acceso-aviso-sello" aria-hidden="true"><x-tramite.signo :tipo="$tono" /></span>
    <div><b>{{ $aviso['titulo'] }}</b><span>{{ $aviso['texto'] }}</span></div>
</div>
