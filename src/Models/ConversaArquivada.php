<?php

declare(strict_types=1);

namespace Rogga\Claudinho\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Uma conversa de canal externo que já encerrou.
 *
 * O par com a ConversaExterna: lá vive a conversa em andamento, uma linha por
 * canal+identificador, reaproveitada a cada silêncio longo; aqui fica o que ela era
 * antes de ser reaproveitada. Uma linha por conversa, para sempre, sem unique —
 * o mesmo contato encerra quantas conversas quiser.
 *
 * Nada neste modelo escreve: quem arquiva é a ConversaExterna::arquivar(), que é a
 * única que tem o estado completo em mãos. Daqui para baixo é só leitura.
 *
 * @property string $canal
 * @property string $identificador
 * @property int $user_id
 * @property array<string, mixed> $estado
 * @property int $falas
 * @property string|null $previa
 * @property string $motivo
 * @property Carbon|null $iniciada_em
 * @property Carbon|null $encerrada_em
 */
class ConversaArquivada extends Model
{
    /**
     * Por que a conversa acabou.
     *
     * Não há um motivo "faxina": o `claudinho:limpar-conversas` arquiva o que
     * encontra vencido, e essas conversas acabaram por inatividade — a faxina é só
     * quando o registro foi varrido, não por que a conversa terminou. Inventar o
     * motivo ali faria a mesma conversa aparecer com explicações diferentes
     * conforme alguém tivesse ou não agendado o comando.
     */
    public const INATIVIDADE = 'inatividade';

    public const TROCA_DE_USUARIO = 'troca_de_usuario';

    public const REINICIO = 'reinicio';

    protected $table = 'claudinho_conversas_arquivadas';

    protected $fillable = [
        'canal', 'identificador', 'user_id', 'estado',
        'falas', 'previa', 'motivo', 'iniciada_em', 'encerrada_em',
    ];

    protected $casts = [
        'estado' => 'array',
        'iniciada_em' => 'datetime',
        'encerrada_em' => 'datetime',
        'user_id' => 'integer',
        'falas' => 'integer',
    ];

    /**
     * As colunas da LISTA, sem o `estado`.
     *
     * O select explícito é o motivo de a prévia e a contagem serem colunas: o estado
     * de uma conversa longa passa dos 100 KB, e a tela do arquivo mostra dezenas de
     * linhas de resumo. Sem isto, abrir a lista baixaria alguns MB de JSON para
     * escrever duas linhas por conversa — e o arquivo só cresce.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeResumo(Builder $query): Builder
    {
        return $query->select([
            'id', 'canal', 'identificador', 'user_id',
            'falas', 'previa', 'motivo', 'iniciada_em', 'encerrada_em',
        ]);
    }

    /**
     * Da mais recente para a mais antiga, que é a ordem em que o arquivo é lido.
     *
     * Por `encerrada_em`, e não por `created_at`: os dois quase sempre coincidem,
     * mas a faxina arquiva de uma vez conversas que acabaram em dias diferentes, e
     * ordenar pelo momento do arquivamento as embaralharia justamente ali.
     *
     * O id desempata porque duas conversas podem ter encerrado no mesmo segundo — a
     * faxina arquiva em lote — e sairiam em ordem indefinida, trocando de lugar
     * entre um render e outro sem nada ter mudado.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRecentes(Builder $query): Builder
    {
        return $query->orderByDesc('encerrada_em')->orderByDesc('id');
    }

    /**
     * As conversas de um contato.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDoContato(Builder $query, string $canal, string $identificador): Builder
    {
        return $query->where('canal', $canal)->where('identificador', $identificador);
    }
}
