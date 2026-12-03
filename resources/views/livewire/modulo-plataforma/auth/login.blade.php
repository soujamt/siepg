{{-- Login de la Plataforma del Estudiante; la pantalla va en layouts.acceso --}}
<form class="form w-100" wire:submit.prevent="ingresar_plataforma" novalidate>
    <span class="badge badge-light fs-7 fw-semibold text-gray-800 px-4 py-2 mb-6">
        <span class="bullet bullet-dot bg-primary h-8px w-8px me-2"></span>
        Estudiantes
    </span>
    <h1 class="text-gray-900 fw-bolder fs-2qx mb-2">Inicia sesión</h1>
    <div class="text-gray-700 fw-semibold fs-6 mb-10">Con el correo con el que te registraste y tu contraseña.</div>

    {{-- El usuario del estudiante es el correo con el que se registró --}}
    <x-acceso.campo-correo campo="usuario" ejemplo="tucorreo@ejemplo.com" :error="$errors->first('usuario')" />
    <x-acceso.campo-clave campo="password" :error="$errors->first('password')" />

    @if (session()->has('message'))
        <x-acceso.aviso :mensaje="session('message')" />
    @endif

    <x-acceso.boton accion="ingresar_plataforma" />

    {{-- Admitidos sin usuario: el registro les crea la cuenta con su código de estudiante --}}
    <div class="text-center text-gray-700 fw-semibold fs-6 mt-6">
        ¿Aún no tienes cuenta?
        <a href="{{ route('posgrado.registro') }}" class="acceso-enlace">Regístrate con tu código de estudiante</a>
    </div>

    <div class="separator separator-dashed my-8"></div>

    <div class="text-center text-gray-700 fw-semibold fs-6">
        ¿Trabajas en la Escuela?
        <a href="{{ route('login') }}" class="acceso-enlace">Ingresa como personal</a>
    </div>
</form>
