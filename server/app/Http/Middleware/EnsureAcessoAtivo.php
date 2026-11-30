<?php

namespace App\Http\Middleware;

use App\Support\AcessoCliente;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloqueia a cada requisição o usuário desativado e o cliente sem contrato vigente
 * (o token emitido antes do bloqueio deixa de valer).
 */
class EnsureAcessoAtivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($motivo = AcessoCliente::motivoBloqueio($user))) {
            $user->currentAccessToken()?->delete();
            return response()->json(['message' => $motivo], 403);
        }

        return $next($request);
    }
}
