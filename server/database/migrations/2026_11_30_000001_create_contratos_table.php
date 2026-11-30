<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos do Sankhya (TCSCON), usados para liberar e bloquear o acesso do cliente ao portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contratos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('numcontrato_snk')->unique();
            $table->unsignedBigInteger('codparc_snk')->index();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->unsignedInteger('codemp_snk')->nullable();
            $table->boolean('ativo')->default(false);
            $table->date('dt_contrato')->nullable();
            $table->date('dt_termino')->nullable();
            $table->string('status_assinatura', 2)->nullable(); // AD_STATUS_CONTRATO: 1 Pendente, 2 Assinado, 3 Em assinatura
            $table->string('num_nikkey')->nullable();
            $table->string('nome_contato')->nullable();
            $table->string('email_contato')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contratos');
    }
};
