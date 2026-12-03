<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Só existe para matrículas em turma de modalidade mensal — é a base de
     * cálculo da cobrança mensal ao parceiro (soma das mensalidades pagas no mês).
     */
    public function up(): void
    {
        Schema::create('monthly_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->date('reference_month')->comment('Sempre o primeiro dia do mês de competência');
            $table->decimal('amount_paid', 12, 2);
            $table->date('payment_date')->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'reference_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_fees');
    }
};
