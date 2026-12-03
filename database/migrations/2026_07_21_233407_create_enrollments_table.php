<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->date('enrollment_date');
            $table->string('payment_method')->nullable()
                ->comment('Informativo — o aluno paga o parceiro, não a faculdade mãe');
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['student_id', 'school_class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
