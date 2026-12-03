{{-- Login del personal; la pantalla va en layouts.acceso --}}
<form class="form w-100" wire:submit.prevent="ingresar" novalidate>
    <span class="badge badge-light fs-7 fw-semibold text-gray-800 px-4 py-2 mb-6">
        <span class="bullet bullet-dot bg-primary h-8px w-8px me-2"></span>
        Personal de la Escuela
    </span>
    <h1 class="text-gray-900 fw-bolder fs-2qx mb-2">Inicia sesión</h1>
    <div class="text-gray-700 fw-semibold fs-6 mb-10">Con tu correo institucional y tu contraseña.</div>

    <x-acceso.campo-correo campo="email" ejemplo="nombre_apellido@unu.edu.pe" :error="$errors->first('email')" />
    <x-acceso.campo-clave campo="password" :error="$errors->first('password')" />

    @if (session()->has('message'))
        <x-acceso.aviso :mensaje="session('message')" />
    @endif

    <x-acceso.boton accion="ingresar" />

    <div class="separator separator-dashed my-8"></div>

    <div class="text-center text-gray-700 fw-semibold fs-6">
        ¿Eres estudiante?
        <a href="{{ route('plataforma.login') }}" class="acceso-enlace">Ingresa a la Plataforma del Estudiante</a>
    </div>
</form>
