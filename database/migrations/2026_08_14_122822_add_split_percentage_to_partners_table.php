<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Percentual do valor de cada cobrança repassado, via split do Asaas, à
     * `wallet_id` do parceiro. As duas colunas andam juntas — sem carteira
     * cadastrada não há para onde splitar (ver PartnerValidationRules).
     */
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->decimal('split_percentage', 5, 2)->nullable()->after('wallet_id');
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('split_percentage');
        });
    }
};
