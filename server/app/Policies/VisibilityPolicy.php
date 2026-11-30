<?php

namespace App\Policies;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class VisibilityPolicy
{
    /**
     * Filtra a query de acordo com o perfil do usuário.
     * - COMMON: sempre o cliente do próprio usuário (o filtro informado é ignorado).
     * - ADMIN: filtra pelo cliente informado ($idClienteAdmin = clientes.id), se houver.
     *
     * @param Builder<Model> $query
     * @return Builder<Model>
     */
    public static function apply(User $user, Builder $query, ?string $clienteField = 'cliente_id', $idClienteAdmin = null): Builder
    {
        if (!$clienteField) {
            return $query;
        }

        if ($user->isCommon()) {
            // usuário COMMON sem cliente não vê nada
            $query->where($clienteField, $user->cliente_id ?? 0);
        } elseif ((int) $idClienteAdmin > 0) {
            $query->where($clienteField, (int) $idClienteAdmin);
        }

        return $query;
    }
}
