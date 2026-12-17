<?php

declare(strict_types=1);

namespace Rogga\Claudinho\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Rogga\Claudinho\Arquivo as Acervo;

/**
 * A tela do arquivo: todo mundo que já conversou pelo canal externo, cada conversa
 * que teve, e o que foi dito em cada uma.
 *
 * Tela própria, e não mais uma aba no painel do chat, porque o que se faz aqui é
 * outra coisa. O painel do Historico responde "o que está acontecendo agora" — a
 * conversa em andamento de cada número, ao lado da conversa de quem está olhando, em
 * duas colunas estreitas. Aqui se desce no tempo: contato, conversa, mensagem. São
 * três níveis, e três níveis não cabem em 38 rem ao lado de um chat.
 *
 * Componente, e não rota do pacote: o Claudinho não registra página web nenhuma — só
 * o endpoint dos canais —, e quem sabe o layout, o menu e o middleware é a aplicação.
 * Põe-se numa rota dela:
 *
 *     Route::get('/assistente/arquivo', fn () => view('arquivo'))
 *         ->middleware(['auth', 'can:claudinho_admin']);
 *
 *     <livewire:claudinho.arquivo />
 *
 * O `can` da rota é cinto e suspensório: o componente recusa sozinho, no mount e em
 * toda ação, porque é ele que sabe qual gate o pacote usa.
 */
class Arquivo extends Component
{
    /** Filtro por número ou nome — a lista passa das dezenas em pouco tempo. */
    public string $busca = '';

    /**
     * O contato aberto. null é a lista de contatos.
     *
     * Locked: é o par que vai ao banco buscar conversa alheia. O gate é revalidado em
     * toda ação de qualquer forma, mas não há motivo para deixar o alvo editável pelo
     * cliente.
     */
    #[Locked]
    public ?string $canal = null;

    #[Locked]
    public ?string $identificador = null;

    /** 'arquivada' ou 'viva'; vazio é a lista de conversas do contato. */
    #[Locked]
    public string $tipo = '';

    #[Locked]
    public ?int $conversaId = null;

    /**
     * Quantas páginas de cada lista já foram pedidas.
     *
     * Existe porque o arquivo não para de crescer e nenhum dos dois cortes pode ser
     * silencioso: lista truncada sem o botão lê como lista inteira, e é assim que
     * alguém conclui que uma conversa não existe.
     */
    public int $paginasDeContatos = 1;

    public int $paginasDeConversas = 1;

    private ?Acervo $acervo = null;

    /**
     * Quem pode abrir esta tela.
     *
     * O MESMO gate do painel do histórico, e de propósito: os dois mostram a conversa
     * de outras pessoas, com os dados que elas consultaram. Quem pode ler uma lista
     * pode ler a outra, e separar os dois gates criaria a combinação sem sentido de
     * ver a conversa de hoje e não a de ontem.
     *
     * O `historico.habilitado` NÃO entra aqui. Ele desliga o relógio no header do
     * chat, que é decisão de layout daquela tela; esta só existe onde a aplicação a
     * colocou, e colocá-la já é a decisão de tê-la.
     */
    public static function disponivel(): bool
    {
        return Acervo::podeLer();
    }

    public function mount(): void
    {
        $this->autoriza();
    }

    public function render()
    {
        return view('claudinho::livewire.arquivo');
    }

    public function temTabela(): bool
    {
        return $this->acervo()->temTabela();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function contatos(): array
    {
        $this->autoriza();

        return $this->acervo()->contatos(
            $this->busca,
            $this->limitePagina() * max(1, $this->paginasDeContatos),
            max(1, (int) config('claudinho.historico.varredura', 200)),
        );
    }

    /**
     * A busca por nome parou no teto da varredura? A tela diz até onde procurou.
     */
    public function atingiuTeto(): bool
    {
        return $this->acervo()->atingiuTeto();
    }

    /**
     * As conversas do contato aberto, da mais recente para a mais antiga.
     *
     * @return array<int, array<string, mixed>>
     */
    public function conversas(): array
    {
        if ($this->canal === null || $this->identificador === null) {
            return [];
        }

        $this->autoriza();

        return $this->acervo()->conversas(
            $this->canal,
            $this->identificador,
            $this->limitePagina() * max(1, $this->paginasDeConversas),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function conversa(): ?array
    {
        if ($this->tipo === '' || $this->conversaId === null) {
            return null;
        }

        $this->autoriza();

        return $this->acervo()->conversa($this->tipo, $this->conversaId);
    }

    /**
     * O cabeçalho do contato aberto — quem é e quantas conversas tem —, ou null
     * quando a lista é o que está na tela.
     *
     * @return array<string, mixed>|null
     */
    public function contato(): ?array
    {
        if ($this->canal === null || $this->identificador === null) {
            return null;
        }

        $this->autoriza();

        return $this->acervo()->contato($this->canal, $this->identificador);
    }

    public function abrirContato(string $canal, string $identificador): void
    {
        $this->autoriza();

        $this->canal = $canal;
        $this->identificador = $identificador;
        $this->paginasDeConversas = 1;

        $this->fecharConversa();
    }

    public function abrir(string $tipo, int $id): void
    {
        $this->autoriza();

        // Só os dois que o Acervo sabe ler. Vem do clique, e o que vem do cliente
        // não escolhe tabela.
        if (! in_array($tipo, ['arquivada', 'viva'], strict: true)) {
            return;
        }

        $this->tipo = $tipo;
        $this->conversaId = $id;
    }

    public function fecharConversa(): void
    {
        $this->tipo = '';
        $this->conversaId = null;
    }

    public function fecharContato(): void
    {
        $this->canal = null;
        $this->identificador = null;

        $this->fecharConversa();
    }

    public function verMaisContatos(): void
    {
        $this->paginasDeContatos++;
    }

    public function verMaisConversas(): void
    {
        $this->paginasDeConversas++;
    }

    /**
     * Busca nova recomeça da primeira página: manter a página de antes faria o
     * primeiro termo digitado trazer centenas de linhas de uma vez.
     */
    public function updatedBusca(): void
    {
        $this->paginasDeContatos = 1;
    }

    /**
     * Quantas linhas cabem numa página de cada lista. A tela também lê, para saber
     * se o que mostrou foi tudo.
     */
    public function limitePagina(): int
    {
        return max(1, (int) config('claudinho.historico.limite', 30));
    }

    /**
     * Uma instância por requisição: é nela que vive o cache de nomes, e o resolver da
     * aplicação vai ao banco a cada chamada.
     */
    private function acervo(): Acervo
    {
        return $this->acervo ??= new Acervo;
    }

    private function autoriza(): void
    {
        abort_unless(static::disponivel(), 403);
    }
}
