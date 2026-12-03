<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('company_name');
            $table->string('cnpj')->unique();
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('notify_email')->nullable();
            $table->text('description')->nullable();
            $table->string('wallet_id')->nullable()
                ->comment('Carteira Asaas — reservado para split de pagamento, sem lógica associada ainda');
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
