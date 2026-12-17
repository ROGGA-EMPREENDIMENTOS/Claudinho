<?php

declare(strict_types=1);

namespace Rogga\Claudinho\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Rogga\Claudinho\Models\ConversaArquivada;
use Rogga\Claudinho\Models\ConversaExterna;

class LimparConversas extends Command
{
    protected $signature = 'claudinho:limpar-conversas {--dias=7 : Apaga vencidas há mais dias que isto}';

    protected $description = 'Arquiva e apaga conversas de canais externos já vencidas.';

    /**
     * A conversa vencida não é apagada na hora de propósito: o emAndamento() a
     * reaproveita com estado zerado, o que evita corrida no unique da tabela. Este
     * comando é só a faxina do que ficou para trás — agende no schedule da aplicação.
     *
     * Apagar aqui já não perde o que foi dito: cada linha é arquivada antes. É o
     * caso de quem venceu e nunca mais voltou — o emAndamento() nunca passou por ela
     * para arquivar, e sem este passo a faxina seria o último lugar onde o histórico
     * sumia. O motivo é inatividade, que é o que de fato encerrou a conversa; a
     * faxina é só quando o registro foi varrido.
     *
     * Em lotes, e com os modelos carregados: arquivar precisa do estado, e um
     * delete() de query não traz linha nenhuma para ler. chunkById porque o lote
     * seguinte é buscado por `id >` — as linhas apagadas não deslocam o cursor,
     * como deslocariam num chunk por offset.
     */
    public function handle(): int
    {
        $dias = max(0, (int) $this->option('dias'));

        $apagadas = 0;
        $arquivadas = 0;

        ConversaExterna::query()
            ->vencidas()
            ->where('updated_at', '<', now()->subDays($dias))
            ->chunkById(100, function (Collection $conversas) use (&$apagadas, &$arquivadas): void {
                foreach ($conversas as $conversa) {
                    // Nula quando a conversa está vazia — já arquivada e zerada pelo
                    // emAndamento(), ou um "oi" que nunca virou nada. Apagar essa
                    // linha não perde história nenhuma.
                    $arquivadas += $conversa->arquivar(ConversaArquivada::INATIVIDADE) !== null ? 1 : 0;

                    $conversa->delete();
                    $apagadas++;
                }
            });

        $this->info("Conversas apagadas: {$apagadas} (arquivadas antes: {$arquivadas}).");

        return self::SUCCESS;
    }
}
