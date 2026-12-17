<?php

declare(strict_types=1);

namespace Rogga\Claudinho;

use Illuminate\Contracts\Auth\Authenticatable;
use Rogga\Claudinho\Contracts\ResolvedorDeUsuario;

/**
 * Quem está do outro lado de um identificador de canal, e como se procura por ele.
 *
 * Saiu do Historico quando o arquivo ganhou tela própria: as duas listam conversa de
 * canal externo, as duas precisam pôr nome no número, e as duas decidem se o que foi
 * digitado na busca é telefone ou gente. Duplicar isso seria aceitar que um dia uma
 * das telas atribua a conversa a uma pessoa e a outra atribua a outra — e num registro
 * que existe para auditar, divergir no NOME é o pior lugar para divergir.
 *
 * Instância, e não tudo estático, por causa do cache: ele vale por requisição, e um
 * estático guardaria entre uma requisição do Livewire e a seguinte um nome que o
 * resolver da aplicação já teria mudado.
 */
class Identificacao
{
    /**
     * Nomes já resolvidos nesta instância, por canal+identificador+id.
     *
     * O resolver da aplicação vai ao banco a cada chamada, e a mesma pessoa aparece
     * mais de uma vez na mesma tela — na linha da lista e no cabeçalho da conversa
     * aberta, e no arquivo em todas as conversas do mesmo contato.
     *
     * @var array<string, string>
     */
    private array $usuarios = [];

    /**
     * O resolver já instanciado. `app()` por linha instanciaria de novo tudo que o
     * construtor dele injeta, e quem escreveu aquela classe não contava com isso.
     */
    private ?ResolvedorDeUsuario $resolvedor = null;

    /**
     * O nome de quem respondeu por aquele identificador.
     *
     * Pergunta ao MESMO resolver que o endpoint usa para autenticar a conversa: é o
     * único que sabe mapear telefone para usuário nesta aplicação. O provedor de
     * autenticação padrão não serve sozinho — quem atende pelo WhatsApp costuma
     * viver em outro guard que não o `web`, e ali o id simplesmente não é achado.
     *
     * O id devolvido é conferido contra o gravado na conversa. Resolver que passou a
     * apontar para outra pessoa devolveria o nome de quem NÃO teve aquela conversa —
     * e num histórico que existe para auditar, atribuir a conversa à pessoa errada é
     * pior do que não dar nome nenhum.
     *
     * Sem resolver configurado, com ele quebrado ou com o número que ele não conhece
     * mais, sobra o id. A linha continua identificada pelo canal e pelo
     * identificador, que é o que se procura ali.
     */
    public function usuario(string $canal, string $identificador, int $id): string
    {
        $chave = $canal.'|'.$identificador.'|'.$id;

        if (array_key_exists($chave, $this->usuarios)) {
            return $this->usuarios[$chave];
        }

        $usuario = rescue(fn (): ?Authenticatable => $this->resolvedor()?->resolver($canal, $identificador), null);

        if ($usuario === null || (int) $usuario->getAuthIdentifier() !== $id) {
            return $this->usuarios[$chave] = "usuário #{$id}";
        }

        $nome = self::nome((string) ($usuario->name ?? ''));

        return $this->usuarios[$chave] = $nome !== '' ? $nome : "usuário #{$id}";
    }

    /**
     * O nome em caixa alta, que é como as listas mostram.
     *
     * Uniformizar é o ponto: o cadastro de origem grava parte dos nomes gritando e
     * parte não, e numa coluna estreita a mistura lê como se alguns estivessem
     * marcados — ênfase que ninguém quis dar. Em caixa alta todos pesam igual, e o
     * nome fica distinto do número logo acima, que é a outra coisa que se lê ali.
     *
     * Espaço repetido do cadastro entra na conta: `MAXWELL  F.` sairia com o buraco
     * no meio.
     *
     * Não vale para o `usuário #681` do resolver que não respondeu — aquilo não é
     * nome, é a ausência de um, e gritar a ausência só chamaria atenção para ela.
     */
    public static function nome(string $nome): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $nome)), 'UTF-8');
    }

    /**
     * Só dígitos e a pontuação com que se escreve telefone. Aí é busca por número, e
     * número está no banco.
     *
     * Termo com letra vira busca por nome mesmo que traga dígitos: ninguém digita
     * "joão 47" procurando um telefone.
     */
    public static function ehNumero(string $termo): bool
    {
        return preg_match('/^[\d\s()+.\-]+$/u', $termo) === 1 && self::digitos($termo) !== '';
    }

    /**
     * Pelos dígitos, e não pelo texto digitado: o identificador é gravado como o
     * canal manda, e quem procura cola do jeito que tem em mãos — "(47) 99911-0130"
     * não casaria com `47999110130` se fosse comparado inteiro.
     */
    public static function digitos(string $termo): string
    {
        return (string) preg_replace('/\D+/u', '', $termo);
    }

    /**
     * O resolver da aplicação, ou null quando não há um configurado — o que é o
     * normal em quem nunca ligou o canal externo, e por isso não é erro.
     */
    private function resolvedor(): ?ResolvedorDeUsuario
    {
        if ($this->resolvedor !== null) {
            return $this->resolvedor;
        }

        $classe = (string) config('claudinho.api.resolvedor', '');

        if ($classe === '' || ! is_a($classe, ResolvedorDeUsuario::class, allow_string: true)) {
            return null;
        }

        return $this->resolvedor = app($classe);
    }
}
