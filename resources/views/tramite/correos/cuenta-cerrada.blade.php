{{-- Se cerró la cuenta que creó: por qué, qué pasa con sus solicitudes y sus pagos, y a quién escribir si es un error. Sin botón: ya no puede ingresar. --}}
@extends('tramite.correos.layout')
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Texto;

    $varios = count($anulados) > 1;
    $codigos = Texto::enumerar(array_map(fn (string $codigo) => '<span style="white-space:nowrap;">' . e($codigo) . '</span>', $anulados));
@endphp

@section('resumen', 'Los datos no coinciden con los documentos de tu solicitud.')

@section('contenido')
    <x-tramite.correo.parrafo>Comparamos los datos de tu cuenta con los documentos de tu solicitud de <b style="font-weight:600;">{{ $constancia }}</b> y no coinciden. Ya no puedes ingresar, y {{ $varios ? 'los expedientes' : 'el expediente' }} {!! $codigos !!} {{ $varios ? 'se anularon' : 'se anuló' }}.</x-tramite.correo.parrafo>

    <x-tramite.correo.recuadro titulo="El motivo">
        <x-tramite.correo.cita :texto="$motivo" />
    </x-tramite.correo.recuadro>

    <x-tramite.correo.parrafo><b style="font-weight:600;color:#071437;">¿Es un error, o adjuntaste el récord equivocado?</b> Escribe a <x-tramite.correo.enlace :correo="Contacto::MESA_DE_PARTES" /> y lo vemos contigo. {{ $varios ? 'Tus pagos siguen registrados.' : "Tu pago de {$monto} sigue registrado." }}</x-tramite.correo.parrafo>
@endsection
