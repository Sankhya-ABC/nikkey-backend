<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Contrato extends Model
{
    use HasFactory;

    protected $table = 'contratos';

    protected $fillable = [
        'numcontrato_snk', 'codparc_snk', 'cliente_id', 'codemp_snk', 'ativo', 'dt_contrato', 'dt_termino',
        'status_assinatura', 'num_nikkey', 'nome_contato', 'email_contato',
    ];

    protected $casts = [
        'ativo' => 'boolean',
        'dt_contrato' => 'date',
        'dt_termino' => 'date',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Vigente: ativo no Sankhya e sem término vencido. */
    public function scopeVigente(Builder $query): Builder
    {
        return $query->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('dt_termino')->orWhereDate('dt_termino', '>=', now()->toDateString()));
    }
}
