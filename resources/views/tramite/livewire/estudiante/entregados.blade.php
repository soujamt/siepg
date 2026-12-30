{{-- Los documentos que le pidieron en físico, para marcar los que ya dejó en la Escuela. Usa $pedido (Pedido). --}}
<div class="tramite-checks juntas en-columna">
    @foreach ($pedido->fisico as $codigo => $documento)
        <x-tramite.casilla wire:model.defer="entregados" value="{{ $codigo }}" :class="$errors->has('entregados') ? 'is-invalid' : ''">{{ $documento }}</x-tramite.casilla>
    @endforeach
</div>
<x-tramite.error campo="entregados" />
