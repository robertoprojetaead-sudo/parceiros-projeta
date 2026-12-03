<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Os campos *_snapshot travam o que foi impresso no momento da emissão —
     * se o cadastro do curso mudar depois (ex.: trocou o coordenador), o
     * certificado já emitido continua fiel ao PDF gerado.
     */
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('requested');
            $table->timestamp('requested_at');
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->nullable()->comment('Storage privado — nunca público, contém dado pessoal');

            $table->string('student_name_snapshot')->nullable();
            $table->string('course_name_snapshot')->nullable();
            $table->unsignedInteger('workload_hours_snapshot')->nullable();
            $table->string('coordinator_name_snapshot')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
