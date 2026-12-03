<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 — quem entrou e quem saiu em cada turma do boleto mensal, gravado
 * no fechamento. O relatório em PDF usa estes dados (e não o histórico de
 * status, que pode mudar depois) para mostrar sempre o mesmo que o boleto
 * original. Aditiva: só cria tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charge_item_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charge_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->string('movement')->comment('entry | exit');
            $table->string('status_at_close')->nullable()
                ->comment('Status da matrícula no último dia da competência');
            $table->timestamps();

            $table->unique(['charge_item_id', 'enrollment_id']);
            $table->index('enrollment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_item_movements');
    }
};
