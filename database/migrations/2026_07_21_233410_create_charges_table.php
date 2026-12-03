<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * base_value/applied_percentage/charged_value guardam a memória do cálculo
     * (dossiê: "regras de cobrança") mesmo que o percentual do curso mude depois.
     * certificate_id só é preenchido na modalidade à vista, onde 1 certificado
     * emitido dispara 1 cobrança; na mensal a cobrança nasce do fechamento da
     * turma, não de um certificado específico.
     */
    public function up(): void
    {
        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('certificate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->date('reference_month')->nullable();
            $table->decimal('base_value', 12, 2);
            $table->decimal('applied_percentage', 5, 2);
            $table->decimal('charged_value', 12, 2);
            $table->date('due_date')->nullable()
                ->comment('Vencimento do boleto no Asaas — prazo padrão ainda não definido pelo negócio (ver dossiê)');
            $table->string('asaas_charge_id')->nullable();
            $table->string('asaas_status')->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
    }
};
