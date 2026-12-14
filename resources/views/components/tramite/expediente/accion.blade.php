{{--
    Botón de una fila de expedientes (inicio y bandejas): dice el paso que el usuario puede dar, en azul; si no le
    toca ninguno, "Ver" en gris. Los dos abren el detalle.
    Uso: <x-tramite.expediente.accion :expediente="$expediente" desde="recepcion" />
--}}
@props(['expediente', 'desde'])
@php
    use App\Enums\Tramite\EstadoExpediente;
    use Illuminate\Support\Facades\Gate;
    $paso = match (true) {
        Gate::allows('recibir', $expediente) => 'Recibir',
        Gate::allows('emitir', $expediente) => 'Emitir',
        Gate::allows('firmar', $expediente) => 'Registrar firma',
        Gate::allows('entregar', $expediente) => 'Entregar',
        Gate::allows('revisar', $expediente) => 'Revisar',
        Gate::allows('revisarPagos', $expediente) && $expediente->estado === EstadoExpediente::RevisionPagos => 'Revisar pagos',
        Gate::allows('informar', $expediente) => 'Hacer informe',
        default => null,
    };
@endphp
<a href="{{ route('tramite.personal.expediente', [$expediente, 'desde' => $desde]) }}"
    class="btn btn-sm {{ $paso ? 'btn-primary' : 'btn-light btn-active-light-primary' }} fw-semibold d-inline-flex align-items-center gap-2 text-nowrap">
    {{ $paso ?? 'Ver' }}<x-tramite.icon name="chevron-right" />
</a>
