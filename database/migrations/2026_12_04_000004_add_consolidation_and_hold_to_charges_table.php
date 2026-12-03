<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 — boleto único por instituição por competência e retenção.
 *
 * - course_id passa a aceitar nulo: o boleto consolidado soma várias turmas
 *   e cursos (o detalhe fica em charge_items). Cobranças antigas não mudam.
 * - Retenção: held_at preenchido = boleto calculado mas NÃO enviado ao
 *   Asaas, aguardando "Confirmar boleto". hold_reasons guarda os motivos
 *   (variação, alunos, zerado) e previous_* a comparação com o mês anterior.
 * - Índice único parcial (PostgreSQL): no máximo um boleto mensal
 *   consolidado não cancelado por instituição e competência. Cobranças
 *   antigas por turma (school_class_id preenchido) ficam fora do índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->change();

            $table->unsignedInteger('active_count')->nullable()->after('charged_value');
            $table->decimal('settlement_amount', 12, 2)->default(0)->after('active_count');
            $table->decimal('previous_charged_value', 12, 2)->nullable()->after('settlement_amount');
            $table->unsignedInteger('previous_active_count')->nullable()->after('previous_charged_value');

            $table->timestamp('held_at')->nullable()->after('asaas_status');
            $table->json('hold_reasons')->nullable()->after('held_at');
            $table->timestamp('released_at')->nullable()->after('hold_reasons');
            $table->foreignId('released_by')->nullable()->after('released_at')
                ->constrained('users')->nullOnDelete();
        });

        DB::statement("
            CREATE UNIQUE INDEX charges_partner_monthly_unique
            ON charges (partner_id, reference_month)
            WHERE type = 'monthly' AND school_class_id IS NULL AND asaas_status <> 'cancelled'
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS charges_partner_monthly_unique');

        Schema::table('charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn([
                'active_count', 'settlement_amount', 'previous_charged_value',
                'previous_active_count', 'held_at', 'hold_reasons', 'released_at',
            ]);
        });

        // Só volta a NOT NULL se não houver boleto consolidado (course_id nulo).
        // Havendo, o down para aqui de propósito: apagar boletos não é rollback.
        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable(false)->change();
        });
    }
};
