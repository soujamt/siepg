{{-- Una de sus solicitudes, en la tabla de Mis trámites: cuál es, por dónde va y qué puede hacer. Usa $expediente. --}}
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\AhoraEstudiante;
    use App\Services\Tramite\Pedido;
    use App\Services\Tramite\Ruta;

    $estado = $expediente->estado;
    $constancia = mb_strtolower($expediente->tipo->nombre);
    // Cuál oficina la revisa ya lo dice el avance
    $texto = match ($estado) {
        EstadoExpediente::Registrado => 'Enviada',
        EstadoExpediente::RevisionAcademica, EstadoExpediente::RevisionPagos => 'En revisión',
        default => null,
    };
    $ver = route('tramite.estudiante.expediente', $expediente);
    $corrigeAqui = $estado === EstadoExpediente::Observado && Pedido::de($expediente)?->fisico === [];
@endphp
<tr wire:key="solicitud-{{ $expediente->getKey() }}">
    <td class="principal">
        <div class="fw-semibold text-gray-900">{{ $expediente->tipo->nombre }}</div>
        <div class="text-muted fs-7 cifra"><span class="text-nowrap">{{ $expediente->codigo }}</span></div>
    </td>
    <td data-label="Pedida" class="cifra text-gray-800"><x-tramite.fecha :de="$expediente->created_at" :hora="false" /></td>
    <td data-label="Avance" class="bloque">
        <div class="tramite-avance">
            <div class="tramite-segmentos" aria-hidden="true">@foreach (Ruta::segmentos($expediente) as $clase)<span class="{{ $clase }}"></span>@endforeach</div>
            <div class="fs-7 text-gray-700">{{ AhoraEstudiante::avance($expediente) }}</div>
        </div>
    </td>
    <td data-label="Estado"><x-tramite.estado :estado="$estado" :texto="$texto" /></td>
    <td class="accion text-end">
        @if ($corrigeAqui)
            <x-tramite.boton color="light-danger" tamano="sm" icono="upload" wire:click="corregir({{ $expediente->getKey() }})" aria-label="Corregir tu {{ $constancia }}">Corregir</x-tramite.boton>
        @elseif (in_array($estado, [EstadoExpediente::Observado, EstadoExpediente::ConDeuda], true))
            <x-tramite.enlace :href="$ver" color="light-danger" tamano="sm" icono="arrow-right" aria-label="Ver qué hacer con tu {{ $constancia }}">Ver qué hacer</x-tramite.enlace>
        @else
            <x-tramite.enlace :href="$ver" tamano="sm" icono="eye" aria-label="Ver tu {{ $constancia }}">Ver</x-tramite.enlace>
        @endif
    </td>
</tr>
