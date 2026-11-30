<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\TipoUsuario;
use App\Models\User;
use App\Notifications\ConviteAcessoNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Liberação de acesso do cliente ao portal: cria o usuário (perfil COMMON, sem senha utilizável)
 * e envia o convite para ele criar a própria senha.
 * Convite pendente = users.email_verified_at nulo (vira data quando o usuário define a senha).
 */
class ConviteAcessoService
{
    public function convidar(?Cliente $cliente, string $nome, string $email, ?string $telefone = null,
                             ?int $departamentoId = null, ?int $tipoUsuarioId = null): User
    {
        $user = new User();
        $user->name = $nome;
        $user->email = $email;
        $user->telefone = $telefone;
        $user->cliente_id = $cliente?->id;
        $user->departamento_id = $departamentoId;
        $user->tipo_usuario_id = $tipoUsuarioId ?? TipoUsuario::where('descricao', 'COMMON')->value('id');
        $user->ativo = true;
        $user->password = Hash::make(Str::random(40)); // ninguém conhece: só entra depois de definir a senha
        $user->save();

        $this->enviarConvite($user);

        return $user;
    }

    public function enviarConvite(User $user): void
    {
        $token = Password::broker('convites')->createToken($user);
        $user->notify(new ConviteAcessoNotification($token, false, $user->cliente?->nome_fantasia ?? $user->cliente?->razao_social));
    }

    public function enviarRedefinicao(User $user): void
    {
        // Quem ainda não ativou o acesso recebe um novo convite em vez de redefinição
        if (!$user->email_verified_at) {
            $this->enviarConvite($user);
            return;
        }
        $token = Password::broker('users')->createToken($user);
        $user->notify(new ConviteAcessoNotification($token, true));
    }

    /** Valida o token (do convite ou da redefinição) e grava a nova senha. Retorna false se o token for inválido ou vencido. */
    public function definirSenha(string $email, string $token, string $senha): bool
    {
        $user = User::where('email', $email)->first();
        if (!$user) {
            return false;
        }

        // Convite pendente usa o prazo do convite (72 h); usuário já ativado usa o da redefinição (60 min)
        $broker = $user->email_verified_at ? 'users' : 'convites';
        $repo = Password::broker($broker)->getRepository();
        if (!$repo->exists($user, $token)) {
            return false;
        }

        $user->password = Hash::make($senha);
        $user->email_verified_at = $user->email_verified_at ?? now();
        $user->save();
        $repo->delete($user);
        $user->tokens()->delete(); // derruba sessões antigas
        return true;
    }
}
