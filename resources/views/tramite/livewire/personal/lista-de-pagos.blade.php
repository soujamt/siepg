{{-- Sus pagos de enseñanza, plegados: $titulo es lo que se pulsa. Usa $pagos (PagosDeEnsenanza), $nuevos y $clase. --}}
@if ($pagos->todos()->isNotEmpty())
    <details class="tramite-mas {{ $clase }}" wire:ignore.self>
        <summary>{{ $titulo }}<x-tramite.icon name="chevron-down" /></summary>
        <x-tramite.pagos :pagos="$pagos->todos()" :nuevos="$nuevos" class="mt-3" />
    </details>
@endif
