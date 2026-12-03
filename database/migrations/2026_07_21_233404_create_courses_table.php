<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_modality_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('workload_hours');
            $table->string('coordinator_name')->nullable();
            $table->decimal('total_value', 12, 2)
                ->comment('Valor total do curso/turma — base de cálculo da modalidade à vista');
            $table->decimal('certification_percentage', 5, 2)
                ->comment('Percentual cobrado do parceiro por certificado emitido, 0–100');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
