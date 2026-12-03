<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Um parceiro pode atuar em vários segmentos (ex.: Odonto + Estética).
     */
    public function up(): void
    {
        Schema::create('partner_segment', function (Blueprint $table) {
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('segment_id')->constrained()->cascadeOnDelete();
            $table->primary(['partner_id', 'segment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_segment');
    }
};
