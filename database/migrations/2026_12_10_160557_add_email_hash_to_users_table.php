<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adapta a tabela users para armazenar o e-mail criptografado (AES-256)
     * e um Blind Index determinístico (HMAC-SHA256) para busca e unicidade.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 1. Remove o índice UNIQUE da coluna email (ciphertext com IV aleatório não serve para UNIQUE)
            $table->dropUnique(['email']);

            // 2. Altera email de VARCHAR(255) para TEXT (payload criptografado do Laravel ultrapassa 255 chars)
            $table->text('email')->change();

            // 3. Adiciona o Blind Index: hash HMAC-SHA256 tem exatamente 64 caracteres hexadecimais
            //    O índice UNIQUE garante unicidade real no PostgreSQL e buscas O(log n) no login!
            $table->string('email_hash', 64)->unique();
        });
    }

    /**
     * Reverte a tabela para o formato original caso rodemos migrate:rollback.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email_hash']);
            $table->dropColumn('email_hash');
            $table->string('email')->unique()->change();
        });
    }
};
