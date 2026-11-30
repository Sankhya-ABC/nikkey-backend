<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe a rota aos perfis informados. Uso: ->middleware('perfil:ADMIN') ou 'perfil:ADMIN,COMMON'.
 */
class EnsurePerfil
{
    public function handle(Request $request, Closure $next, string ...$perfis): Response
    {
        $user = $request->user();
        $perfil = strtoupper($user?->tipoUsuario?->descricao ?? '');

        if (!$user || !in_array($perfil, array_map('strtoupper', $perfis), true)) {
            return response()->json(['message' => 'Acesso não permitido para este perfil.'], 403);
        }

        return $next($request);
    }
}
