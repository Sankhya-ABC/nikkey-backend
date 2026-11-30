<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\User;
use App\Models\TipoUsuario;
use App\Services\ConviteAcessoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Usuários do portal.
 * - ADMIN: todos os usuários; pode criar ADMIN ou COMMON.
 * - COMMON (cliente): só os usuários da própria empresa; o que ele cria é sempre COMMON da mesma empresa.
 * Usuário criado sem senha recebe convite por e-mail para criar a própria senha.
 */
class UsuarioController extends Controller
{
    public function __construct(private ConviteAcessoService $convites) {}

    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 15);
        $page    = (int) $request->query('page', 1);
        $search  = trim((string) $request->query('search'));

        $query = $this->escopo($request)->with(['departamento', 'tipoUsuario', 'cliente']);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhereHas('departamento', function ($d) use ($search) {
                      $d->where('descricao', 'LIKE', "%{$search}%");
                  })
                  ->orWhereHas('tipoUsuario', function ($t) use ($search) {
                      $t->where('descricao', 'LIKE', "%{$search}%");
                  });
            });
        }

        $usuarios = $query->paginate($perPage, ['*'], 'page', $page);

        $usuarios->setCollection(
            $usuarios->getCollection()->map(fn (User $u) => $this->toVO($u))
        );

        return response()->json([
            'data' => $usuarios->items(),
            'meta' => [
                'current_page' => $usuarios->currentPage(),
                'per_page'     => $usuarios->perPage(),
                'total'        => $usuarios->total(),
                'last_page'    => $usuarios->lastPage(),
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $usuario = $this->escopo($request)->with(['departamento', 'tipoUsuario', 'cliente'])->findOrFail($id);

        return response()->json($this->toVO($usuario));
    }

    public function store(Request $request)
    {
        $autor = $request->user();

        $request->validate([
            'nome' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'perfil' => $autor->isAdmin() ? 'required' : 'nullable',
            'senha' => 'nullable|min:8|same:confirmarSenha',
            'departamento.id' => 'nullable|integer|exists:departamentos,id',
            'cliente.id' => 'nullable|integer|exists:clientes,id',
        ], [
            'email.unique' => 'Já existe um usuário com este e-mail.',
        ]);

        [$tipoUsuarioId, $clienteId] = $this->perfilECliente($request);
        if (!$tipoUsuarioId) {
            return response()->json(['message' => 'Perfil inválido'], 422);
        }
        if ($this->ehCommon($tipoUsuarioId) && !$clienteId) {
            return response()->json(['message' => 'Informe o cliente do usuário.'], 422);
        }

        $departamentoId = $request->departamento['id'] ?? null;

        // Sem senha (ou criado por um cliente): convite por e-mail
        if (empty($request->senha) || $autor->isCommon()) {
            $user = $this->convites->convidar(
                $clienteId ? Cliente::find($clienteId) : null,
                $request->nome, $request->email, $request->telefone, $departamentoId, $tipoUsuarioId
            );
            return response()->json($this->toVO($user->fresh(['departamento', 'tipoUsuario', 'cliente'])), 201);
        }

        $user = new User();
        $user->name = $request->nome;
        $user->email = $request->email;
        $user->tipo_usuario_id = $tipoUsuarioId;
        $user->telefone = $request->telefone;
        $user->departamento_id = $departamentoId;
        $user->cliente_id = $clienteId;
        $user->ativo = $request->ativo ?? true;
        $user->password = Hash::make($request->senha);
        $user->email_verified_at = now();
        $user->save();

        return response()->json($this->toVO($user->fresh(['departamento', 'tipoUsuario', 'cliente'])), 201);
    }

    public function update(Request $request, $id)
    {
        $autor = $request->user();
        $user = $this->escopo($request)->findOrFail($id);

        $request->validate([
            'nome' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'perfil' => $autor->isAdmin() ? 'required' : 'nullable',
            'senha' => 'nullable|min:8|same:confirmarSenha',
            'departamento.id' => 'nullable|integer|exists:departamentos,id',
            'cliente.id' => 'nullable|integer|exists:clientes,id',
        ]);

        [$tipoUsuarioId, $clienteId] = $this->perfilECliente($request);
        if (!$tipoUsuarioId) {
            return response()->json(['message' => 'Perfil inválido'], 422);
        }
        if ($this->ehCommon($tipoUsuarioId) && !$clienteId) {
            return response()->json(['message' => 'Informe o cliente do usuário.'], 422);
        }

        $user->name = $request->nome;
        $user->email = $request->email;
        $user->tipo_usuario_id = $tipoUsuarioId;
        $user->telefone = $request->telefone;
        $user->departamento_id = $request->departamento['id'] ?? null;
        $user->cliente_id = $clienteId;
        $user->ativo = $request->ativo ?? $user->ativo;

        // Senha de outra pessoa só o admin troca; o cliente usa "Esqueci a senha"
        if (!empty($request->senha) && ($autor->isAdmin() || $autor->id === $user->id)) {
            $user->password = Hash::make($request->senha);
        }

        $user->save();

        return response()->json($this->toVO($user->fresh(['departamento', 'tipoUsuario', 'cliente'])));
    }

    public function destroy(Request $request, $id)
    {
        $user = $this->escopo($request)->findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Você não pode excluir o próprio usuário.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Usuário removido com sucesso']);
    }

    public function updateStatus(Request $request, $id)
    {
        $user = $this->escopo($request)->findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Você não pode desativar o próprio usuário.'], 422);
        }

        $user->ativo = !$user->ativo;
        $user->save();
        if (!$user->ativo) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Status do usuário atualizado com sucesso',
            'data' => $this->toVO($user->fresh(['departamento', 'tipoUsuario', 'cliente'])),
        ]);
    }

    public function reenviarConvite(Request $request, $id)
    {
        $user = $this->escopo($request)->findOrFail($id);

        if ($user->email_verified_at) {
            return response()->json(['message' => 'Este usuário já criou a senha. Use "Esqueci a senha" no login.'], 422);
        }

        $this->convites->enviarConvite($user);

        return response()->json(['message' => 'Convite reenviado para ' . $user->email . '.']);
    }

    /** Usuários que o autor pode ver: todos (ADMIN) ou só os da própria empresa (COMMON). */
    private function escopo(Request $request): Builder
    {
        $autor = $request->user();
        $query = User::query();

        if (!$autor->isAdmin()) {
            $query->where('cliente_id', $autor->cliente_id ?? 0);
        }

        return $query;
    }

    /** [tipo_usuario_id, cliente_id] conforme o autor: o cliente só cria COMMON da própria empresa. */
    private function perfilECliente(Request $request): array
    {
        $autor = $request->user();

        if (!$autor->isAdmin()) {
            return [TipoUsuario::where('descricao', 'COMMON')->value('id'), $autor->cliente_id];
        }

        $tipoUsuarioId = is_numeric($request->perfil)
            ? (TipoUsuario::whereKey($request->perfil)->exists() ? (int) $request->perfil : null)
            : TipoUsuario::where('descricao', $request->perfil)->value('id');

        $clienteId = $request->cliente['id'] ?? null;

        return [$tipoUsuarioId, $clienteId ? (int) $clienteId : null];
    }

    private function ehCommon(?int $tipoUsuarioId): bool
    {
        return strtoupper((string) TipoUsuario::whereKey($tipoUsuarioId)->value('descricao')) === 'COMMON';
    }

    private function toVO(User $u): array
    {
        return [
            'id' => $u->id,
            'nome' => $u->name ?? '',
            'email' => $u->email ?? '',

            'departamento' => [
                'id' => $u->departamento->id ?? '',
                'descricao' => $u->departamento->descricao ?? '',
            ],

            'perfil' => $u->tipoUsuario->descricao ?? null,

            'cliente' => [
                'id' => $u->cliente->id ?? '',
                'codparc' => $u->cliente->codparc_snk ?? '',
                'nomeFantasia' => $u->cliente->nome_fantasia ?? '',
                'cnpjCpf' => $u->cliente->cnpj_cpf ?? '',
            ],

            'telefone' => $u->telefone ?? '',
            'senha' => '',
            'confirmarSenha' => '',
            'ativo' => (bool) $u->ativo,
            'conviteAceito' => (bool) $u->email_verified_at,
            'dataCadastro' => $u->created_at?->toISOString(),
        ];
    }
}
