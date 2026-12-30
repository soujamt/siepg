<?php

namespace App\Providers;

use App\Exceptions\Tramite\PaginasDeError;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Documento;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Informe;
use App\Models\Tramite\Tipo;
use App\Policies\Tramite\ConstanciaPolicy;
use App\Policies\Tramite\DocumentoPolicy;
use App\Policies\Tramite\ExpedientePolicy;
use App\Policies\Tramite\InformePolicy;
use App\Policies\Tramite\SeccionPolicy;
use App\Policies\Tramite\TipoPolicy;
use App\Services\Tramite\AreasDelUsuario;
use App\View\Composers\Tramite\LayoutEstudiante;
use App\View\Composers\Tramite\LayoutPersonal;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Registro del módulo de trámite documentario: políticas de acceso, secciones del personal,
 * middleware que Livewire debe repetir en sus peticiones y datos de los layouts.
 */
class TramiteServiceProvider extends ServiceProvider
{
    public const SECCIONES = ['personal', 'recepcion', 'evaluacion', 'reportes', 'administrar'];

    public function register(): void
    {
        $this->app->scoped(AreasDelUsuario::class);
    }

    public function boot(): void
    {
        Gate::policy(Expediente::class, ExpedientePolicy::class);
        Gate::policy(Documento::class, DocumentoPolicy::class);
        Gate::policy(Tipo::class, TipoPolicy::class);
        Gate::policy(Constancia::class, ConstanciaPolicy::class);
        Gate::policy(Informe::class, InformePolicy::class);

        foreach (self::SECCIONES as $seccion) {
            Gate::define("tramite.{$seccion}", [SeccionPolicy::class, $seccion]);
        }

        // Sin esto, en las peticiones de Livewire el guard vuelve a ser "web" y no hay usuario
        Livewire::addPersistentMiddleware([AccesoPersonal::class, AccesoEstudiante::class]);

        // Las páginas de error del módulo. De las demás de SIEPG sigue encargándose App\Exceptions\Handler
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $errores) {
            if ($errores instanceof Handler) {
                $errores->renderable(fn (HttpExceptionInterface $e, Request $request) => $this->app->make(PaginasDeError::class)($e, $request));
            }
        });

        View::composer('tramite.layouts.personal', LayoutPersonal::class);
        View::composer('tramite.layouts.estudiante', LayoutEstudiante::class);
    }
}
