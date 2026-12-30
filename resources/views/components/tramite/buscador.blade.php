{{--
    El buscador de una lista. Uso: <x-tramite.buscador wire:model.debounce.400ms="buscar" etiqueta="Buscar un expediente por código, DNI o nombre" placeholder="Código, DNI o nombre" />
--}}
@props(['etiqueta'])
@php($id = $attributes->get('id') ?? 'buscar')
<div class="tramite-buscar">
    <x-tramite.icon name="search" />
    <label class="visually-hidden" for="{{ $id }}">{{ $etiqueta }}</label>
    <input type="search" autocomplete="off" {{ $attributes->merge(['id' => $id, 'class' => 'form-control']) }} />
</div>
