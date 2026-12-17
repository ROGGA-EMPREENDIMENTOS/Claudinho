<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O arquivo definitivo: uma linha por conversa ENCERRADA.
     *
     * A `claudinho_conversas` tem uma linha por canal+identificador e é reaproveitada
     * com o estado zerado quando o silêncio passa de `minutos_inatividade` — o que
     * fazia o `minutos_inatividade` acumular duas funções bem diferentes: cortar o
     * contexto que vai à API, que é o que ele existe para fazer, e apagar o que foi
     * dito, que ninguém pediu. Aqui fica a segunda metade, e só isto é definitivo: a
     * tabela viva continua sendo rascunho da conversa em andamento.
     *
     * SEM unique: o mesmo contato encerra conversa quantas vezes quiser, e é
     * justamente a sequência delas que se vem consultar.
     */
    public function up(): void
    {
        Schema::create('claudinho_conversas_arquivadas', function (Blueprint $tabela): void {
            $tabela->id();

            $tabela->string('canal', 40);
            $tabela->string('identificador');

            // Sem foreign key, pelo mesmo motivo da tabela viva: o pacote não presume
            // nome nem chave da tabela de usuários da aplicação.
            //
            // Gravado por conversa, e não por contato: a troca de usuário num mesmo
            // número é um dos motivos de encerramento, e o arquivo precisa dizer quem
            // teve CADA conversa — atribuí-las todas a quem atende o número hoje seria
            // o inverso do que um registro de auditoria serve para fazer.
            $tabela->unsignedBigInteger('user_id');

            // O estado inteiro, no mesmo formato da tabela viva: é o que o Exibicao
            // sabe achatar, e manter os dois iguais é o que deixa a tela do arquivo
            // desenhar as mesmas bolhas do chat sem uma segunda tradução.
            //
            // Em claro, como lá: o conteúdo só contém dado que aquele usuário já tinha
            // permissão de ver, vive no mesmo banco de onde saiu, e cifrar traria de
            // volta a fragilidade de rotação de APP_KEY que a v1.1.1 corrigiu.
            $tabela->json('estado');

            // Prévia e contagem gravadas, e não lidas do JSON na hora de montar a lista.
            //
            // Na tabela viva dá para ler na hora: são no máximo algumas dezenas de
            // linhas, uma por contato. O arquivo cresce para sempre, e abrir a tela
            // passaria a custar desserializar o estado inteiro de toda conversa só para
            // escrever duas linhas de resumo. Com estas colunas a lista nem seleciona o
            // `estado`, que só é lido quando alguém abre uma conversa.
            $tabela->unsignedInteger('falas')->default(0);
            $tabela->string('previa')->nullable();

            // Por que encerrou: inatividade, reinicio, troca_de_usuario ou faxina.
            // Num arquivo de auditoria, "sumiu" e "o gateway mandou reiniciar" são
            // explicações diferentes para a mesma conversa curta.
            $tabela->string('motivo', 20);

            // nullable() não é sobre permitir vazio, e sim sobre o MySQL: a PRIMEIRA
            // coluna TIMESTAMP declarada NOT NULL e sem default ganha, implicitamente,
            // "DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP". Ver o comentário
            // longo na migration da tabela viva.
            //
            // `iniciada_em` vem nula no arquivo de quem atualizou o pacote com conversa
            // já em andamento: a coluna correspondente da tabela viva passou a existir
            // depois delas. Nulo e dito é melhor que um começo inventado.
            $tabela->timestamp('iniciada_em')->nullable();
            $tabela->timestamp('encerrada_em')->nullable()->index();

            $tabela->timestamps();

            // A tela abre por contato e desce para as conversas dele; o índice é o
            // par, na ordem em que a consulta filtra.
            $tabela->index(['canal', 'identificador']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claudinho_conversas_arquivadas');
    }
};
