<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Contrato;
use App\Models\TipoUsuario;
use App\Models\User;
use App\Notifications\ConviteAcessoNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Segurança do portal (perfil e escopo do cliente) e liberação de acesso por convite.
 */
class AcessoPortalTest extends TestCase
{
    use RefreshDatabase;

    private Cliente $clienteA;
    private Cliente $clienteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteA = Cliente::create(['codparc_snk' => 100, 'nome_fantasia' => 'CLIENTE A', 'ativo' => true]);
        $this->clienteB = Cliente::create(['codparc_snk' => 200, 'nome_fantasia' => 'CLIENTE B', 'ativo' => true]);
        DB::table('clientes')->update(['tem_contrato' => true]);
        $this->clienteA->refresh();
        $this->clienteB->refresh();

        DB::table('ordens_servico')->insert([
            ['numos' => 1, 'cliente_id' => $this->clienteA->id, 'ad_numnikkey' => 'MTZ-1', 'hrini' => '2026-11-10 08:00:00'],
            ['numos' => 2, 'cliente_id' => $this->clienteB->id, 'ad_numnikkey' => 'MTZ-2', 'hrini' => '2026-11-10 09:00:00'],
        ]);
        DB::table('certificados')->insert([
            ['numos' => 1, 'codemp_snk' => 1, 'dt_garantia' => '2026-11-10', 'dias_garantia' => 90],
            ['numos' => 2, 'codemp_snk' => 1, 'dt_garantia' => '2026-11-10', 'dias_garantia' => 90],
        ]);
    }

    private function usuario(string $perfil, ?Cliente $cliente = null, array $extra = []): User
    {
        return User::create(array_merge([
            'name' => strtolower($perfil) . ($cliente ? $cliente->codparc_snk : ''),
            'email' => uniqid(strtolower($perfil)) . '@teste.com',
            'password' => Hash::make('senha-forte-1'),
            'ativo' => true,
            'cliente_id' => $cliente?->id,
            'tipo_usuario_id' => TipoUsuario::where('descricao', $perfil)->value('id'),
        ], $extra));
    }

    // ---------------- Perfil ----------------

    public function test_cliente_nao_acessa_rotas_de_admin(): void
    {
        Sanctum::actingAs($this->usuario('COMMON', $this->clienteA));

        $this->getJson('/api/clientes')->assertForbidden();
        $this->postJson('/api/sankhya/sync-all')->assertForbidden();
        $this->getJson('/api/dashboard/admin/completo')->assertForbidden();
        $this->getJson('/api/acessos/pendentes')->assertForbidden();
        $this->postJson('/api/acessos/liberar', [])->assertForbidden();
        $this->getJson('/api/visitas?dataInicio=2026-11-01&dataFim=2026-11-30')->assertForbidden();
    }

    public function test_admin_acessa_rotas_de_admin(): void
    {
        Sanctum::actingAs($this->usuario('ADMIN'));

        $this->getJson('/api/clientes')->assertOk();
        $this->getJson('/api/acessos/pendentes')->assertOk();
    }

    // ---------------- Escopo do cliente ----------------

    public function test_cliente_so_ve_as_proprias_os_mesmo_pedindo_outro_cliente(): void
    {
        Sanctum::actingAs($this->usuario('COMMON', $this->clienteA));

        $r = $this->getJson('/api/ordens-servico?dataInicio=2026-11-01&dataFim=2026-11-30&idCliente=' . $this->clienteB->id)
            ->assertOk()->json();
        $numos = collect($r['data'] ?? $r)->pluck('numos')->filter()->values()->all()
            ?: collect($r['data'] ?? $r)->pluck('id')->values()->all();

        $this->assertNotContains(2, array_map('intval', $numos));
    }

    public function test_cliente_nao_abre_os_de_outro_cliente(): void
    {
        Sanctum::actingAs($this->usuario('COMMON', $this->clienteA));

        $this->getJson('/api/ordens-servico/2')->assertNotFound();
    }

    public function test_certificados_do_cliente_ignoram_id_da_url(): void
    {
        Sanctum::actingAs($this->usuario('COMMON', $this->clienteA));

        $lista = $this->getJson('/api/certificados?idCliente=200')->assertOk()->json();
        $this->assertSame([1], array_map('intval', array_column($lista, 'idOS')));

        $this->getJson('/api/certificados/imprimir?idCliente=200&idOS=2')->assertNotFound();
        $this->getJson('/api/certificados/imprimir?idCliente=200&idOS=1')->assertOk();
    }

    public function test_cliente_so_ve_usuarios_da_propria_empresa_e_nao_cria_admin(): void
    {
        Notification::fake();
        $outro = $this->usuario('COMMON', $this->clienteB);
        $eu = $this->usuario('COMMON', $this->clienteA);
        Sanctum::actingAs($eu);

        $emails = collect($this->getJson('/api/usuarios')->assertOk()->json('data'))->pluck('email');
        $this->assertTrue($emails->contains($eu->email));
        $this->assertFalse($emails->contains($outro->email));
        $this->getJson('/api/usuarios/' . $outro->id)->assertNotFound();

        $this->postJson('/api/usuarios', [
            'nome' => 'Colega', 'email' => 'colega@a.com', 'perfil' => 'ADMIN',
            'cliente' => ['id' => $this->clienteB->id],
        ])->assertCreated();

        $novo = User::where('email', 'colega@a.com')->first();
        $this->assertTrue($novo->isCommon());
        $this->assertSame($this->clienteA->id, (int) $novo->cliente_id);
        Notification::assertSentTo($novo, ConviteAcessoNotification::class);
    }

    // ---------------- Bloqueios ----------------

    public function test_usuario_desativado_nao_entra(): void
    {
        $u = $this->usuario('COMMON', $this->clienteA, ['ativo' => false]);

        $this->postJson('/api/login', ['email' => $u->email, 'password' => 'senha-forte-1'])->assertForbidden();
    }

    public function test_cliente_sem_contrato_vigente_perde_o_acesso(): void
    {
        $u = $this->usuario('COMMON', $this->clienteA);
        $this->clienteA->forceFill(['tem_contrato' => false])->save();

        $this->postJson('/api/login', ['email' => $u->email, 'password' => 'senha-forte-1'])->assertForbidden();

        Sanctum::actingAs($u->fresh());
        $this->getJson('/api/certificados')->assertForbidden();
    }

    // ---------------- Liberação por convite ----------------

    public function test_admin_lista_cliente_com_contrato_sem_acesso_e_libera_com_convite(): void
    {
        Notification::fake();
        Contrato::create(['numcontrato_snk' => 1, 'codparc_snk' => 100, 'cliente_id' => $this->clienteA->id,
            'ativo' => true, 'email_contato' => 'compras@clientea.com', 'nome_contato' => 'Maria']);
        Contrato::create(['numcontrato_snk' => 2, 'codparc_snk' => 200, 'cliente_id' => $this->clienteB->id,
            'ativo' => true, 'dt_termino' => now()->subDay()->toDateString()]); // vencido

        Sanctum::actingAs($this->usuario('ADMIN'));

        $pendentes = collect($this->getJson('/api/acessos/pendentes')->assertOk()->json());
        $this->assertSame([$this->clienteA->id], $pendentes->pluck('idCliente')->all());
        $this->assertSame('SEM_ACESSO', $pendentes->first()['situacao']);
        $this->assertSame('compras@clientea.com', $pendentes->first()['contatoSugerido']['email']);

        $this->postJson('/api/acessos/liberar', [
            'idCliente' => $this->clienteA->id, 'nome' => 'Maria', 'email' => 'compras@clientea.com',
        ])->assertCreated();

        $novo = User::where('email', 'compras@clientea.com')->first();
        $this->assertTrue($novo->isCommon());
        $this->assertNull($novo->email_verified_at);
        Notification::assertSentTo($novo, ConviteAcessoNotification::class);

        // cliente com contrato vencido não pode ser liberado
        $this->postJson('/api/acessos/liberar', [
            'idCliente' => $this->clienteB->id, 'nome' => 'X', 'email' => 'x@clienteb.com',
        ])->assertStatus(422);
    }

    public function test_convite_cria_a_senha_e_o_usuario_entra(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->usuario('ADMIN'));
        Contrato::create(['numcontrato_snk' => 1, 'codparc_snk' => 100, 'cliente_id' => $this->clienteA->id, 'ativo' => true]);

        $this->postJson('/api/acessos/liberar', [
            'idCliente' => $this->clienteA->id, 'nome' => 'Maria', 'email' => 'maria@clientea.com',
        ])->assertCreated();

        $novo = User::where('email', 'maria@clientea.com')->first();
        $token = null;
        Notification::assertSentTo($novo, ConviteAcessoNotification::class, function ($n) use (&$token, $novo) {
            preg_match('/token=([^&]+)/', $n->toMail($novo)->actionUrl, $m);
            $token = urldecode($m[1]);
            return true;
        });

        // sem token válido não cria a senha
        $this->postJson('/api/acesso/definir-senha', [
            'email' => 'maria@clientea.com', 'token' => 'errado', 'senha' => 'NovaSenha123', 'confirmarSenha' => 'NovaSenha123',
        ])->assertStatus(422);

        $this->postJson('/api/acesso/definir-senha', [
            'email' => 'maria@clientea.com', 'token' => $token, 'senha' => 'NovaSenha123', 'confirmarSenha' => 'NovaSenha123',
        ])->assertOk();

        $this->assertNotNull($novo->fresh()->email_verified_at);
        $this->app['auth']->shouldUse('web'); // sai do admin do Sanctum::actingAs para testar o login de verdade
        $this->postJson('/api/login', ['email' => 'maria@clientea.com', 'password' => 'NovaSenha123'])->assertOk();

        // o mesmo link não serve duas vezes
        $this->postJson('/api/acesso/definir-senha', [
            'email' => 'maria@clientea.com', 'token' => $token, 'senha' => 'OutraSenha123', 'confirmarSenha' => 'OutraSenha123',
        ])->assertStatus(422);
    }

    public function test_esqueci_a_senha_responde_igual_para_email_inexistente(): void
    {
        Notification::fake();
        $u = $this->usuario('COMMON', $this->clienteA, ['email_verified_at' => now()]);

        $a = $this->postJson('/api/acesso/esqueci-senha', ['email' => $u->email])->assertOk()->json('message');
        $b = $this->postJson('/api/acesso/esqueci-senha', ['email' => 'nao.existe@x.com'])->assertOk()->json('message');

        $this->assertSame($a, $b);
        Notification::assertSentTo($u, ConviteAcessoNotification::class);
        Notification::assertCount(1);
    }
}
