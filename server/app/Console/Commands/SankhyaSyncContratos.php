<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\Contrato;
use App\Services\Sankhya\SankhyaAuthService;
use App\Services\Sankhya\SankhyaLoadRecordsService;
use App\Services\SyncLogService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Copia os contratos do Sankhya (TCSCON) e marca clientes.tem_contrato.
 * O acesso do cliente ao portal depende de contrato vigente (ver EnsureAcessoAtivo).
 */
class SankhyaSyncContratos extends Command
{
    protected $signature = 'sankhya:sync-contratos';
    protected $description = 'Busca contratos no Sankhya e atualiza quem tem contrato vigente.';

    public function handle(): int
    {
        $syncLog = (new SyncLogService('contratos'))->start();
        try {
            $token = (new SankhyaAuthService())->login();
            if (!$token) {
                throw new \RuntimeException('Falha ao autenticar no Sankhya.');
            }

            // f0..f8 do Contrato, f9..f10 do Contato do contrato, f11 do e-mail do Parceiro
            $records = (new SankhyaLoadRecordsService())->fetchAll(
                token: $token,
                rootEntity: 'Contrato',
                fields: [
                    '' => ['NUMCONTRATO', 'CODPARC', 'CODEMP', 'ATIVO', 'DTCONTRATO', 'DTTERMINO',
                           'AD_STATUS_CONTRATO', 'AD_NUMNIKKEY', 'CODCONTATO'],
                    'Contato' => ['NOMECONTATO', 'EMAIL'],
                    'Parceiro' => ['EMAIL'],
                ],
            );

            $val = function (array $r, string $k): ?string {
                $v = isset($r[$k]['$']) ? trim($r[$k]['$']) : '';
                return $v === '' ? null : $v;
            };
            $data = function (?string $v): ?string {
                if (!$v) return null;
                foreach (['d/m/Y H:i:s', 'd/m/Y', 'dmY H:i:s', 'dmY', 'Y-m-d H:i:s', 'Y-m-d'] as $fmt) {
                    try { return Carbon::createFromFormat($fmt, $v)->toDateString(); } catch (\Throwable) {}
                }
                return null;
            };

            $clientes = Cliente::pluck('id', 'codparc_snk')->toArray();
            $now = now();
            $linhas = [];
            foreach ($records as $r) {
                $codparc = (int) $val($r, 'f1');
                $linhas[] = [
                    'numcontrato_snk'   => (int) $val($r, 'f0'),
                    'codparc_snk'       => $codparc,
                    'cliente_id'        => $clientes[$codparc] ?? null,
                    'codemp_snk'        => $val($r, 'f2') !== null ? (int) $val($r, 'f2') : null,
                    'ativo'             => $val($r, 'f3') === 'S',
                    'dt_contrato'       => $data($val($r, 'f4')),
                    'dt_termino'        => $data($val($r, 'f5')),
                    'status_assinatura' => $val($r, 'f6'),
                    'num_nikkey'        => $val($r, 'f7'),
                    // "Principal" é o contato padrão criado no cadastro do parceiro (evento da Nikkey), não um nome de pessoa
                    'nome_contato'      => strcasecmp((string) $val($r, 'f9'), 'Principal') === 0 ? null : $val($r, 'f9'),
                    'email_contato'     => $val($r, 'f10') ?? $val($r, 'f11'),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }

            DB::transaction(function () use ($linhas) {
                foreach (array_chunk($linhas, 500) as $lote) {
                    Contrato::upsert($lote, ['numcontrato_snk'], [
                        'codparc_snk', 'cliente_id', 'codemp_snk', 'ativo', 'dt_contrato', 'dt_termino',
                        'status_assinatura', 'num_nikkey', 'nome_contato', 'email_contato', 'updated_at',
                    ]);
                }

                $comContrato = Contrato::vigente()->whereNotNull('cliente_id')->distinct()->pluck('cliente_id');
                Cliente::whereIn('id', $comContrato)->update(['tem_contrato' => true]);
                Cliente::whereNotIn('id', $comContrato)->update(['tem_contrato' => false]);
            });

            $this->info('Contratos sincronizados: ' . count($linhas));
            $syncLog->finish(count($linhas));
            return 0;
        } catch (\Throwable $e) {
            $syncLog->fail($e);
            $this->error('Erro: ' . $e->getMessage());
            return 1;
        }
    }
}
