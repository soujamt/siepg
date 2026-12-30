{{-- Login de la Plataforma del Estudiante; la pantalla va en layouts.acceso --}}
<form class="form w-100" wire:submit.prevent="ingresar_plataforma" novalidate>
    <h1 class="text-gray-900 fw-bold fs-2qx mb-2">Ingreso de estudiantes</h1>
    <p class="text-gray-700 fs-6 {{ session()->has('acceso-listo') ? 'mb-7' : 'mb-10' }}">Con el correo con el que te registraste y tu contraseña.</p>

    {{-- Acaba de cambiar su contraseña --}}
    @if (session()->has('acceso-listo'))
        <x-acceso.aviso tono="exito" :aviso="session('acceso-listo')" />
    @endif

    {{-- El usuario del estudiante es el correo con el que se registró --}}
    <x-acceso.campo-correo campo="usuario" ejemplo="tucorreo@ejemplo.com" :error="$errors->first('usuario')" />
    <x-acceso.campo-clave campo="password" :error="$errors->first('password')">
        <a href="{{ route('tramite.cuenta.olvide') }}" class="acceso-enlace">Olvidé mi contraseña</a>
    </x-acceso.campo-clave>

    @if (session()->has('acceso'))
        <x-acceso.aviso :aviso="session('acceso')" />
    @endif

    <x-acceso.boton accion="ingresar_plataforma" />

    {{-- El registro corto del trámite: para quien estudió en la Escuela y no tiene cuenta --}}
    <div class="text-center text-gray-700 fs-6 acceso-ofrece mt-6">
        ¿Aún no tienes cuenta?
        <a href="{{ route('tramite.cuenta.nueva') }}" class="acceso-enlace">Crea tu cuenta</a>
    </div>

    <div class="separator separator-dashed my-8"></div>

    <div class="text-center text-gray-700 fs-6 acceso-ofrece">
        ¿Trabajas en la Escuela?
        <a href="{{ route('login') }}" class="acceso-enlace">Ingresa como personal</a>
    </div>
</form>
