<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Duração da turma em meses — base do cálculo da parcela mensal fixa
     * (ver App\Services\Charges\MonthlyChargeGenerator). Nullable porque só
     * é obrigatório para turmas de curso com modalidade Mensal; a validação
     * dessa exigência mora no domínio, não no cadastro genérico da turma.
     */
    public function up(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_months')->nullable()->after('actual_end_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropColumn('duration_months');
        });
    }
};
