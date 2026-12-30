{{-- Lo que alguien escribió, tal cual, y quién y cuándo. Uso: <x-tramite.cita quien="Coordinación Académica" :cuando="$fecha">{{ $texto }}</x-tramite.cita> --}}
@props(['quien', 'cuando' => null])
<figure {{ $attributes->class(['tramite-cita']) }}><blockquote>«{{ $slot }}»</blockquote><figcaption>{{ $quien }}@if ($cuando)&nbsp;· <x-tramite.fecha :de="$cuando" />@endif</figcaption></figure>
