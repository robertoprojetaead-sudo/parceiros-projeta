<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 — histórico de status das matrículas. Uma linha por mudança; a
 * primeira linha de cada matrícula tem from_status nulo. effective_date é a
 * data que vale para a cobrança (ativos no fechamento da competência).
 * Aditiva: só cria tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            // Aluno e turma repetidos para relatório e auditoria sem join.
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->date('effective_date');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->string('source')->default('manual')
                ->comment('manual · backfill · system');
            $table->timestamps();

            $table->index(['enrollment_id', 'effective_date']);
            $table->index(['school_class_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_status_histories');
    }
};
