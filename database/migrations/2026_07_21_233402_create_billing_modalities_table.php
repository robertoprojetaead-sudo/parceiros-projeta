<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo aberto — hoje "À vista" e "Mensal", mas novas modalidades de
     * cobrança devem poder ser cadastradas sem alterar código.
     */
    public function up(): void
    {
        Schema::create('billing_modalities', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_modalities');
    }
};
