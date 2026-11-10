<?php

declare(strict_types=1);

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Rogga\Claudinho\Canal;
use Rogga\Claudinho\Claude;
use Rogga\Claudinho\Confirmacao;
use Rogga\Claudinho\Livewire\Chat;
use Rogga\Claudinho\Livewire\Configuracoes;
use Rogga\Claudinho\Midia\Recebedor;
use Rogga\Claudinho\Models\Configuracao;
use Rogga\Claudinho\Transcricao;

// Só este arquivo precisa de banco. Migra na mão em vez de usar RefreshDatabase
// porque a trait roda no setUp, antes do skip abaixo — e o :memory: do testbench
// já nasce vazio em cada teste, então não há o que reverter no fim.
beforeEach(function () {
    exigeBanco();
});

it('grava a chave da API criptografada, não em texto puro', function () {
    Configuracao::definir('api_key', 'sk-ant-api03-super-secreta');

    $bruto = (string) DB::table('claudinho_configuracoes')->where('chave', 'api_key')->value('valor');

    expect($bruto)
        ->not->toContain('sk-ant-api03-super-secreta')
        ->and(Configuracao::valor('api_key'))->toBe('sk-ant-api03-super-secreta');
});

it('faz o valor gravado em tela vencer o config', function () {
    config()->set('claudinho.model', 'claude-sonnet-5');

    expect(Configuracao::valor('model', config('claudinho.model')))->toBe('claude-sonnet-5');

    Configuracao::definir('model', 'claude-opus-5');

    expect(Configuracao::valor('model', config('claudinho.model')))->toBe('claude-opus-5');
});

it('trata valor vazio como ausente, voltando para o config', function () {
    config()->set('claudinho.api_key', 'do-env');

    Configuracao::definir('api_key', 'da-tela');
    expect(Configuracao::valor('api_key', config('claudinho.api_key')))->toBe('da-tela');

    // É assim que o botão Limpar devolve o controle para o .env.
    Configuracao::definir('api_key', null);
    expect(Configuracao::valor('api_key', config('claudinho.api_key')))->toBe('do-env');
});

it('usa no payload da API o modelo definido em tela', function () {
    config()->set('claudinho.model', 'claude-sonnet-5');
    Configuracao::definir('model', 'claude-opus-5');
    Configuracao::definir('api_key', 'sk-ant-da-tela');

    fakeStream([['type' => 'message_stop']]);

    eventosDe((new Claude)->stream([['role' => 'user', 'content' => 'oi']]));

    httpClaude()->assertSent(
        fn ($request) => $request['model'] === 'claude-opus-5'
            && $request->header('x-api-key') === ['sk-ant-da-tela']
    );
});

it('esconde a engrenagem de quem não tem a permissão', function () {
    comoAdmin(permitido: false);

    Livewire::test(Chat::class)
        ->assertDontSee('claudinho-abrir-configuracoes', false)
        ->assertDontSee('Configurações do Claudinho');
});

it('mostra a engrenagem para quem tem a permissão', function () {
    comoAdmin();

    Livewire::test(Chat::class)
        ->assertSee('claudinho-abrir-configuracoes', false)
        ->assertSee('aria-label="Configurações"', false);
});

it('salva modelo e chave pelo componente de configurações', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)
        ->set('modelo', 'claude-haiku-4-5')
        ->set('chaveNova', 'sk-ant-api03-uma-chave-bem-longa')
        ->call('salvar')
        ->assertHasNoErrors()
        // O campo é só de escrita: precisa sair limpo para não voltar no HTML.
        ->assertSet('chaveNova', '')
        ->assertDispatched('claudinho-configuracoes-salvas');

    expect(Configuracao::valor('model'))->toBe('claude-haiku-4-5')
        ->and(Configuracao::valor('api_key'))->toBe('sk-ant-api03-uma-chave-bem-longa');
});

it('mantém a chave atual quando o campo é enviado em branco', function () {
    comoAdmin();
    Configuracao::definir('api_key', 'sk-ant-api03-a-que-ja-existia');

    Livewire::test(Configuracoes::class)
        ->set('modelo', 'claude-opus-5')
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Configuracao::valor('api_key'))->toBe('sk-ant-api03-a-que-ja-existia');
});

it('nunca coloca a chave gravada no HTML da tela, em aba nenhuma', function () {
    comoAdmin();
    Configuracao::definir('api_key', 'sk-ant-api03-nao-pode-aparecer');

    // Todas as abas, e não só a da chave: o segredo vaza pelo HTML inteiro, e uma aba
    // nova amanhã não pode escapar deste teste por esquecimento.
    foreach (['assistente', 'conexao', 'canais'] as $aba) {
        $html = Livewire::test(Configuracoes::class)->set('aba', $aba)->html();

        expect($html)->not->toContain('sk-ant-api03-nao-pode-aparecer');
    }

    // Mas a dica mascarada confirma qual chave está valendo, na aba dela.
    expect(Livewire::test(Configuracoes::class)->set('aba', 'conexao')->html())
        ->toContain('sk-ant-a');
});

it('recusa abrir as configurações para quem não tem a permissão', function () {
    comoAdmin(permitido: false);

    // O abort acontece no mount, então não dá para encadear set()/call() depois:
    // sem componente montado, o Livewire responde 404 e esconderia o 403.
    Livewire::test(Configuracoes::class)->assertForbidden();
});

it('revalida a permissão em cada gravação, não só ao montar', function () {
    comoAdmin();

    $componente = Livewire::test(Configuracoes::class);

    // Permissão revogada com a tela já aberta. mount() roda uma vez; se salvar()
    // não checasse por conta própria, a gravação passaria.
    Gate::define('claudinho_admin', fn (): bool => false);

    $componente->set('modelo', 'claude-opus-5')->call('salvar')->assertForbidden();

    expect(Configuracao::valor('model'))->toBeNull();
});

it('rejeita chave curta demais para ser válida', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)
        ->set('modelo', 'claude-opus-5')
        ->set('chaveNova', 'sk-ant-curta')
        ->call('salvar')
        ->assertHasErrors(['chaveNova' => 'min']);

    expect(Configuracao::valor('api_key'))->toBeNull();
});

it('sobrevive à tabela ainda não migrada, caindo no config', function () {
    config()->set('claudinho.model', 'claude-sonnet-5');
    config()->set('claudinho.api_key', 'do-env');

    Schema::drop('claudinho_configuracoes');

    expect(Configuracao::todas())->toBe([])
        ->and(Configuracao::valor('model', config('claudinho.model')))->toBe('claude-sonnet-5')
        ->and(Configuracao::valor('api_key', config('claudinho.api_key')))->toBe('do-env');
});

/**
 * Grava uma linha cifrada por OUTRA chave, que é o que sobra no banco depois de
 * rotacionar a APP_KEY (ou de apontar o app para um banco populado por outro
 * ambiente). O ciphertext é bem formado; o que falha é o MAC.
 */
function linhaIlegivel(string $chave, string $valor = 'valor-antigo'): void
{
    $outraChave = new Encrypter(random_bytes(32), (string) config('app.cipher'));

    DB::table('claudinho_configuracoes')->insert([
        'chave' => $chave,
        'valor' => $outraChave->encryptString($valor),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Insert direto na tabela não passa por definir(), então a memória fica velha.
    Configuracao::esquecer();
}

it('regrava por cima de valor cifrado com outra APP_KEY', function () {
    linhaIlegivel('api_key', 'sk-ant-da-chave-antiga');

    // A leitura já era tolerante: linha ilegível conta como ausente.
    expect(Configuracao::valor('api_key', 'do-env'))->toBe('do-env');

    // E a escrita não era: o isDirty() de dentro do save() decifrava o valor
    // gravado para comparar com o novo e estourava DecryptException aqui, antes
    // de escrever — deixando o usuário sem caminho de volta.
    Configuracao::definir('api_key', 'sk-ant-a-nova');

    expect(Configuracao::valor('api_key'))->toBe('sk-ant-a-nova');
});

it('limpa por cima de valor cifrado com outra APP_KEY', function () {
    config()->set('claudinho.api_key', 'do-env');
    linhaIlegivel('api_key');

    // Caminho do botão Limpar: grava null, que devolve o controle ao env.
    Configuracao::definir('api_key', null);

    expect(Configuracao::valor('api_key', config('claudinho.api_key')))->toBe('do-env');
});

it('deixa a tela de configurações recuperar de linhas ilegíveis', function () {
    comoAdmin();
    linhaIlegivel('model', 'claude-sonnet-5');
    linhaIlegivel('api_key', 'sk-ant-da-chave-antiga');

    Livewire::test(Configuracoes::class)
        ->set('modelo', 'claude-opus-5')
        ->set('chaveNova', 'sk-ant-api03-uma-chave-bem-longa')
        ->call('salvar')
        ->assertHasNoErrors()
        ->assertDispatched('claudinho-configuracoes-salvas');

    expect(Configuracao::valor('model'))->toBe('claude-opus-5')
        ->and(Configuracao::valor('api_key'))->toBe('sk-ant-api03-uma-chave-bem-longa');
});

it('grava na mesma linha em vez de recriar o registro', function () {
    Configuracao::definir('model', 'claude-sonnet-5');
    $id = DB::table('claudinho_configuracoes')->where('chave', 'model')->value('id');

    Configuracao::definir('model', 'claude-opus-5');

    // Recriar a linha seria a saída fácil para o DecryptException, mas perde o
    // registro e corre risco no unique de chave.
    expect(DB::table('claudinho_configuracoes')->where('chave', 'model')->value('id'))->toBe($id)
        ->and(DB::table('claudinho_configuracoes')->where('chave', 'model')->count())->toBe(1);
});

it('grava modelo que não está na lista de sugestões do config', function () {
    comoAdmin();

    // Lançamento da Anthropic entra em produção pelo campo de texto, sem esperar
    // uma versão do pacote com o id na lista.
    Livewire::test(Configuracoes::class)
        ->set('modelo', 'claude-modelo-que-ainda-nao-existe-9')
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Configuracao::valor('model'))->toBe('claude-modelo-que-ainda-nao-existe-9')
        ->and(Livewire::test(Configuracoes::class)->instance()->modelosSugeridos())
        ->not->toHaveKey('claude-modelo-que-ainda-nao-existe-9');
});

it('recusa modelo com formato que a API nunca aceitaria', function () {
    comoAdmin();
    Configuracao::definir('model', 'claude-sonnet-5');

    // Espaço e maiúscula na tela viram 400 na primeira pergunta — longe daqui,
    // e sem dizer a quem digitou o que estava errado.
    Livewire::test(Configuracoes::class)
        ->set('modelo', 'Claude Sonnet 5')
        ->call('salvar')
        ->assertHasErrors(['modelo' => 'regex']);

    expect(Configuracao::valor('model'))->toBe('claude-sonnet-5');
});

/**
 * ===========================================
 * Interruptores de canal e documentação da API
 * ===========================================
 */
it('grava e devolve os interruptores de canal', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)
        ->assertSet('flutuante', true)
        // O padrão do atendimento é DESLIGADO: atualizar o pacote não abre endpoint.
        ->assertSet('api', false)
        ->set('api', true)
        ->call('salvar');

    expect(Configuracao::booleano('api_ativa', false))->toBeTrue();

    Livewire::test(Configuracoes::class)
        ->set('flutuante', false)
        ->set('api', false)
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Configuracao::booleano('flutuante_ativo', true))->toBeFalse()
        ->and(Configuracao::booleano('api_ativa', true))->toBeFalse();

    // E voltam para a tela como foram gravados.
    Livewire::test(Configuracoes::class)
        ->assertSet('flutuante', false)
        ->assertSet('api', false);
});

it('guarda booleano como 1/0, porque a coluna é texto', function () {
    Configuracao::definirBooleano('api_ativa', false);

    // "false" em texto seria verdadeiro — o erro clássico de flag em tabela
    // chave/valor. O valor cru precisa ser '0'.
    expect(Configuracao::valor('api_ativa'))->toBe('0')
        ->and(Configuracao::booleano('api_ativa', true))->toBeFalse();

    Configuracao::definirBooleano('api_ativa', true);

    expect(Configuracao::booleano('api_ativa', false))->toBeTrue();
});

it('cai no config quando o interruptor nunca foi gravado', function () {
    config()->set('claudinho.flutuante.ativo', false);

    comoAdmin();

    Livewire::test(Configuracoes::class)->assertSet('flutuante', false);
});

it('esconde o botão flutuante quando desligado em tela', function () {
    Configuracao::definirBooleano('flutuante_ativo', false);

    Livewire::test(Chat::class, ['flutuante' => true])
        ->assertDontSee('Abrir o assistente')
        ->assertDontSee('role="dialog"', false);

    // O card na página não obedece a este interruptor: quem o colocou ali foi a
    // aplicação, e não cabe a uma configuração de tela escondê-lo.
    Livewire::test(Chat::class)->assertSee('wire:submit="enviar"', false);
});

it('mostra o botão flutuante de volta quando religado', function () {
    Configuracao::definirBooleano('flutuante_ativo', false);
    Livewire::test(Chat::class, ['flutuante' => true])->assertDontSee('Abrir o assistente');

    Configuracao::definirBooleano('flutuante_ativo', true);
    Livewire::test(Chat::class, ['flutuante' => true])->assertSee('Abrir o assistente');
});

it('diagnostica o que falta para a API funcionar', function () {
    comoAdmin();
    config()->set('claudinho.api.token', null);
    config()->set('claudinho.api.resolvedor', null);

    $situacao = Livewire::test(Configuracoes::class)->instance()->situacaoApi();

    // Desligado, sem token, sem resolvedor — só a migration está feita.
    expect($situacao['pronta'])->toBeFalse()
        ->and(collect($situacao['itens'])->pluck('ok')->all())->toBe([false, false, false, true]);

    $textos = collect($situacao['itens'])->pluck('texto')->implode(' ');

    expect($textos)->toContain('Atendimento desligado')
        ->toContain('Sem token')
        // O resolvedor é o único item que a tela não resolve: é uma classe.
        ->toContain('claudinho.api.resolvedor');
});

it('fica pronta quando tudo foi resolvido em tela, menos o resolvedor que é código', function () {
    comoAdmin();
    config()->set('claudinho.api.resolvedor', ResolvedorFake::class);

    $componente = Livewire::test(Configuracoes::class)->set('api', true)->call('salvar');

    $componente->call('gerarToken');

    $situacao = $componente->instance()->situacaoApi();

    expect($situacao['pronta'])->toBeTrue()
        ->and($situacao['ativa'])->toBeTrue();
});

it('mostra a URL real do ambiente na documentação', function () {
    comoAdmin();
    config()->set('claudinho.api.habilitado', true);
    config()->set('claudinho.api.prefixo', 'bot/v1');

    $componente = Livewire::test(Configuracoes::class)->set('aba', 'canais');

    expect($componente->instance()->situacaoApi()['url'])->toEndWith('/bot/v1/conversa');

    // Documentação embutida, e não link: só ela sabe a URL deste ambiente.
    $componente->assertSee('Documentação da API')->assertSee('bot/v1/conversa');
});

it('gera o token, mostra uma vez e guarda mascarado', function () {
    comoAdmin();

    $componente = Livewire::test(Configuracoes::class)->set('aba', 'canais');

    expect($componente->instance()->tokenEmUso()['origem'])->toBe('ausente');

    $componente->call('gerarToken');

    $gerado = $componente->get('tokenGerado');

    // Mostrado inteiro nesta resposta: quem opera precisa copiar para o gateway.
    expect($gerado)->toStartWith('clau_')
        ->and(mb_strlen($gerado))->toBe(53)
        ->and(Configuracao::valor('api_token'))->toBe($gerado);

    $componente->assertSee($gerado)->assertSee('não será mostrado de novo');

    // E some na interação seguinte, sobrando só a máscara.
    $componente->call('salvar');

    expect($componente->get('tokenGerado'))->toBe('');

    $recarregado = Livewire::test(Configuracoes::class)->set('aba', 'canais');

    expect($recarregado->instance()->tokenEmUso()['origem'])->toBe('tela')
        ->and($recarregado->get('tokenGerado'))->toBe('');

    $recarregado->assertDontSee($gerado);
});

it('guarda o token criptografado, não em texto puro', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)->call('gerarToken');

    $bruto = (string) DB::table('claudinho_configuracoes')->where('chave', 'api_token')->value('valor');

    expect($bruto)->not->toContain('clau_')
        ->and(Configuracao::valor('api_token'))->toStartWith('clau_');
});

it('troca e revoga o token', function () {
    comoAdmin();

    $componente = Livewire::test(Configuracoes::class);

    $componente->call('gerarToken');
    $primeiro = $componente->get('tokenGerado');

    $componente->call('gerarToken');

    // Gerar de novo invalida o anterior na hora: é rotação, não acúmulo.
    expect($componente->get('tokenGerado'))->not->toBe($primeiro)
        ->and(Configuracao::valor('api_token'))->not->toBe($primeiro);

    $componente->call('revogarToken');

    expect(Configuracao::valor('api_token'))->toBeNull()
        ->and($componente->instance()->tokenEmUso()['origem'])->toBe('ausente');
});

it('exige a permissão para mexer no token', function () {
    comoAdmin();
    $componente = Livewire::test(Configuracoes::class);

    Gate::define('claudinho_admin', fn (): bool => false);

    $componente->call('gerarToken')->assertForbidden();

    expect(Configuracao::valor('api_token'))->toBeNull();
});

it('mostra as palavras de confirmação já normalizadas, que é como elas casam', function () {
    // "Sim!" no config aprova quem responde "sim": o casamento é sobre o texto
    // normalizado. Mostrar a palavra crua faria a tela prometer uma pontuação que
    // não conta, e alguém iria caçar um erro que não existe.
    config()->set('claudinho.api.palavras_confirmacao', ['Sim!', 'CONFIRMO', 'sim', '  ']);

    expect((new Configuracoes)->regrasDoCanal()['palavras'])->toBe(['sim', 'confirmo']);
});

it('avisa quando não há palavra alguma que aprove', function () {
    // Lista vazia não aprova nada, por decisão do Confirmacao. Visto do WhatsApp,
    // isso parece o assistente ignorando o "sim" — a tela tem de dizer o motivo.
    config()->set('claudinho.api.palavras_confirmacao', []);

    expect((new Configuracoes)->regrasDoCanal()['palavras'])->toBe([]);
});

it('informa prazos, ações e instruções do canal como o endpoint vai aplicá-los', function () {
    config()->set('claudinho.api.acoes', false);
    config()->set('claudinho.api.minutos_inatividade', 45);
    config()->set('claudinho.api.minutos_confirmacao', 2);
    config()->set('claudinho.api.instrucoes', '  Nada de tabela.  ');

    expect((new Configuracoes)->regrasDoCanal())
        ->toMatchArray([
            'acoes' => false,
            'minutos_inatividade' => 45,
            'minutos_confirmacao' => 2,
            'instrucoes' => 'Nada de tabela.',
        ]);
});

it('mostra os hosts de mídia em minúsculas, como o Recebedor os compara', function () {
    config()->set('claudinho.api.midias.habilitado', true);
    config()->set('claudinho.api.midias.hosts', ['Mmg.Whatsapp.NET', ' ', 'cdn.gateway.com']);
    config()->set('claudinho.api.midias.destino', 'App\\Claudinho\\AnexoDoChamado');

    expect((new Configuracoes)->midiasEmUso())
        ->toMatchArray([
            'habilitado' => true,
            'hosts' => ['mmg.whatsapp.net', 'cdn.gateway.com'],
            'destino' => 'AnexoDoChamado',
        ]);
});

it('cai nos padrões do Recebedor quando o config foi publicado antes da 1.7', function () {
    // O mergeConfigFrom é raso: quem publicou o config na 1.6 tem o bloco `api`
    // dele e nenhuma chave `midias`. Sem o padrão, a tela anunciaria "nenhum tipo
    // aceito" e "0 MB" numa instalação que aceita os sete tipos.
    config()->set('claudinho.api.midias', ['habilitado' => true, 'destino' => null]);

    expect((new Configuracoes)->midiasEmUso())
        ->toMatchArray([
            'tipos' => Recebedor::TIPOS_PADRAO,
            'hosts' => [],
            'max_mb' => 20.0,
            'max_por_mensagem' => 3,
            'timeout' => 20,
            'instrucao_propria' => false,
        ]);
});

it('grava as regras do canal em tela, e elas passam a vencer o config', function () {
    comoAdmin();

    config()->set('claudinho.api.acoes', true);
    config()->set('claudinho.api.minutos_inatividade', 30);
    config()->set('claudinho.api.minutos_confirmacao', 5);
    config()->set('claudinho.api.palavras_confirmacao', ['sim']);
    config()->set('claudinho.api.instrucoes', 'Do arquivo.');
    config()->set('claudinho.api.midias.hosts', ['do-arquivo.exemplo.com']);

    Livewire::test(Configuracoes::class)
        ->set('acoes', false)
        ->set('minutosInatividade', '45')
        ->set('minutosConfirmacao', '2')
        ->set('palavras', "pode ir\nautorizo")
        ->set('instrucoes', 'Da tela.')
        // A URI assinada inteira, como ela aparece no log e no painel do gateway.
        ->set('hostsDeMidia', 'https://MMG.whatsapp.net/v/t62.7118-24/123?ccb=11-4')
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Canal::acoes())->toBeFalse()
        ->and(Canal::minutosInatividade())->toBe(45)
        ->and(Canal::minutosConfirmacao())->toBe(2)
        ->and(Canal::palavras())->toBe(['pode ir', 'autorizo'])
        ->and(Canal::instrucoes())->toBe('Da tela.')
        // Guardado só o host, que é o que o Recebedor compara.
        ->and(Canal::hostsDeMidia())->toBe(['mmg.whatsapp.net']);
});

it('devolve a regra do config quando o campo do canal é esvaziado', function () {
    comoAdmin();

    config()->set('claudinho.api.minutos_inatividade', 30);
    config()->set('claudinho.api.palavras_confirmacao', ['sim']);

    $componente = Livewire::test(Configuracoes::class)
        ->set('minutosInatividade', '45')
        ->set('palavras', 'autorizo')
        ->call('salvar');

    expect(Canal::minutosInatividade())->toBe(45);

    // Esvaziar não é gravar zero nem lista vazia: é devolver o controle ao arquivo,
    // igual ao Limpar da chave da API.
    $componente->set('minutosInatividade', '')
        ->set('palavras', '')
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Canal::minutosInatividade())->toBe(30)
        ->and(Canal::palavras())->toBe(['sim']);
});

it('recusa prazo fora da faixa sem gravar nada', function () {
    comoAdmin();

    config()->set('claudinho.api.minutos_confirmacao', 5);

    Livewire::test(Configuracoes::class)
        ->set('minutosConfirmacao', '0')
        ->call('salvar')
        ->assertHasErrors('minutosConfirmacao');

    expect(Canal::minutosConfirmacao())->toBe(5);
});

it('faz a palavra gravada em tela aprovar a confirmação do canal', function () {
    comoAdmin();

    config()->set('claudinho.api.palavras_confirmacao', ['sim']);

    Livewire::test(Configuracoes::class)->set('palavras', 'pode ir')->call('salvar');

    // Quem decide a aprovação é o Confirmacao, e ele passou a perguntar ao Canal.
    // Sem isso, a tela gravaria uma palavra que ninguém consulta — e o "sim" do
    // config seguiria aprovando por trás.
    expect(Confirmacao::aprovada('Pode ir!'))->toBeTrue()
        ->and(Confirmacao::aprovada('sim'))->toBeFalse();
});

it('desenha os campos do canal com o que está valendo', function () {
    comoAdmin();

    config()->set('claudinho.api.minutos_inatividade', 30);
    Configuracao::definir('api_midias_hosts', 'mmg.whatsapp.net');

    $html = Livewire::test(Configuracoes::class)->set('aba', 'canais')->html();

    expect($html)
        ->toContain('claudinho-inatividade')
        ->toContain('claudinho-confirmacao')
        ->toContain('claudinho-palavras')
        ->toContain('claudinho-instrucoes')
        ->toContain('claudinho-hosts')
        // O valor do arquivo aparece como placeholder do campo vazio: sem ele, vazio
        // parece zero em vez de "usa o config".
        ->toContain('placeholder="30"')
        ->toContain('mmg.whatsapp.net');
});

it('grava o interruptor e a chave da transcrição, e faz os dois vencerem o config', function () {
    comoAdmin();

    config()->set('claudinho.transcricao.habilitado', false);
    config()->set('claudinho.transcricao.chave', 'AIza-do-env');

    Livewire::test(Configuracoes::class)
        ->set('transcricao', true)
        ->set('chaveDeTranscricaoNova', 'AIza-da-tela-com-tamanho-suficiente')
        ->call('salvar')
        ->assertHasNoErrors();

    expect(Transcricao::habilitada())->toBeTrue()
        ->and(Transcricao::chave())->toBe('AIza-da-tela-com-tamanho-suficiente')
        ->and(Transcricao::ativa())->toBeTrue();
});

it('guarda a chave do Google criptografada, nunca a devolve para a tela', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)
        ->set('chaveDeTranscricaoNova', 'AIza-super-secreta-do-google')
        ->call('salvar');

    $bruto = (string) DB::table('claudinho_configuracoes')->where('chave', 'transcricao_chave')->value('valor');

    expect($bruto)->not->toContain('AIza-super-secreta-do-google')
        ->and(Configuracao::valor('transcricao_chave'))->toBe('AIza-super-secreta-do-google');

    // Propriedade pública do Livewire vai para o HTML e volta em cada requisição:
    // o campo é só de escrita, e o que aparece é máscara.
    $html = Livewire::test(Configuracoes::class)->set('aba', 'canais')->html();

    expect($html)->not->toContain('AIza-super-secreta-do-google')
        ->toContain('AIza-sup');
});

it('mantém a chave do Google ao salvar com o campo em branco', function () {
    comoAdmin();

    Configuracao::definir('transcricao_chave', 'AIza-ja-gravada-antes-disso');

    Livewire::test(Configuracoes::class)->set('transcricao', true)->call('salvar');

    // Sem isto, salvar qualquer outra configuração apagaria a chave sem querer —
    // o campo volta em branco em todo carregamento da tela.
    expect(Transcricao::chave())->toBe('AIza-ja-gravada-antes-disso');
});

it('devolve a chave do Google ao env quando limpa em tela', function () {
    comoAdmin();

    config()->set('claudinho.transcricao.chave', 'AIza-do-env');
    Configuracao::definir('transcricao_chave', 'AIza-da-tela');

    expect(Transcricao::chave())->toBe('AIza-da-tela');

    Livewire::test(Configuracoes::class)->call('limparChaveDeTranscricao');

    expect(Transcricao::chave())->toBe('AIza-do-env');
});

it('recusa chave curta demais sem gravar nada', function () {
    comoAdmin();

    Livewire::test(Configuracoes::class)
        ->set('chaveDeTranscricaoNova', 'AIza')
        ->call('salvar')
        ->assertHasErrors('chaveDeTranscricaoNova');

    expect(Configuracao::valor('transcricao_chave'))->toBeNull();
});

it('avisa na tela quando a transcrição está ligada sem chave', function () {
    comoAdmin();

    config()->set('claudinho.transcricao.chave', null);

    Livewire::test(Configuracoes::class)->set('transcricao', true)->call('salvar');

    $html = Livewire::test(Configuracoes::class)->set('aba', 'canais')->html();

    // Ligado sem chave falharia áudio por áudio, em silêncio, e o motivo só
    // apareceria no log de quem tivesse acesso a ele.
    expect($html)
        ->toContain('claudinho-chave-voz')
        ->toContain('Ligada, mas sem chave');
});
