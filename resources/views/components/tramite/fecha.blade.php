{{-- Una fecha: se lee como 15/12/2026 11:05 y la máquina la entiende. Uso: <x-tramite.fecha :de="$expediente->created_at" />  ·  hora: false para solo el día --}}
@props(['de', 'hora' => true])
@if ($de)<time {{ $attributes }} datetime="{{ $de->format($hora ? 'Y-m-d\TH:i' : 'Y-m-d') }}">{{ $de->format($hora ? 'd/m/Y H:i' : 'd/m/Y') }}</time>@else<span class="text-muted">—</span>@endif
