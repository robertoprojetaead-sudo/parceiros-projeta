<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivô usada só por cobranças em grupo (à vista, geradas em lote a partir
     * de vários concluintes de uma vez) — nesse caso `charges.enrollment_id`
     * fica nulo e as matrículas cobertas ficam registradas aqui. O fluxo
     * individual (`enrollment_id` direto) continua sem usar esta tabela.
     */
    public function up(): void
    {
        Schema::create('charge_enrollment', function (Blueprint $table) {
            $table->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->primary(['charge_id', 'enrollment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_enrollment');
    }
};
