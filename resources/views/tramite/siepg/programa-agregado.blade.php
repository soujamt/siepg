{{--
    En «Mi perfil» de la Plataforma: el programa de quien creó su cuenta para sus trámites, que lo dijo al registrarse.
    Uso: @include('tramite.siepg.programa-agregado')
--}}
{{ \App\Services\Tramite\Estudios::dePersona($persona->id_persona)->first()?->nombre() ?? 'No registrado' }}
