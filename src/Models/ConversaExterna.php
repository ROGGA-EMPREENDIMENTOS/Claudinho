<?php

declare(strict_types=1);

namespace Rogga\Claudinho\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Rogga\Claudinho\Canal;
use Rogga\Claudinho\Conversa;
use Rogga\Claudinho\Exibicao;

/**
 * A conversa de um canal externo (WhatsApp e afins), que não tem estado de Livewire
 * para guardar o histórico.
 *
 * Uma linha por canal+identificador: a conversa é contínua enquanto houver
 * atividade e recomeça depois do silêncio configurado.
 *
 * @property string $canal
 * @property string $identificador
 * @property int $user_id
 * @property array<string, mixed> $estado
 * @property Carbon|null $iniciada_em
 * @property Carbon $expira_em
 * @property Carbon|null $confirmar_ate
 */
class ConversaExterna extends Model
{
    protected $table = 'claudinho_conversas';

    protected $fillable = ['canal', 'identificador', 'user_id', 'estado', 'iniciada_em', 'expira_em', 'confirmar_ate'];

    protected $casts = [
        'estado' => 'array',
        // Quando ESTA conversa começou, que não é o created_at: a linha é uma por
        // canal+identificador e sobrevive a todas as conversas daquele número.
        'iniciada_em' => 'datetime',
        'expira_em' => 'datetime',
        // Sem este cast o valor volta do banco como string e o isPast() da checagem
        // de prazo estoura — 500 em toda resposta de confirmação.
        'confirmar_ate' => 'datetime',
        'user_id' => 'integer',
    ];

    /**
     * A conversa descartada tinha uma alteração esperando confirmação.
     *
     * Propriedade de objeto, não coluna: quem lê é o controller, na mesma
     * requisição que descartou — gravar criaria um campo que alguém teria de
     * lembrar de zerar depois.
     */
    public bool $pendenciaDescartada = false;

    /**
     * Localiza a conversa em andamento do canal, ou começa uma.
     *
     * Vencida não é apagada aqui: é reaproveitada com estado zerado. Isso mantém
     * uma linha por canal+identificador (o unique da tabela) e evita a corrida de
     * duas mensagens quase simultâneas tentarem inserir a mesma chave.
     *
     * Troca de usuário também zera: se o resolver passou a devolver outra pessoa
     * para o mesmo número, o histórico anterior foi respondido sob outro escopo de
     * permissão e não pode continuar no contexto.
     */
    public static function emAndamento(string $canal, string $identificador, int $usuarioId): self
    {
        $conversa = static::query()->firstOrNew([
            'canal' => $canal,
            'identificador' => $identificador,
        ]);

        if (! $conversa->exists || $conversa->venceu() || $conversa->user_id !== $usuarioId) {
            // A pendência morre junto com o histórico, mas não em silêncio: o
            // `confirmar_ate` é a única pista que sobra de que havia alteração
            // esperando, e sem ela quem responde "sim" tarde demais recebe o
            // modelo começando do zero, sem entender por quê.
            //
            // Só no vencimento pelo silêncio, e só para a MESMA pessoa: a troca de
            // usuário também descarta a pendência, e avisar ali contaria a quem
            // assumiu o número que havia uma alteração esperando a de antes.
            $conversa->pendenciaDescartada = $conversa->exists
                && $conversa->venceu()
                && $conversa->user_id === $usuarioId
                && $conversa->confirmar_ate !== null;

            // O que vai ser zerado logo abaixo é gravado ANTES de sumir. Era aqui
            // que o histórico acabava: o `minutos_inatividade` existe para cortar o
            // CONTEXTO que vai à API — histórico de horas atrás confunde o modelo e
            // encarece a resposta —, e de quebra apagava o que tinha sido dito.
            // Cortar o contexto continua certo; apagar o registro nunca foi parte do
            // pedido.
            //
            // Vencida é inatividade mesmo quando o usuário também mudou: o que
            // encerrou a conversa foi o silêncio, e a troca só impede que ela
            // continue. Trocar sem ter vencido é o outro caso, e aí o motivo é a
            // troca.
            if ($conversa->exists) {
                $conversa->arquivar($conversa->venceu()
                    ? ConversaArquivada::INATIVIDADE
                    : ConversaArquivada::TROCA_DE_USUARIO);
            }

            $conversa->fill([
                'user_id' => $usuarioId,
                'estado' => [],
                'iniciada_em' => now(),
                'confirmar_ate' => null,
            ]);
        }

        return $conversa->renovar();
    }

    /**
     * Copia a conversa para o arquivo definitivo e devolve a linha gravada.
     *
     * Chamado por quem está prestes a DESTRUIR o estado — o emAndamento() antes de
     * zerar, o endpoint de reiniciar e a faxina antes de apagar —, e nunca pelo
     * guardar(): arquivar a cada mensagem gravaria uma cópia por fala.
     *
     * Conversa sem mensagem nenhuma não vai: é a linha que o emAndamento() acabou de
     * criar, ou uma já arquivada e zerada. Sem este corte, todo primeiro "oi" de um
     * número novo deixaria uma conversa vazia no arquivo, e a faxina arquivaria de
     * novo o que o vencimento já tinha arquivado.
     *
     * rescue() porque o chamador mais quente é o endpoint, uma vez por mensagem
     * recebida: a migration do arquivo pode não ter rodado na aplicação que acabou de
     * atualizar o pacote, e falhar aqui derrubaria a resposta ao cliente por causa do
     * registro da conversa ANTERIOR. O erro vai para o log pelo report padrão do
     * rescue, que é o que separa isto de engolir a falha.
     */
    public function arquivar(string $motivo): ?ConversaArquivada
    {
        if (! $this->exists || ! (bool) config('claudinho.historico.arquivar', true)) {
            return null;
        }

        $estado = (array) $this->estado;
        $mensagens = (array) ($estado['mensagens'] ?? []);

        if ($mensagens === []) {
            return null;
        }

        return rescue(fn (): ConversaArquivada => ConversaArquivada::query()->create([
            'canal' => (string) $this->canal,
            'identificador' => (string) $this->identificador,
            'user_id' => (int) $this->user_id,
            'estado' => $estado,
            // Gravadas, e não lidas do JSON quando a lista abrir: ver o scopeResumo.
            'falas' => Exibicao::falas($mensagens),
            'previa' => Exibicao::ultimaFala($mensagens) ?: null,
            'motivo' => $motivo,
            'iniciada_em' => $this->iniciada_em,
            // A última atividade, que é quando a conversa de fato acabou — e não o
            // agora, que é quando alguém passou por aqui para arquivá-la. A faxina
            // roda dias depois, e os dois carimbos seriam bem diferentes.
            'encerrada_em' => $this->updated_at,
        ]), null);
    }

    public function venceu(): bool
    {
        return $this->expira_em === null || $this->expira_em->isPast();
    }

    /**
     * Empurra o vencimento para daqui a `minutos_inatividade`. Não grava: quem grava
     * é o guardar(), depois de a resposta ter sido produzida.
     */
    public function renovar(): self
    {
        $this->expira_em = now()->addMinutes(Canal::minutosInatividade());

        return $this;
    }

    public function motor(): Conversa
    {
        return Conversa::de((array) $this->estado);
    }

    public function guardar(Conversa $conversa): void
    {
        $this->estado = $conversa->estado();

        $this->renovar()->save();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVencidas(Builder $query): Builder
    {
        return $query->where('expira_em', '<', now());
    }

    /**
     * Da alteração mais recente para a mais antiga, que é a ordem em que o histórico
     * é lido: quem procura uma conversa está procurando a última.
     *
     * `updated_at` e não `expira_em`: o vencimento anda sozinho com a inatividade
     * configurada, e ordenar por ele misturaria a conversa de agora com a de ontem
     * toda vez que alguém mexesse no prazo.
     *
     * O id desempata porque duas conversas gravadas no mesmo segundo — o gateway
     * entrega em lote — sairiam em ordem indefinida, e a lista trocaria de ordem
     * entre um render e outro sem nada ter mudado.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRecentes(Builder $query): Builder
    {
        return $query->orderByDesc('updated_at')->orderByDesc('id');
    }
}
