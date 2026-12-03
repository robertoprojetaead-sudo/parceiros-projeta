<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * cpf/rg ficam em `text` porque o cast `encrypted` do Eloquent grava um
     * texto cifrado bem maior que o dado original. `cpf_hash` existe porque a
     * cifra usa IV aleatório — o mesmo CPF gera ciphertext diferente a cada
     * gravação, então uma constraint unique direto em `cpf` nunca pegaria
     * duplicata. O hash determinístico é o que garante a unicidade de verdade.
     */
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->date('birth_date')->nullable();
            $table->text('cpf');
            $table->string('cpf_hash', 64)->unique();
            $table->text('rg')->nullable();
            $table->string('birthplace')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address_street')->nullable();
            $table->string('address_number')->nullable();
            $table->string('address_complement')->nullable();
            $table->string('address_neighborhood')->nullable();
            $table->string('address_city')->nullable();
            $table->string('address_state', 2)->nullable();
            $table->string('address_zipcode', 9)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
