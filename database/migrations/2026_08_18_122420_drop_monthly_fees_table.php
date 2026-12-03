<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A cobrança mensal deixou de ser calculada a partir de mensalidades
     * pagas pelos alunos — agora é uma parcela fixa (ver
     * App\Services\Charges\MonthlyChargeGenerator). Nada mais referencia
     * esta tabela.
     */
    public function up(): void
    {
        Schema::dropIfExists('monthly_fees');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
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
};
