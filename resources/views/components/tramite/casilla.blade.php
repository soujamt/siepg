{{--
    Una casilla (o una opción, con type="radio") con su texto. Uso:
      <x-tramite.casilla wire:model.defer="documentos" value="record">Récord académico</x-tramite.casilla>
    dato: una segunda línea, más tenue · borde: en su recuadro, para elegir entre varias · al-borde: sin sangría, alineada con los campos
    del formulario.
--}}
@props(['dato' => null, 'borde' => false, 'alBorde' => false])
<label @class(['tramite-check', 'con-borde' => $borde, 'al-borde' => $alBorde])>
    <input {{ $attributes->class(['form-check-input'])->merge(['type' => 'checkbox']) }} />
    <span class="texto">{{ $slot }}@if (filled($dato))<span class="dato d-block cifra">{{ $dato }}</span>@endif</span>
</label>
