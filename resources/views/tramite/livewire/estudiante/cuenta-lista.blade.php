{{-- Acaba de crear su cuenta: con qué ingresará la próxima vez. Usa $cuentaNueva, su correo, o null si no es el caso. --}}
@if ($cuentaNueva)
    @php
        $texto = new \Illuminate\Support\HtmlString('Desde ahora ingresas con <b class="text-break">' . e($cuentaNueva) . '</b> y la contraseña que elegiste.');
    @endphp
    <x-tramite.alerta tono="exito" titulo="Tu cuenta está lista" :texto="$texto" reciente class="mb-6 mb-xl-8" />
@endif
