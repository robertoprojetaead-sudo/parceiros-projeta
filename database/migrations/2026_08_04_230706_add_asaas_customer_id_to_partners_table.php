<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cliente Asaas do parceiro — criado sob demanda na primeira cobrança
     * gerada para ele e cacheado aqui para não recriar a cada cobrança.
     */
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('asaas_customer_id')->nullable()->after('wallet_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('asaas_customer_id');
        });
    }
};
