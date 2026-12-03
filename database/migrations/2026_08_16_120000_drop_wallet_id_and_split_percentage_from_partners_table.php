<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Split via Asaas foi descartado — parceiros não terão wallet_id.
     */
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['wallet_id', 'split_percentage']);
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('wallet_id')->nullable();
            $table->decimal('split_percentage', 5, 2)->nullable()->after('wallet_id');
        });
    }
};
