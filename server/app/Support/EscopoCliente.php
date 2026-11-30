<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Define de qual cliente o usuário logado pode ver dados.
 * - COMMON (cliente): sempre o cliente do próprio usuário; o idCliente da URL é ignorado.
 * - ADMIN: o idCliente informado na URL (opcional).
 */
class EscopoCliente
{
    /** Código do parceiro no Sankhya (clientes.codparc_snk). */
    public static function codparc(Request $request, string $param = 'idCliente'): int
    {
        $user = $request->user();

        if ($user->isCommon()) {
            $codparc = (int) ($user->cliente?->codparc_snk ?? 0);
            if ($codparc <= 0) {
                throw new HttpException(403, 'Usuário sem cliente vinculado.');
            }
            return $codparc;
        }

        return (int) $request->query($param, 0);
    }

    /** Id local do cliente (clientes.id), ou null quando o admin não filtra. */
    public static function clienteId(Request $request, string $param = 'idCliente'): ?int
    {
        $user = $request->user();

        if ($user->isCommon()) {
            if (!$user->cliente_id) {
                throw new HttpException(403, 'Usuário sem cliente vinculado.');
            }
            return (int) $user->cliente_id;
        }

        $id = (int) $request->query($param, 0);
        return $id > 0 ? $id : null;
    }
}
