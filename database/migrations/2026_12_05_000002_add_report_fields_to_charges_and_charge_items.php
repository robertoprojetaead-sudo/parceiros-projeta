<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 — descrição enviada ao Asaas (auditoria), data do envio do relatório
 * à instituição (evita e-mail duplicado) e quantos dos que saíram da turma
 * estavam trancados. Aditiva: só cria colunas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->string('asaas_description', 500)->nullable()->after('boleto_url');
            $table->timestamp('report_sent_at')->nullable()->after('released_by');
        });

        Schema::table('charge_items', function (Blueprint $table) {
            $table->unsignedInteger('on_hold_exits_count')->default(0)->after('exits_count')
                ->comment('Saídas do mês que estavam trancadas no fechamento');
        });
    }

    public function down(): void
    {
        Schema::table('charge_items', function (Blueprint $table) {
            $table->dropColumn('on_hold_exits_count');
        });

        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn(['asaas_description', 'report_sent_at']);
        });
    }
};
