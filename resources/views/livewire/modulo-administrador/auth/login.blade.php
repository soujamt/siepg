{{-- Login del personal; la pantalla va en layouts.acceso --}}
<form class="form w-100" wire:submit.prevent="ingresar" novalidate>
    <h1 class="text-gray-900 fw-bold fs-2qx mb-2">Ingreso del personal</h1>
    <p class="text-gray-700 fs-6 mb-10">Con tu correo institucional y tu contraseña.</p>

    <x-acceso.campo-correo campo="email" ejemplo="nombre_apellido@unu.edu.pe" :error="$errors->first('email')" />
    <x-acceso.campo-clave campo="password" :error="$errors->first('password')" />

    @if (session()->has('acceso'))
        <x-acceso.aviso :aviso="session('acceso')" />
    @endif

    <x-acceso.boton accion="ingresar" />

    <div class="separator separator-dashed my-8"></div>

    <div class="text-center text-gray-700 fs-6 acceso-ofrece">
        ¿Eres estudiante?
        <a href="{{ route('plataforma.login') }}" class="acceso-enlace">Ingresa a la Plataforma del Estudiante</a>
    </div>
</form>
