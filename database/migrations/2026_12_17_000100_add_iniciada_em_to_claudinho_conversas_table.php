<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quando a conversa EM ANDAMENTO começou.
     *
     * O `created_at` não responde isso: a linha é uma por canal+identificador e é
     * reaproveitada a cada conversa nova, então ele marca o primeiro contato daquele
     * número, que pode ser de meses atrás. Sem esta coluna o arquivo saberia dizer
     * quando cada conversa acabou e nunca quando começou — e é o intervalo que se lê
     * num registro de auditoria.
     *
     * Nula nas linhas que já existiam: elas começaram antes de haver onde anotar, e
     * preencher com `created_at` ou com o agora seria gravar um começo inventado.
     */
    public function up(): void
    {
        Schema::table('claudinho_conversas', function (Blueprint $tabela): void {
            $tabela->timestamp('iniciada_em')->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('claudinho_conversas', function (Blueprint $tabela): void {
            $tabela->dropColumn('iniciada_em');
        });
    }
};
