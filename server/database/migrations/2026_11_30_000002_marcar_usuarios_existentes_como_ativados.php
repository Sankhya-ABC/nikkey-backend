<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Convite pendente passa a ser users.email_verified_at nulo. Os usuários criados antes do fluxo de convite
 * já têm senha definida: marca como ativados para não aparecerem como pendentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // sem volta: não dá para saber quem estava nulo antes
    }
};
