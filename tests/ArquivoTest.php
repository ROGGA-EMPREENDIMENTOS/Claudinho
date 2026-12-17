<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Rogga\Claudinho\Livewire\Arquivo;
use Rogga\Claudinho\Livewire\Chat;
use Rogga\Claudinho\Livewire\Historico;
use Rogga\Claudinho\Models\ConversaArquivada;
use Rogga\Claudinho\Models\ConversaExterna;

/**
 * O arquivo definitivo: o que acontece com a conversa quando ela encerra, e a tela
 * que mostra o que foi guardado.
 *
 * A pergunta que este arquivo responde é uma só, nos três caminhos que destruíam
 * estado — o silêncio que começa conversa nova, o reiniciar do gateway e a faxina:
 * o `api.minutos_inatividade` corta o CONTEXTO que vai à API, e não o registro.
 */
beforeEach(function () {
    // comEndpoint() recria a aplicação; migrar e limpar tem de vir depois dela.
    comEndpoint();
    exigeBanco();
});

/** O par de falas mais simples que existe. */
function duasFalas(string $pergunta = 'quantas obras?', string $resposta = 'São 12 obras ativas.'): array
{
    return [
        ['role' => 'user', 'content' => $pergunta],
        ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => $resposta]]],
    ];
}

/** Uma conversa viva, como o endpoint grava. */
function conversaViva(array $atributos = []): ConversaExterna
{
    return ConversaExterna::query()->create(array_merge([
        'canal' => 'whatsapp',
        'identificador' => '5547999998888',
        'user_id' => 7,
        'estado' => ['mensagens' => duasFalas(), 'pendentes' => [], 'resultados' => [], 'iteracao' => 0],
        'iniciada_em' => now()->subHour(),
        'expira_em' => now()->addMinutes(30),
    ], $atributos));
}

/** Uma conversa já arquivada, com o momento do encerramento mandado à mão. */
function conversaArquivada(string $identificador, string $encerrada, array $extra = []): ConversaArquivada
{
    return ConversaArquivada::query()->create(array_merge([
        'canal' => 'whatsapp',
        'identificador' => $identificador,
        'user_id' => 7,
        'estado' => ['mensagens' => duasFalas(), 'pendentes' => []],
        'falas' => 2,
        'previa' => 'São 12 obras ativas.',
        'motivo' => ConversaArquivada::INATIVIDADE,
        'iniciada_em' => $encerrada,
        'encerrada_em' => $encerrada,
    ], $extra));
}

function falarNoCanal(string $mensagem, string $identificador = '5547999998888'): TestResponse
{
    return test()->withToken('token-do-gateway')->postJson('/claudinho/conversa', [
        'canal' => 'whatsapp',
        'identificador' => $identificador,
        'mensagem' => $mensagem,
    ]);
}

/** Vence a conversa viva sem mexer no relógio do teste. */
function vencerConversas(): void
{
    ConversaExterna::query()->update(['expira_em' => now()->subMinute()]);
}

/**
 * =====================================
 * O que era destruído passa a ser guardado
 * =====================================
 */
it('arquiva a conversa anterior quando o silêncio começa uma nova', function () {
    conversaViva(['expira_em' => now()->subMinute()]);

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 7);

    $arquivada = ConversaArquivada::query()->firstOrFail();

    expect(ConversaArquivada::query()->count())->toBe(1)
        ->and($arquivada->motivo)->toBe(ConversaArquivada::INATIVIDADE)
        ->and($arquivada->user_id)->toBe(7)
        ->and($arquivada->estado['mensagens'])->toHaveCount(2)
        // Prévia e contagem ficam em coluna para a lista não precisar abrir o JSON.
        ->and($arquivada->falas)->toBe(2)
        ->and($arquivada->previa)->toBe('São 12 obras ativas.');
});

it('o contexto que vai à API continua sendo cortado pelo silêncio', function () {
    conversaViva(['expira_em' => now()->subMinute()]);

    $conversa = ConversaExterna::emAndamento('whatsapp', '5547999998888', 7);

    // O ponto da mudança: guardar o registro NÃO é continuar a conversa. O modelo
    // recomeça do zero, que é para isso que o minutos_inatividade existe.
    expect($conversa->estado)->toBe([])
        ->and(ConversaArquivada::query()->count())->toBe(1);
});

it('arquiva como troca de usuário quando o número passa a responder por outra pessoa', function () {
    conversaViva();

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 99);

    expect(ConversaArquivada::query()->firstOrFail()->motivo)
        ->toBe(ConversaArquivada::TROCA_DE_USUARIO);
});

it('chama de inatividade a conversa que venceu e ainda trocou de usuário', function () {
    conversaViva(['expira_em' => now()->subMinute()]);

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 99);

    // O que encerrou foi o silêncio; a troca só impede que ela continue.
    expect(ConversaArquivada::query()->firstOrFail()->motivo)
        ->toBe(ConversaArquivada::INATIVIDADE);
});

it('guarda o intervalo da conversa, e não o momento em que ela foi arquivada', function () {
    $viva = conversaViva(['expira_em' => now()->subMinute()]);
    ConversaExterna::query()->whereKey($viva->id)->update(['updated_at' => '2026-12-01 10:30:00']);

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 7);

    $arquivada = ConversaArquivada::query()->firstOrFail();

    expect($arquivada->encerrada_em->format('Y-m-d H:i'))->toBe('2026-12-01 10:30')
        ->and($arquivada->iniciada_em)->not->toBeNull();
});

it('não arquiva conversa sem mensagem nenhuma', function () {
    conversaViva(['estado' => [], 'expira_em' => now()->subMinute()]);

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 7);

    expect(ConversaArquivada::query()->count())->toBe(0);
});

it('não arquiva a mesma conversa duas vezes', function () {
    fakeStreams(rodadaTexto('São 12.'), rodadaTexto('Agora sim.'), rodadaTexto('E de novo.'));

    falarNoCanal('quantas obras?')->assertOk();
    vencerConversas();

    // A segunda arquiva a primeira; a terceira continua a segunda e não arquiva nada.
    falarNoCanal('e agora?')->assertOk();
    falarNoCanal('e de novo?')->assertOk();

    expect(ConversaArquivada::query()->count())->toBe(1);
});

it('a conversa nova começa com o próprio horário de início', function () {
    fakeStreams(rodadaTexto('São 12.'), rodadaTexto('Agora sim.'));

    falarNoCanal('quantas obras?')->assertOk();
    $primeira = ConversaExterna::query()->firstOrFail()->iniciada_em;

    ConversaExterna::query()->update([
        'expira_em' => now()->subMinute(),
        'iniciada_em' => now()->subDay(),
    ]);

    falarNoCanal('e agora?')->assertOk();

    expect($primeira)->not->toBeNull()
        // A linha é reaproveitada, mas o começo é o desta conversa — e não o do
        // primeiro contato daquele número, que é o que o created_at diria.
        ->and(ConversaExterna::query()->firstOrFail()->iniciada_em->isToday())->toBeTrue()
        ->and(ConversaArquivada::query()->firstOrFail()->iniciada_em->isYesterday())->toBeTrue();
});

it('arquiva antes de apagar quando o gateway manda reiniciar', function () {
    fakeStreams(rodadaTexto('São 12.'));

    falarNoCanal('quantas obras?')->assertOk();

    test()->withToken('token-do-gateway')
        ->postJson('/claudinho/conversa/reiniciar', [
            'canal' => 'whatsapp',
            'identificador' => '5547999998888',
        ])
        ->assertOk()
        ->assertJson(['estado' => 'reiniciada']);

    expect(ConversaExterna::query()->count())->toBe(0)
        ->and(ConversaArquivada::query()->firstOrFail()->motivo)->toBe(ConversaArquivada::REINICIO);
});

it('arquiva antes de apagar na faxina', function () {
    $viva = conversaViva(['expira_em' => now()->subDays(30)]);
    ConversaExterna::query()->whereKey($viva->id)->update(['updated_at' => now()->subDays(30)]);

    test()->artisan('claudinho:limpar-conversas')->assertSuccessful();

    expect(ConversaExterna::query()->count())->toBe(0)
        // Inatividade, e não "faxina": o que encerrou a conversa foi o silêncio.
        ->and(ConversaArquivada::query()->firstOrFail()->motivo)->toBe(ConversaArquivada::INATIVIDADE);
});

it('a faxina não arquiva a linha que já estava zerada', function () {
    $viva = conversaViva(['estado' => [], 'expira_em' => now()->subDays(30)]);
    ConversaExterna::query()->whereKey($viva->id)->update(['updated_at' => now()->subDays(30)]);

    test()->artisan('claudinho:limpar-conversas')->assertSuccessful();

    expect(ConversaExterna::query()->count())->toBe(0)
        ->and(ConversaArquivada::query()->count())->toBe(0);
});

it('volta a perder a conversa com o arquivamento desligado', function () {
    config()->set('claudinho.historico.arquivar', false);

    conversaViva(['expira_em' => now()->subMinute()]);

    ConversaExterna::emAndamento('whatsapp', '5547999998888', 7);

    expect(ConversaArquivada::query()->count())->toBe(0);
});

it('responde normalmente a quem ainda não rodou o migrate do arquivo', function () {
    Schema::drop('claudinho_conversas_arquivadas');

    fakeStreams(rodadaTexto('São 12.'), rodadaTexto('Agora sim.'));

    falarNoCanal('quantas obras?')->assertOk();
    vencerConversas();

    // A conversa ANTERIOR não pôde ser guardada, e isso não pode derrubar a resposta
    // de quem está conversando agora.
    falarNoCanal('e agora?')->assertOk()->assertJson(['estado' => 'concluida']);
});

/**
 * =====================================
 * A tela
 * =====================================
 */
it('recusa a tela do arquivo a quem não administra', function () {
    comoAdmin(permitido: false);

    Livewire::test(Arquivo::class)->assertForbidden();
});

it('aceita uma permissão própria, a mesma do painel do histórico', function () {
    comoAdmin(permitido: false);

    config()->set('claudinho.historico.permissao', 've_historico');
    Gate::define('ve_historico', fn (): bool => true);

    Livewire::test(Arquivo::class)->assertSuccessful();
});

it('não depende do interruptor que esconde o relógio do chat', function () {
    comoAdmin();
    config()->set('claudinho.historico.habilitado', false);

    // Aquele config é layout do header do chat; esta tela só existe onde a aplicação
    // a colocou, e colocá-la já foi a decisão de tê-la.
    Livewire::test(Arquivo::class)->assertSuccessful();
});

it('lista um contato por número, com quantas conversas ele teve', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaArquivada('5547999998888', '2026-12-02 09:00:00');
    conversaArquivada('5547911112222', '2026-12-03 09:00:00');

    $contatos = Livewire::test(Arquivo::class)->instance()->contatos();

    expect($contatos)->toHaveCount(2)
        // Do que falou por último para o que falou primeiro.
        ->and($contatos[0]['identificador'])->toBe('5547911112222')
        ->and($contatos[1]['identificador'])->toBe('5547999998888')
        ->and($contatos[1]['conversas'])->toBe(2);
});

it('conta a conversa em andamento junto com as arquivadas do mesmo número', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaViva();

    $contatos = Livewire::test(Arquivo::class)->instance()->contatos();

    expect($contatos)->toHaveCount(1)
        ->and($contatos[0]['conversas'])->toBe(2)
        ->and($contatos[0]['ativa'])->toBeTrue();
});

it('mostra o contato que só tem conversa em andamento', function () {
    comoAdmin();

    conversaViva();

    expect(Livewire::test(Arquivo::class)->instance()->contatos())->toHaveCount(1);
});

it('não conta como conversa a linha viva já zerada', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaViva(['estado' => []]);

    $contatos = Livewire::test(Arquivo::class)->instance()->contatos();

    expect($contatos[0]['conversas'])->toBe(1);
});

it('põe o nome de quem está do outro lado, pelo resolver da aplicação', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');

    expect(Livewire::test(Arquivo::class)->instance()->contatos()[0]['usuario'])->toBe('FULANO');
});

it('abre as conversas do contato, da mais recente para a mais antiga', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00', ['previa' => 'a primeira']);
    conversaArquivada('5547999998888', '2026-12-05 09:00:00', ['previa' => 'a última']);

    $conversas = Livewire::test(Arquivo::class)
        ->call('abrirContato', 'whatsapp', '5547999998888')
        ->instance()
        ->conversas();

    expect($conversas)->toHaveCount(2)
        ->and($conversas[0]['previa'])->toBe('a última')
        ->and($conversas[1]['previa'])->toBe('a primeira');
});

it('põe a conversa em andamento na frente das arquivadas', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaViva();

    $conversas = Livewire::test(Arquivo::class)
        ->call('abrirContato', 'whatsapp', '5547999998888')
        ->instance()
        ->conversas();

    expect($conversas[0]['tipo'])->toBe('viva')
        ->and($conversas[0]['ativa'])->toBeTrue()
        ->and($conversas[1]['tipo'])->toBe('arquivada');
});

it('abre uma conversa arquivada e mostra as mesmas bolhas do chat', function () {
    comoAdmin();

    $arquivada = conversaArquivada('5547999998888', '2026-12-01 09:00:00');

    $componente = Livewire::test(Arquivo::class)
        ->call('abrirContato', 'whatsapp', '5547999998888')
        ->call('abrir', 'arquivada', $arquivada->id);

    $conversa = $componente->instance()->conversa();

    expect($conversa['mensagens'])->toHaveCount(2)
        ->and($conversa['mensagens'][0]['texto'])->toBe('quantas obras?')
        ->and($conversa['mensagens'][1]['texto'])->toBe('São 12 obras ativas.');

    $componente->assertSee('São 12 obras ativas.');
});

it('abre a conversa em andamento pela mesma tela', function () {
    comoAdmin();

    $viva = conversaViva();

    $conversa = Livewire::test(Arquivo::class)
        ->call('abrirContato', 'whatsapp', '5547999998888')
        ->call('abrir', 'viva', $viva->id)
        ->instance()
        ->conversa();

    expect($conversa['tipo'])->toBe('viva')
        ->and($conversa['mensagens'])->toHaveCount(2);
});

it('ignora o tipo de conversa que não existe', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');

    $componente = Livewire::test(Arquivo::class)->call('abrir', 'claudinho_configuracoes', 1);

    expect($componente->instance()->conversa())->toBeNull();
});

it('busca pelos dígitos do número, como se cola de qualquer lugar', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaArquivada('5547911112222', '2026-12-02 09:00:00');

    $contatos = Livewire::test(Arquivo::class)
        ->set('busca', '(47) 99999-8888')
        ->instance()
        ->contatos();

    expect($contatos)->toHaveCount(1)
        ->and($contatos[0]['identificador'])->toBe('5547999998888');
});

it('busca pelo nome de quem o resolver conhece', function () {
    comoAdmin();

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    // Número que o resolver não conhece: sobra o id, e "fulano" não casa.
    conversaArquivada('5547911112222', '2026-12-02 09:00:00', ['user_id' => 42]);

    $contatos = Livewire::test(Arquivo::class)
        ->set('busca', 'fulano')
        ->instance()
        ->contatos();

    expect($contatos)->toHaveCount(1)
        ->and($contatos[0]['identificador'])->toBe('5547999998888');
});

it('avisa até onde a busca por nome procurou', function () {
    comoAdmin();
    config()->set('claudinho.historico.varredura', 1);

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaArquivada('5547911112222', '2026-12-02 09:00:00');

    $componente = Livewire::test(Arquivo::class)->set('busca', 'fulano');

    $componente->instance()->contatos();

    expect($componente->instance()->atingiuTeto())->toBeTrue();
});

it('mostra mais contatos quando se pede', function () {
    comoAdmin();
    config()->set('claudinho.historico.limite', 1);

    conversaArquivada('5547999998888', '2026-12-01 09:00:00');
    conversaArquivada('5547911112222', '2026-12-02 09:00:00');

    $componente = Livewire::test(Arquivo::class);

    expect($componente->instance()->contatos())->toHaveCount(1);

    expect($componente->call('verMaisContatos')->instance()->contatos())->toHaveCount(2);
});

it('recomeça da primeira página quando a busca muda', function () {
    comoAdmin();

    $componente = Livewire::test(Arquivo::class)
        ->call('verMaisContatos')
        ->set('busca', '47');

    expect($componente->get('paginasDeContatos'))->toBe(1);
});

it('diz que a tabela não existe em vez de abrir vazia', function () {
    comoAdmin();

    Schema::drop('claudinho_conversas_arquivadas');

    Livewire::test(Arquivo::class)
        ->assertSuccessful()
        ->assertSee('php artisan migrate');
});

/**
 * =====================================
 * O relógio do chat leva à tela
 * =====================================
 */
it('o relógio vira link para a tela do arquivo quando a rota está configurada', function () {
    comoAdmin();

    Route::get('/assistente/arquivo', fn () => 'ok')->name('assistente.arquivo');
    config()->set('claudinho.historico.rota', 'assistente.arquivo');

    Livewire::test(Chat::class)
        ->assertSee('aria-label="Arquivo de conversas"', false)
        ->assertSee('href="http://localhost/assistente/arquivo"', false)
        // O painel ao lado some junto: são duas telas para a mesma pergunta.
        ->assertDontSee('wire:click="alternarHistorico"', false);
});

it('aceita o caminho em vez do nome da rota', function () {
    comoAdmin();
    config()->set('claudinho.historico.rota', '/assistente/arquivo');

    Livewire::test(Chat::class)->assertSee('href="/assistente/arquivo"', false);
});

it('não abre mais o painel ao lado quando há rota configurada', function () {
    comoAdmin();

    Route::get('/assistente/arquivo', fn () => 'ok')->name('assistente.arquivo');
    config()->set('claudinho.historico.rota', 'assistente.arquivo');

    // Chamada do cliente, que é o que sobrevive a um morph antigo: o método existe e
    // recusa, em vez de deixar duas telas de histórico vivas na mesma instalação.
    Livewire::test(Chat::class)
        ->call('alternarHistorico')
        ->assertSet('historicoAberto', false)
        ->assertDontSeeLivewire(Historico::class);
});

it('cai no painel ao lado quando o nome da rota não existe', function () {
    comoAdmin();
    config()->set('claudinho.historico.rota', 'rota.que.ninguem.registrou');

    // Config errado não derruba o header de quem só queria conversar.
    Livewire::test(Chat::class)
        ->assertSee('wire:click="alternarHistorico"', false)
        ->call('alternarHistorico')
        ->assertSet('historicoAberto', true);
});

it('acha a rota padrão sem ninguém configurar nada', function () {
    comoAdmin();

    // O padrão do config é um nome que o PACOTE não registra — a rota é da
    // aplicação. Quem a nomeia assim ganha o link sem mexer em config nenhum.
    Route::get('/claudinho/arquivo', fn () => 'ok')->name('claudinho.arquivo');

    Livewire::test(Chat::class)
        ->assertSee('aria-label="Arquivo de conversas"', false)
        ->assertDontSee('wire:click="alternarHistorico"', false);
});

it('mantém o painel ao lado para quem não criou a rota padrão', function () {
    comoAdmin();

    // Nome padrão apontando para rota que não existe cai no painel, igual a um nome
    // errado: quem não montou a tela não pode perder o histórico por causa disso.
    Livewire::test(Chat::class)
        ->assertSee('wire:click="alternarHistorico"', false)
        ->assertDontSee('aria-label="Arquivo de conversas"', false);
});

it('respeita a rota esvaziada de propósito', function () {
    comoAdmin();

    Route::get('/claudinho/arquivo', fn () => 'ok')->name('claudinho.arquivo');
    config()->set('claudinho.historico.rota', '');

    // Vazio é escolha, e não ausência: quem prefere o painel diz isso apagando a
    // chave, e o link some mesmo com a rota existindo.
    Livewire::test(Chat::class)->assertSee('wire:click="alternarHistorico"', false);
});
