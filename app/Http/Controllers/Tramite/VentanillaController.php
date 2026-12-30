<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Usuario;
use App\Services\Tramite\Ventanilla;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lo que pregunta el buscador de la barra (tramite-ventanilla.js), en JSON y sin guardar nada:
 *   sin nada    las preguntas que se hacen sin un nombre, con cuántos hay
 *   ?grupo=     los de una de ellas
 *   ?q=         los que coinciden con lo que se escribió
 */
class VentanillaController extends Controller
{
    public function __invoke(Request $request, Ventanilla $ventanilla): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();
        $grupo = $request->string('grupo')->toString();
        $texto = $request->string('q')->limit(80, '')->toString();

        if ($grupo !== '') {
            return response()->json($ventanilla->grupo($grupo, $usuario) ?? abort(404));
        }

        if (trim($texto) !== '') {
            return response()->json(['filas' => $ventanilla->buscar($texto, $usuario), 'nadie' => $ventanilla->siNoHayNadie($usuario)]);
        }

        return response()->json(['grupos' => $ventanilla->grupos($usuario)]);
    }
}
