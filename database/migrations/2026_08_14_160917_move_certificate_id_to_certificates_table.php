<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inverte a relação cobrança↔certificado: antes era `charges.certificate_id`
     * (1 cobrança : no máx. 1 certificado), o que não comporta uma cobrança em
     * grupo gerando N certificados depois de paga. Agora é `certificates.charge_id`
     * (N certificados podem apontar pra mesma cobrança).
     */
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            $table->foreignId('charge_id')->nullable()->after('enrollment_id')->constrained()->nullOnDelete();
        });

        DB::statement('
            UPDATE certificates
            SET charge_id = charges.id
            FROM charges
            WHERE charges.certificate_id = certificates.id
        ');

        Schema::table('charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_id');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('certificate_id')->nullable()->after('school_class_id')->constrained()->nullOnDelete();
        });

        DB::statement('
            UPDATE charges
            SET certificate_id = certificates.id
            FROM certificates
            WHERE certificates.charge_id = charges.id
        ');

        Schema::table('certificates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('charge_id');
        });
    }
};
