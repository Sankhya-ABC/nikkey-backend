<?php

namespace App\Support;

use App\Models\User;

class AcessoCliente
{
    /** Motivo para negar o acesso, ou null se o usuário pode entrar. */
    public static function motivoBloqueio(User $user): ?string
    {
        if (!$user->ativo) {
            return 'Usuário desativado. Fale com a Nikkey.';
        }

        if ($user->isCommon()) {
            if (!$user->cliente) {
                return 'Usuário sem cliente vinculado. Fale com a Nikkey.';
            }
            if (config('app.exigir_contrato_vigente') && !$user->cliente->tem_contrato) {
                return 'Acesso suspenso: não há contrato vigente com a Nikkey.';
            }
        }

        return null;
    }
}
