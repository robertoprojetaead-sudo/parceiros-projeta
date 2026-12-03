<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O catálogo continua aberto (qualquer nome pode ser cadastrado), mas cada
     * modalidade agora declara qual dos dois comportamentos fixos de cobrança
     * (App\Enums\ChargeType) ela aciona — sem isso não há como o código saber
     * se o gatilho é "certificado emitido" ou "fechamento de mês".
     */
    public function up(): void
    {
        Schema::table('billing_modalities', function (Blueprint $table) {
            $table->string('charge_type')->nullable()->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_modalities', function (Blueprint $table) {
            $table->dropColumn('charge_type');
        });
    }
};
