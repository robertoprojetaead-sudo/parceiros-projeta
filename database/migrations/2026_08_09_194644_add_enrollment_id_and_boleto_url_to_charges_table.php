<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * enrollment_id identifica a cobrança única (à vista) antes de existir
     * certificado — o certificado só passa a ser solicitável depois que essa
     * cobrança estiver paga. boleto_url guarda o link do Asaas (invoiceUrl/
     * bankSlipUrl), hoje descartado, para o operador copiar/enviar ao parceiro.
     */
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('enrollment_id')->nullable()->after('certificate_id')->constrained()->nullOnDelete();
            $table->string('boleto_url')->nullable()->after('asaas_charge_id');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enrollment_id');
            $table->dropColumn('boleto_url');
        });
    }
};
