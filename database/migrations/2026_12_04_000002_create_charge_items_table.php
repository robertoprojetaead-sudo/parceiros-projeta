<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 — linhas do boleto único mensal: uma por turma dentro do boleto da
 * instituição. Guarda a memória do cálculo de cada turma (valor do curso,
 * percentual, duração, ativos, entradas, saídas, parcela e acerto) para o
 * relatório mostrar a fórmula junto do valor. Aditiva: só cria tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charge_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('month_index')
                ->comment('Mês da turma nesta competência: 1..duration_months');
            $table->boolean('is_final')->default(false)
                ->comment('Último mês da turma: a linha leva o acerto');
            $table->decimal('course_total_value', 12, 2);
            $table->decimal('applied_percentage', 5, 2);
            $table->unsignedSmallInteger('duration_months');
            $table->decimal('per_student_value', 12, 2)
                ->comment('Valor integral por aluno = valor do curso × percentual');
            $table->unsignedInteger('active_count');
            $table->unsignedInteger('entries_count')->default(0);
            $table->unsignedInteger('exits_count')->default(0);
            $table->decimal('installment_amount', 12, 2)
                ->comment('Parcela = valor por aluno ÷ duração × ativos');
            $table->decimal('settlement_amount', 12, 2)->default(0)
                ->comment('Acerto = Σ (valor integral − já cobrado) dos concluintes');
            $table->decimal('amount', 12, 2)
                ->comment('Total da linha = parcela + acerto');
            $table->timestamps();

            $table->unique(['charge_id', 'school_class_id']);
            $table->index(['school_class_id', 'month_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_items');
    }
};
