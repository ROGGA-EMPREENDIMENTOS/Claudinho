<?php

declare(strict_types=1);

namespace Rogga\Claudinho;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Rogga\Claudinho\Models\ConversaArquivada;
use Rogga\Claudinho\Models\ConversaExterna;

/**
 * As consultas da tela do arquivo.
 *
 * Fora do componente Livewire pelo mesmo motivo do Conversa e do Exibicao: o
 * componente é serializado a cada requisição e existe para desenhar: o que ele
 * guardar vira payload. Aqui ficam as duas perguntas que a tela faz — quem conversou
 * e o que foi dito —, e as duas são respondidas lendo DUAS tabelas.
 *
 * As duas, e não só o arquivo, porque quem consulta não distingue: a conversa de
 * agora está na `claudinho_conversas`, a de ontem na `claudinho_conversas_arquivadas`,
 * e obrigar alguém a procurar em duas telas conforme a hora do dia seria devolver em
 * navegação o problema que o arquivo veio resolver.
 */
class Arquivo
{
    private Identificacao $identificacao;

    /**
     * A última lista de contatos bateu no teto da varredura?
     *
     * Existe para a tela poder dizer até onde procurou. Cap silencioso lê como "não
     * existe essa pessoa", que é conclusão diferente de "não achei entre os mais
     * recentes" — e é justamente a diferença que faz alguém desistir de procurar uma
     * conversa que está lá.
     */
    private bool $atingiuTeto = false;

    public function __construct(?Identificacao $identificacao = null)
    {
        $this->identificacao = $identificacao ?? new Identificacao;
    }

    /**
     * Quem pode ler conversa dos outros.
     *
     * Uma regra só para as duas telas — o painel do chat e o arquivo —, porque é a
     * mesma pergunta: as duas mostram a conversa de terceiros, com os dados que eles
     * consultaram. Dois gates separados dariam a combinação sem sentido de ver a
     * conversa de hoje e não a de ontem.
     *
     * `historico.permissao` vazio NÃO libera geral: cai no gate de administração, que
     * é o mais restritivo dos dois. Ler a conversa dos outros é operação de
     * administração, e um config publicado antes da 2.0 — que não tem a chave
     * nenhuma — precisa herdar o lado seguro.
     */
    public static function podeLer(): bool
    {
        $permissao = config('claudinho.historico.permissao')
            ?: config('claudinho.permissao_admin', 'claudinho_admin');

        return blank($permissao) || (bool) Auth::user()?->can($permissao);
    }

    /**
     * O cabeçalho do contato aberto: quem é, e quantas conversas tem.
     *
     * Vem de uma consulta própria em vez de sair da lista: a lista pode estar
     * filtrada por outra busca — ou nem ter sido montada, numa requisição que só
     * trocou de conversa — e o cabeçalho não pode depender disso para dizer de quem é
     * a conversa que está na tela.
     *
     * @return array<string, mixed>|null
     */
    public function contato(string $canal, string $identificador): ?array
    {
        if (! $this->temTabela()) {
            return null;
        }

        $viva = ConversaExterna::query()
            ->where('canal', $canal)
            ->where('identificador', $identificador)
            ->first();

        // A viva primeiro: o user_id dela é o de agora, e é por ele que o resolver
        // responde. O do arquivo pode ser de antes de uma troca de número.
        $ultima = $viva ?? ConversaArquivada::query()
            ->resumo()
            ->doContato($canal, $identificador)
            ->recentes()
            ->first();

        if ($ultima === null) {
            return null;
        }

        return [
            'canal' => $canal,
            'identificador' => $identificador,
            'usuario' => $this->usuario($canal, $identificador, (int) $ultima->user_id),
            'arquivadas' => $this->quantasArquivadas($canal, $identificador),
            'ativa' => $viva !== null && ! $viva->venceu(),
        ];
    }

    /**
     * As tabelas existem? Cabe a resposta "não" porque as migrations do pacote são
     * carregadas mas não rodadas sozinhas — e esta tela depende de uma migration que
     * só chegou agora, então "ainda não rodei o migrate" é o estado esperado de quem
     * acabou de atualizar.
     *
     * Banco fora do ar também responde "não", em vez de derrubar a página. O erro vai
     * para o log pelo report padrão do rescue.
     */
    public function temTabela(): bool
    {
        return (bool) rescue(fn (): bool => Schema::hasTable((new ConversaArquivada)->getTable())
            && Schema::hasTable((new ConversaExterna)->getTable()), false);
    }

    public function atingiuTeto(): bool
    {
        return $this->atingiuTeto;
    }

    /**
     * Um contato por linha — canal + identificador —, do que falou por último para o
     * que falou primeiro.
     *
     * Contato, e não conversa: o arquivo guarda para sempre, e uma lista plana de
     * conversas viraria a mesma pessoa repetida trinta vezes antes de aparecer a
     * segunda. Quem abre esta tela procura alguém, e só depois escolhe qual das
     * conversas dele quer ler.
     *
     * A busca tem dois caminhos porque os dois campos moram em lugares diferentes, e
     * o custo de cada um é outro:
     *
     *   número  está na tabela — o LIKE resolve, e não há teto de varredura;
     *   nome    não está em lugar nenhum do pacote. Quem sabe é o resolver da
     *           aplicação, uma chamada por contato. Varre os mais recentes até o
     *           `varredura` e filtra fora do SQL.
     *
     * @return array<int, array<string, mixed>>
     */
    public function contatos(string $busca, int $limite, int $varredura): array
    {
        $this->atingiuTeto = false;

        if (! $this->temTabela()) {
            return [];
        }

        $termo = trim($busca);
        $porNumero = $termo !== '' && Identificacao::ehNumero($termo);
        $porNome = $termo !== '' && ! $porNumero;
        $digitos = $porNumero ? Identificacao::digitos($termo) : '';

        // A busca por nome precisa de material para filtrar DEPOIS do SQL, então
        // puxa a varredura inteira; as outras só precisam do que vai ser mostrado.
        $teto = $porNome ? $varredura : $limite;

        $contatos = $this->doArquivo($teto, $digitos);

        // Qualquer contato que esteja no topo global está no topo de pelo menos uma
        // das duas tabelas — por isso bastam os `$teto` de cada lado para o topo do
        // merge sair certo.
        $this->comAsVivas($contatos, $teto, $digitos);

        if ($porNome) {
            $this->atingiuTeto = count($contatos) >= $teto;

            $contatos = array_filter(
                $contatos,
                fn (array $contato): bool => mb_stripos((string) $contato['usuario'], $termo) !== false
            );
        }

        // Ordena depois do merge: cada tabela veio ordenada por si, e o contato que
        // tem conversa nas duas entra com a data mais recente das duas.
        usort($contatos, fn (array $a, array $b): int => [$b['ultima']?->getTimestamp() ?? 0, $b['identificador']]
            <=> [$a['ultima']?->getTimestamp() ?? 0, $a['identificador']]);

        return array_slice(array_values($contatos), 0, $limite);
    }

    /**
     * As conversas de um contato, da mais recente para a mais antiga, com a que está
     * em andamento na frente.
     *
     * @return array<int, array<string, mixed>>
     */
    public function conversas(string $canal, string $identificador, int $limite): array
    {
        if (! $this->temTabela()) {
            return [];
        }

        $linhas = [];

        $viva = ConversaExterna::query()
            ->where('canal', $canal)
            ->where('identificador', $identificador)
            ->first();

        // Linha vazia não entra: é a conversa que o emAndamento() acabou de zerar
        // depois de arquivar, e mostrá-la seria oferecer para abrir um nada que
        // aparece acima da conversa de verdade logo abaixo.
        if ($viva !== null && self::mensagensDe($viva->estado) !== []) {
            $linhas[] = $this->linhaViva($viva);
        }

        $arquivadas = ConversaArquivada::query()
            ->resumo()
            ->doContato($canal, $identificador)
            ->recentes()
            ->limit($limite)
            ->get();

        foreach ($arquivadas as $arquivada) {
            $linhas[] = [
                'tipo' => 'arquivada',
                'id' => (int) $arquivada->id,
                'falas' => (int) $arquivada->falas,
                'previa' => (string) ($arquivada->previa ?? ''),
                'motivo' => (string) $arquivada->motivo,
                'iniciada_em' => $arquivada->iniciada_em,
                'encerrada_em' => $arquivada->encerrada_em,
                'ativa' => false,
                'pendente' => false,
            ];
        }

        return $linhas;
    }

    /**
     * Quantas conversas arquivadas o contato tem, para a tela saber se o `limite`
     * escondeu alguma. Sem isso, a lista cortada leria como a lista inteira.
     */
    public function quantasArquivadas(string $canal, string $identificador): int
    {
        if (! $this->temTabela()) {
            return 0;
        }

        return ConversaArquivada::query()->doContato($canal, $identificador)->count();
    }

    /**
     * Uma conversa inteira, já achatada para a tela.
     *
     * null quando a escolhida sumiu do banco entre o clique e a leitura — a viva pode
     * ter sido zerada pela mensagem que chegou enquanto se lia.
     *
     * @return array<string, mixed>|null
     */
    public function conversa(string $tipo, int $id): ?array
    {
        if (! $this->temTabela()) {
            return null;
        }

        $linha = match ($tipo) {
            'arquivada' => $this->conversaArquivada($id),
            'viva' => $this->conversaViva($id),
            default => null,
        };

        if ($linha === null) {
            return null;
        }

        $mensagens = self::mensagensDe($linha['estado']);

        return $linha + [
            'mensagens' => Exibicao::mensagens($mensagens),
            'pendentes' => (array) ($linha['estado']['pendentes'] ?? []),
        ];
    }

    /**
     * O nome de quem está do outro lado, pelo mesmo resolver que o endpoint usa.
     */
    public function usuario(string $canal, string $identificador, int $id): string
    {
        return $this->identificacao->usuario($canal, $identificador, $id);
    }

    /**
     * Os contatos que têm conversa no arquivo, com a contagem e a última atividade.
     *
     * Dois SELECTs em vez de um: o primeiro agrupa e devolve só número, contagem e
     * data — nada de JSON —, e o segundo lê a prévia e o usuário APENAS da conversa
     * mais recente de cada contato, que é a única que a linha mostra. Ler o estado
     * de todas elas para escrever uma prévia por contato é o que esta tela não pode
     * fazer, porque o arquivo só cresce.
     *
     * `max(id)` é a conversa mais recente DAQUELE contato, e não só por sorte: há
     * uma linha viva por canal+identificador, o `encerrada_em` sai do `updated_at`
     * dela, e esse carimbo só anda para frente. Logo, por contato, a ordem de
     * inserção no arquivo é a ordem cronológica — o que não vale entre contatos
     * diferentes, e por isso a data da linha vem desta conversa e não do max() do
     * grupo.
     *
     * @return array<string, array<string, mixed>>
     */
    private function doArquivo(int $teto, string $digitos): array
    {
        $grupos = ConversaArquivada::query()
            ->selectRaw('canal, identificador, count(*) as conversas, max(encerrada_em) as ultima, max(id) as ultimo')
            ->when($digitos !== '', fn ($query) => $query->where('identificador', 'like', '%'.$digitos.'%'))
            ->groupBy('canal', 'identificador')
            ->orderByDesc('ultima')
            ->limit($teto)
            ->get();

        $ultimas = ConversaArquivada::query()
            ->resumo()
            ->whereIn('id', $grupos->pluck('ultimo')->all())
            ->get()
            ->keyBy('id');

        $contatos = [];

        foreach ($grupos as $grupo) {
            $ultima = $ultimas->get($grupo->ultimo);

            if ($ultima === null) {
                continue;
            }

            $contatos[self::chave((string) $grupo->canal, (string) $grupo->identificador)] = [
                'canal' => (string) $grupo->canal,
                'identificador' => (string) $grupo->identificador,
                'usuario' => $this->usuario((string) $grupo->canal, (string) $grupo->identificador, (int) $ultima->user_id),
                'conversas' => (int) $grupo->conversas,
                'ultima' => $ultima->encerrada_em,
                'previa' => (string) ($ultima->previa ?? ''),
                'ativa' => false,
                'pendente' => false,
            ];
        }

        return $contatos;
    }

    /**
     * Junta a conversa EM ANDAMENTO de cada contato ao que veio do arquivo.
     *
     * O contato que nunca encerrou uma conversa existe só aqui, e precisa aparecer:
     * do contrário, quem está conversando agora pela primeira vez seria invisível na
     * tela que promete mostrar todo mundo.
     *
     * @param  array<string, array<string, mixed>>  $contatos
     */
    private function comAsVivas(array &$contatos, int $teto, string $digitos): void
    {
        $vivas = ConversaExterna::query()
            ->when($digitos !== '', fn ($query) => $query->where('identificador', 'like', '%'.$digitos.'%'))
            ->recentes()
            ->limit($teto)
            ->get();

        foreach ($vivas as $viva) {
            $mensagens = self::mensagensDe($viva->estado);

            // Linha zerada é o rastro de uma conversa já arquivada: ela não é uma
            // conversa a mais na contagem, e a prévia dela está vazia.
            if ($mensagens === []) {
                continue;
            }

            $chave = self::chave((string) $viva->canal, (string) $viva->identificador);
            $anterior = $contatos[$chave] ?? null;

            $contatos[$chave] = [
                'canal' => (string) $viva->canal,
                'identificador' => (string) $viva->identificador,
                'usuario' => $this->usuario((string) $viva->canal, (string) $viva->identificador, (int) $viva->user_id),
                'conversas' => ($anterior['conversas'] ?? 0) + 1,
                // A viva é sempre a mais recente das duas: o arquivo só recebe
                // conversa que já acabou, e a linha viva mexeu depois disso.
                'ultima' => $viva->updated_at,
                'previa' => Exibicao::ultimaFala($mensagens),
                'ativa' => ! $viva->venceu(),
                'pendente' => (array) ($viva->estado['pendentes'] ?? []) !== [],
            ];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function conversaArquivada(int $id): ?array
    {
        $conversa = ConversaArquivada::query()->find($id);

        if ($conversa === null) {
            return null;
        }

        return [
            'tipo' => 'arquivada',
            'id' => (int) $conversa->id,
            'canal' => (string) $conversa->canal,
            'identificador' => (string) $conversa->identificador,
            'usuario' => $this->usuario((string) $conversa->canal, (string) $conversa->identificador, (int) $conversa->user_id),
            'falas' => (int) $conversa->falas,
            'motivo' => (string) $conversa->motivo,
            'iniciada_em' => $conversa->iniciada_em,
            'encerrada_em' => $conversa->encerrada_em,
            'ativa' => false,
            'pendente' => false,
            'estado' => (array) $conversa->estado,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function conversaViva(int $id): ?array
    {
        $conversa = ConversaExterna::query()->find($id);

        return $conversa === null ? null : $this->linhaViva($conversa) + [
            'canal' => (string) $conversa->canal,
            'identificador' => (string) $conversa->identificador,
            'usuario' => $this->usuario((string) $conversa->canal, (string) $conversa->identificador, (int) $conversa->user_id),
            'estado' => (array) $conversa->estado,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linhaViva(ConversaExterna $conversa): array
    {
        $mensagens = self::mensagensDe($conversa->estado);

        return [
            'tipo' => 'viva',
            'id' => (int) $conversa->id,
            'falas' => Exibicao::falas($mensagens),
            'previa' => Exibicao::ultimaFala($mensagens),
            // A viva não tem motivo: ela ainda não acabou, ou acabou pelo silêncio e
            // está só esperando o emAndamento() ou a faxina passarem para arquivá-la.
            'motivo' => null,
            'iniciada_em' => $conversa->iniciada_em,
            'encerrada_em' => $conversa->venceu() ? $conversa->updated_at : null,
            'ativa' => ! $conversa->venceu(),
            'pendente' => (array) ($conversa->estado['pendentes'] ?? []) !== [],
        ];
    }

    /**
     * @param  mixed  $estado
     * @return array<int, array<string, mixed>>
     */
    private static function mensagensDe($estado): array
    {
        return (array) (((array) $estado)['mensagens'] ?? []);
    }

    private static function chave(string $canal, string $identificador): string
    {
        return $canal.'|'.$identificador;
    }
}
