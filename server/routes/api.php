<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\UfController;
use App\Http\Controllers\CidadeController;
use App\Http\Controllers\BairroController;
use App\Http\Controllers\DepartamentoController;
use App\Http\Controllers\OrdemServicoController;
use App\Http\Controllers\RelatorioProdutividadeController;
use App\Http\Controllers\DashboardAdminController;
use App\Http\Controllers\DashboardClienteController;
use App\Http\Controllers\RelatorioClienteController;
use App\Http\Controllers\VisitaController;
use App\Http\Controllers\CertificadoController;
use App\Http\Controllers\SankhyaSyncController;
use App\Http\Controllers\AcessoController;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Acesso do cliente: definir senha pelo convite e recuperar senha (públicas, com limite de tentativas)
Route::middleware('throttle:6,1')->group(function () {
    Route::post('/acesso/definir-senha', [AcessoController::class, 'definirSenha']);
    Route::post('/acesso/esqueci-senha', [AcessoController::class, 'esqueciSenha']);
});

Route::middleware(['auth:sanctum', 'acesso.ativo'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Usuários: ADMIN vê todos; COMMON só os da própria empresa (escopo no controller)
    Route::get('/usuarios', [UsuarioController::class, 'index']);
    Route::get('/usuarios/{id}', [UsuarioController::class, 'show']);
    Route::post('/usuarios', [UsuarioController::class, 'store']);
    Route::put('/usuarios/{id}', [UsuarioController::class, 'update']);
    Route::patch('/usuarios/status/{id}', [UsuarioController::class, 'updateStatus']);
    Route::patch('/usuarios/{id}', [UsuarioController::class, 'update']);
    Route::delete('/usuarios/{id}', [UsuarioController::class, 'destroy']);
    Route::post('/usuarios/{id}/reenviar-convite', [UsuarioController::class, 'reenviarConvite']);

    Route::get('/departamentos/select', [DepartamentoController::class, 'listSelect']);

    Route::get('/ordens-servico', [OrdemServicoController::class, 'index']);
    Route::get('/ordens-servico/{id}', [OrdemServicoController::class, 'getById']);

    // Somente administradores da Nikkey
    Route::middleware('perfil:ADMIN')->group(function () {
        Route::get('/clientes', [ClienteController::class, 'index']);
        Route::get('/clientes/{id}', [ClienteController::class, 'show']);
        Route::post('/clientes', [ClienteController::class, 'store']);
        Route::put('/clientes/{id}', [ClienteController::class, 'update']);
        Route::delete('/clientes/{id}', [ClienteController::class, 'destroy']);

        Route::get('/departamentos', [DepartamentoController::class, 'index']);
        Route::get('/departamentos/{id}', [DepartamentoController::class, 'show']);
        Route::post('/departamentos', [DepartamentoController::class, 'store']);
        Route::put('/departamentos/{id}', [DepartamentoController::class, 'update']);
        Route::patch('/departamentos/{id}', [DepartamentoController::class, 'update']);
        Route::delete('/departamentos/{id}', [DepartamentoController::class, 'destroy']);

        Route::get('/acessos/pendentes', [AcessoController::class, 'pendentes']);
        Route::post('/acessos/liberar', [AcessoController::class, 'liberar']);

        Route::get('/relatorios-produtividade', [RelatorioProdutividadeController::class, 'index']);
        Route::get('/dashboard/admin/completo', [DashboardAdminController::class, 'getCompleto']);
        Route::get('/visitas', [VisitaController::class, 'getVisitas']);
        Route::post('/sankhya/sync-all', [SankhyaSyncController::class, 'syncAll']);
    });

    Route::get('/ufs', [UfController::class, 'index']);
    Route::get('/ufs/{id}', [UfController::class, 'show']);
    Route::get('/cidades', [CidadeController::class, 'index']);
    Route::get('/cidades/{id}', [CidadeController::class, 'show']);
    Route::get('/bairros', [BairroController::class, 'index']);
    Route::get('/bairros/{id}', [BairroController::class, 'show']);

    Route::get('/dashboard/cliente/completo', [DashboardClienteController::class, 'getCompleto']);

    Route::get('/relatorios/cliente/consumo-produtos', [RelatorioClienteController::class, 'getConsumoProdutos']);
    Route::get('/relatorios/cliente/consumo-insumos', [RelatorioClienteController::class, 'getConsumoInsumos']);
    Route::get('/relatorios/cliente/foco-pragas-encontradas', [RelatorioClienteController::class, 'getFocoPragasEncontradas']);
    Route::get('/relatorios/cliente/inseticidas-pragas', [RelatorioClienteController::class, 'getInseticidasXPragas']);
    Route::get('/relatorios/cliente/armadilhas-feromonio', [RelatorioClienteController::class, 'getArmadilhasFeromonio']);
    Route::get('/relatorios/cliente/armadilhas-luminosas', [RelatorioClienteController::class, 'getArmadilhasLuminosas']);
    Route::get('/relatorios/cliente/roedores-mortos', [RelatorioClienteController::class, 'getRoedoresMortos']);
    Route::get('/relatorios/cliente/placa-cola-armadilha-mecanica', [RelatorioClienteController::class, 'getPlacaColaArmadilhaMecanica']);
    Route::get('/relatorios/cliente/iscas-roidas', [RelatorioClienteController::class, 'getIscasRoidas']);
    Route::get('/relatorios/cliente/rodenticidas-roedores', [RelatorioClienteController::class, 'getRodenticidasXRoedores']);
    Route::get('/relatorios/cliente/nao-conformidades', [RelatorioClienteController::class, 'getNaoConformidades']);

    Route::get('/pragas/grupo-pragas', [RelatorioClienteController::class, 'getGrupoPragas']);
    Route::get('/pragas', [RelatorioClienteController::class, 'getPragasPorGrupo']);

    Route::get('/cronograma-visita', [VisitaController::class, 'getCronogramaVisita']);

    Route::get('/certificados', [CertificadoController::class, 'getCertificados']);
    Route::get('/certificados/imprimir', [CertificadoController::class, 'getCertificadoByIdOS']);
});
