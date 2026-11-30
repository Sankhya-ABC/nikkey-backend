<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\User;
use App\Services\ConviteAcessoService;
use Illuminate\Http\Request;

/**
 * Liberação de acesso do cliente ao portal (admin) e criação/recuperação de senha (público).
 */
class AcessoController extends Controller
{
    public function __construct(private ConviteAcessoService $convites) {}

    /** Clientes com contrato vigente e a situação do acesso de cada um (ADMIN). */
    public function pendentes(Request $request)
    {
        $somenteSemAcesso = filter_var($request->query('somenteSemAcesso', true), FILTER_VALIDATE_BOOLEAN);
        $search = trim((string) $request->query('search', ''));

        $contratos = Contrato::vigente()->whereNotNull('cliente_id')
            ->orderByDesc('dt_contrato')->get()->groupBy('cliente_id');

        $query = Cliente::with('usuarios')->whereIn('id', $contratos->keys());
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('razao_social', 'LIKE', "%{$search}%")
                ->orWhere('nome_fantasia', 'LIKE', "%{$search}%")
                ->orWhere('cnpj_cpf', 'LIKE', "%{$search}%"));
        }

        $lista = $query->get()->map(function (Cliente $c) use ($contratos) {
            $contrato = $contratos[$c->id]->first();
            $usuarios = $c->usuarios;
            $situacao = $usuarios->isEmpty() ? 'SEM_ACESSO'
                : ($usuarios->contains(fn (User $u) => $u->email_verified_at && $u->ativo) ? 'ATIVO' : 'CONVITE_PENDENTE');

            return [
                'idCliente'      => $c->id,
                'codparc'        => $c->codparc_snk,
                'nomeFantasia'   => $c->nome_fantasia,
                'razaoSocial'    => $c->razao_social,
                'cnpjCpf'        => $c->cnpj_cpf,
                'contrato'       => [
                    'numero'     => $contrato->numcontrato_snk,
                    'numNikkey'  => $contrato->num_nikkey,
                    'data'       => $contrato->dt_contrato?->toDateString(),
                    'termino'    => $contrato->dt_termino?->toDateString(),
                ],
                'contatoSugerido' => [
                    'nome'  => $contrato->nome_contato,
                    'email' => $contrato->email_contato,
                ],
                'situacao'       => $situacao,
                'usuarios'       => $usuarios->map(fn (User $u) => [
                    'id' => $u->id, 'nome' => $u->name, 'email' => $u->email, 'ativo' => (bool) $u->ativo,
                    'conviteAceito' => (bool) $u->email_verified_at,
                ])->values(),
            ];
        });

        if ($somenteSemAcesso) {
            $lista = $lista->where('situacao', '!=', 'ATIVO');
        }

        return response()->json($lista->sortBy('nomeFantasia')->values());
    }

    /** Libera o acesso: cria o usuário do cliente e envia o convite (ADMIN). */
    public function liberar(Request $request)
    {
        $dados = $request->validate([
            'idCliente' => 'required|integer|exists:clientes,id',
            'nome'      => 'required|string|max:255',
            'email'     => 'required|email|max:255|unique:users,email',
            'telefone'  => 'nullable|string|max:20',
        ], [
            'email.unique' => 'Já existe um usuário com este e-mail.',
        ]);

        $cliente = Cliente::findOrFail($dados['idCliente']);

        if (config('app.exigir_contrato_vigente') && !Contrato::vigente()->where('cliente_id', $cliente->id)->exists()) {
            return response()->json(['message' => 'Cliente sem contrato vigente no Sankhya.'], 422);
        }

        $user = $this->convites->convidar($cliente, $dados['nome'], $dados['email'], $dados['telefone'] ?? null);

        return response()->json([
            'message' => 'Acesso liberado. Convite enviado para ' . $user->email . '.',
            'idUsuario' => $user->id,
        ], 201);
    }

    /** Cria a senha pelo link do convite ou redefine pela recuperação (público). */
    public function definirSenha(Request $request)
    {
        $dados = $request->validate([
            'email'          => 'required|email',
            'token'          => 'required|string',
            'senha'          => 'required|string|min:8|same:confirmarSenha',
            'confirmarSenha' => 'required|string',
        ], [
            'senha.min'  => 'A senha precisa ter pelo menos 8 caracteres.',
            'senha.same' => 'As senhas não conferem.',
        ]);

        if (!$this->convites->definirSenha($dados['email'], $dados['token'], $dados['senha'])) {
            return response()->json(['message' => 'Link inválido ou vencido. Peça um novo convite ou use "Esqueci a senha".'], 422);
        }

        return response()->json(['message' => 'Senha definida. Você já pode entrar no portal.']);
    }

    /** Envia o link de redefinição. Responde igual exista ou não o e-mail (público). */
    public function esqueciSenha(Request $request)
    {
        $dados = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $dados['email'])->where('ativo', true)->first();
        if ($user) {
            $this->convites->enviarRedefinicao($user);
        }

        return response()->json([
            'message' => 'Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha.',
        ]);
    }
}
