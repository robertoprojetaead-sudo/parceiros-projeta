<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dossiê: "toda edição e cancelamento fica registrado com usuário, data e
     * valor anterior" — sem tela de auditoria dedicada no MVP, mas o dado
     * precisa existir desde já.
     */
    public function up(): void
    {
        Schema::create('charge_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->decimal('previous_charged_value', 12, 2)->nullable();
            $table->date('previous_due_date')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_histories');
    }
};
