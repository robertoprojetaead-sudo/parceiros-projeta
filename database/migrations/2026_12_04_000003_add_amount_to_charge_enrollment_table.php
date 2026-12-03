<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 — valor cobrado de cada aluno em cada cobrança. 4 casas porque a
 * parte de cada aluno numa parcela não é exata em centavos (229,17 ÷ 11);
 * as partes somam exatamente o valor da linha. settlement_amount é a parte
 * do amount que é acerto final. Linhas antigas ficam nulas até o backfill.
 * Aditiva: só colunas nulas ou com padrão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charge_enrollment', function (Blueprint $table) {
            $table->foreignId('charge_item_id')->nullable()->after('enrollment_id')
                ->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 4)->nullable()->after('charge_item_id');
            $table->decimal('settlement_amount', 12, 4)->default(0)->after('amount');

            $table->index('enrollment_id');
        });
    }

    public function down(): void
    {
        Schema::table('charge_enrollment', function (Blueprint $table) {
            $table->dropIndex(['enrollment_id']);
            $table->dropConstrainedForeignId('charge_item_id');
            $table->dropColumn(['amount', 'settlement_amount']);
        });
    }
};
