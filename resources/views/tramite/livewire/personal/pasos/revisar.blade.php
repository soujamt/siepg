{{-- Coordinación: aprobar la revisión académica u observar. Si ya respondieron, con lo que pidió y lo que le mandaron o avisaron. --}}
@php
    use App\Enums\Tramite\AccionMovimiento;
    use App\Enums\Tramite\EstadoEvaluacion;
    use App\Models\Tramite\Area;
    use App\Services\Tramite\Texto;

    $respondio = $ultimo?->accion === AccionMovimiento::Subsanar && $pedido;
    $entrego = $respondio ? count($pedido->entregados()) : 0;
    $envio = $respondio ? $pedido->enviados()->pluck('requisito.nombre') : collect();
    // Si lo observó al hacer el informe, Contabilidad ya revisó sus pagos: aprobar lo devuelve al informe
    $pagosListos = $expediente->revisionDe(Area::CONTABILIDAD)?->estado === EstadoEvaluacion::Conforme;
    $despues = $pagosListos ? 'sigue el informe para Dirección' : 'pasa a Contabilidad';

    $titulo = match (true) {
        ! $respondio => 'Revisa ' . Texto::enumerar($expediente->requisitosPedidos()->map(fn ($r) => Texto::conArticulo($r->nombre))),
        $envio->isEmpty() && $entrego > 0 => "{$corto} avisó que entregó " . ($entrego === 1 ? 'el documento' : 'los documentos'),
        $envio->isEmpty() => "{$corto} respondió lo que observaste",
        default => "{$corto} corrigió lo que observaste",
    };
    $texto = match (true) {
        ! $respondio => 'Si apruebas, ' . $despues . '. Si algo falta, obsérvalo: ' . (\App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente) ? "a {$corto} le llega por correo." : "{$corto} lo verá en su trámite."),
        $entrego > 0 => 'Comprueba ' . ($envio->isEmpty() ? '' : Texto::enumerar($envio->map(fn ($n) => Texto::conArticulo($n))) . ' y ')
            . ($entrego === 1 ? 'que lo tengas en su carpeta de ingreso. Si está completo, aprueba: ' : 'que los tengas en su carpeta de ingreso. Si están completos, aprueba: ') . $despues . '.',
        default => 'Comprueba ' . ($envio->isEmpty() ? 'lo que respondió' : Texto::enumerar($envio->map(fn ($n) => Texto::conArticulo($n))) . ' que envió') . '. Si apruebas, ' . $despues . '.',
    };
@endphp
<x-tramite.alerta tono="turno" icono="school" :titulo="$titulo" :texto="$texto" wire:key="{{ $clave }}">
    @if ($respondio)
        <x-slot name="cuerpo">@include('tramite.livewire.personal.aviso-estudiante')</x-slot>
    @endif
    <x-slot name="acciones">
        <x-tramite.boton color="light-danger" icono="message-report" wire:click="abrir('observar')">Observar</x-tramite.boton>
        <x-tramite.boton-pregunta accion="aprobar" icono="circle-check" cargando="Aprobando…" pregunta="¿Aprobar la revisión académica?"
            :texto="$pagosListos ? 'Contabilidad ya revisó sus pagos: sigue el informe para Dirección.' : 'Pasará a Contabilidad para la revisión de pagos.'"
            si="Sí, aprobar">{{ $pagosListos ? 'Aprobar y hacer el informe' : 'Aprobar y enviar a Contabilidad' }}</x-tramite.boton-pregunta>
    </x-slot>
</x-tramite.alerta>
