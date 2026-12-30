{{-- El error de validación de un campo, si lo tiene. Uso: <x-tramite.error campo="observacion" /> --}}
@props(['campo'])
@error($campo)
    <p {{ $attributes->class(['tramite-doc-error'])->merge(['id' => Str::slug($campo).'-error']) }} role="alert"><x-tramite.icon name="alert-circle" /><span>{{ $message }}</span></p>
@enderror
