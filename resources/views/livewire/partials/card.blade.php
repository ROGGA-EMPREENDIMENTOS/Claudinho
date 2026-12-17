{{-- Card do chat, compartilhado pelos dois modos: inline (na largura da página) e
     flutuante (painel fixo num canto). O conteúdo é o mesmo — o que muda é a caixa,
     e é só isso que $flutuante decide aqui. --}}
<div @class([
    'flex flex-col bg-white border dark:bg-gray-900',
    // Inline fica discreto: é mais um bloco da página.
    //
    // min-w-0 e SEM shrink-0: com o histórico aberto ao lado, é o chat que encolhe
    // para caber. As colunas do histórico têm largura fixa e não cedem — elas já são
    // o mínimo para ler um número e uma conversa; o chat, não: ele tem 4xl de teto
    // justamente porque sobra largura, e é de lá que o espaço sai.
    'w-full min-w-0 max-w-4xl mx-auto rounded-lg shadow-sm border-gray-200 dark:border-gray-800' => !$flutuante,
    // No flutuante quem dimensiona é o painel; o card só preenche. Sem cantos
    // arredondados no mobile porque lá ele ocupa a tela inteira. A borda usa o
    // terracota da marca (o mesmo #d3754c das antenas), para o painel e o botão
    // lerem como a mesma coisa em cima do conteúdo da aplicação.
    //
    // A 50%, como o anel do botão: quem separa o painel da página é a sombra
    // (shadow-2xl) mais o próprio fundo, não a linha. Borda saturada em volta de
    // uma área grande vira moldura e briga com a conversa lá dentro.
    // sm:w-[26rem] aqui, e não no painel: com o histórico dividindo a linha, é o card
    // que declara a largura de que precisa. Encolher a partir dela é permitido — o
    // painel tem teto de viewport, e estourá-lo seria a conversa saindo da tela.
    'w-full min-w-0 h-full min-h-0 shadow-2xl sm:w-[26rem] sm:rounded-lg border-[#d3754c]/50' => $flutuante,
])>
        <section class="flex items-center justify-between gap-3 px-4 py-2 border-b border-gray-100 dark:border-gray-800">
            <span class="flex items-center min-w-0 gap-2.5">
                @if (config('claudinho.logo', true))
                    <x-claudinho::logo />

                    <span class="hidden w-px h-4 bg-gray-200 rounded-full dark:bg-gray-700 shrink-0 sm:block"></span>
                @endif

                <span class="text-sm text-gray-500 truncate dark:text-gray-400">
                    {{ config('claudinho.titulo', 'Assistente de IA') }}
                </span>
            </span>

            <span class="flex items-center gap-2 shrink-0">
                @if (config('claudinho.tema.seletor', true))
                    {{-- Três estados num botão só: o ícone mostra o atual, o title diz o próximo.
                         Ciclar (em vez de alternar entre dois) é o que preserva o "seguir o
                         sistema" depois de uma escolha manual. --}}
                    <button type="button" x-on:click="alternar()"
                        x-bind:title="{ sistema: 'Tema: seguindo o sistema. Clique para claro.', claro: 'Tema: claro. Clique para escuro.', escuro: 'Tema: escuro. Clique para seguir o sistema.' }[tema]"
                        x-bind:aria-label="{ sistema: 'Tema seguindo o sistema', claro: 'Tema claro', escuro: 'Tema escuro' }[tema]"
                        class="inline-flex items-center justify-center w-8 h-8 text-gray-500 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900">
                        <svg x-show="tema === 'sistema'" style="display: none" class="w-4 h-4 shrink-0" fill="none"
                            viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z" />
                        </svg>

                        <svg x-show="tema === 'claro'" style="display: none" class="w-4 h-4 shrink-0" fill="none"
                            viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                        </svg>

                        <svg x-show="tema === 'escuro'" style="display: none" class="w-4 h-4 shrink-0" fill="none"
                            viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                        </svg>
                    </button>
                @endif

                @if (config('claudinho.sobre', true))
                    {{-- Sem gate: o que a janela mostra é versão, licença e como o assistente
                         trabalha — informação que serve justamente a quem NÃO administra.
                         Segredo não passa por lá. --}}
                    <button type="button" x-on:click="$dispatch('claudinho-abrir-sobre', { dono: @js($this->getId()) })"
                        title="Sobre o Claudinho" aria-label="Sobre o Claudinho"
                        class="inline-flex items-center justify-center w-8 h-8 text-gray-500 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                            stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                        </svg>
                    </button>
                @endif

                @if ($this->temConversa())
                    {{-- Único botão do header com rótulo, e por isso o único que precisa
                         encolher: no mobile e no flutuante ele vira quadrado de 8x8 como os
                         vizinhos. O flutuante não depende de breakpoint — o painel tem 26rem
                         fixos mesmo no desktop, e é justamente lá que o rótulo espremeria o
                         título. O nome acessível fica no aria-label, que vale nos dois casos. --}}
                    <button type="button" wire:click="limpar" wire:confirm="Limpar toda a conversa?"
                        title="Apaga o histórico desta conversa" aria-label="Limpar conversa"
                        @class([
                            'inline-flex items-center justify-center w-8 h-8 text-sm font-medium text-gray-600 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-300 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900',
                            'sm:w-auto sm:h-auto sm:gap-1.5 sm:px-2.5 sm:py-1.5' => !$flutuante,
                        ])>
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                            stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                        </svg>

                        @unless ($flutuante)
                            <span class="hidden sm:inline">Limpar conversa</span>
                        @endunless
                    </button>
                @endif

                @if ($this->podeVerHistorico())
                    @php($urlDoHistorico = $this->urlDoHistorico())

                    {{-- Relógio e não lista: o que a pessoa procura ali é "a conversa de
                         ontem", e a ordem da lista é a do tempo.

                         Com `historico.rota` configurada o relógio é um LINK para a tela do
                         arquivo, e não o botão que abre o painel ao lado. São duas telas
                         para a mesma pergunta — e a do arquivo responde mais, porque mostra
                         também o que foi dito nas conversas anteriores de cada número.

                         Link de verdade, com href, e não um wire:click que redireciona:
                         abrir em outra aba, copiar o endereço e o meio-clique são o que se
                         espera de algo que muda de página. Sem wire:navigate de propósito —
                         a tela de destino é da aplicação, com o layout dela, e trocar o
                         corpo da página por baixo de um layout que o pacote não conhece é
                         decisão que não cabe aqui. --}}
                    @if ($urlDoHistorico !== null)
                        <a href="{{ $urlDoHistorico }}" title="Arquivo de conversas"
                            aria-label="Arquivo de conversas"
                            class="inline-flex items-center justify-center w-8 h-8 text-gray-500 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        </a>
                    @else
                        {{-- Sem rota configurada sobra o painel ao lado, que era o
                             comportamento até a 2.1. O mesmo botão fecha, e é o
                             aria-expanded que conta isso a quem não vê o painel abrir. --}}
                        <button type="button" wire:click="alternarHistorico"
                            aria-expanded="{{ $historicoAberto ? 'true' : 'false' }}"
                            title="{{ $historicoAberto ? 'Fechar o histórico' : 'Histórico de conversas' }}"
                            aria-label="{{ $historicoAberto ? 'Fechar o histórico' : 'Histórico de conversas' }}"
                            @class([
                                'inline-flex items-center justify-center w-8 h-8 transition border rounded-md shrink-0 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:focus:ring-offset-gray-900',
                                'text-gray-500 bg-white border-gray-300 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white' => !$historicoAberto,
                                // Aberto o botão fica marcado: é o único do header que deixa
                                // algo na tela depois do clique, e sem a marca o segundo clique
                                // parece não ter feito nada.
                                'text-sky-700 bg-sky-50 border-sky-300 dark:text-sky-300 dark:bg-sky-950 dark:border-sky-800' => $historicoAberto,
                            ])>
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        </button>
                    @endif
                @endif

                @if ($this->podeAdministrar())
                    <button type="button" x-on:click="$dispatch('claudinho-abrir-configuracoes', { dono: @js($this->getId()) })" title="Configurações"
                        aria-label="Configurações"
                        class="inline-flex items-center justify-center w-8 h-8 text-gray-500 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                            stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.077-.124.072-.044.146-.086.22-.128.331-.183.581-.495.643-.869l.214-1.28Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                        </svg>
                    </button>
                @endif

                @if ($flutuante)
                    {{-- fechar() vem do escopo Alpine do painel, que envolve este card.
                         Fechar não descarta a conversa: o componente segue montado e o
                         x-show só esconde, então reabrir devolve tudo onde estava. --}}
                    <button type="button" x-on:click="fechar()" title="Fechar o assistente"
                        aria-label="Fechar o assistente"
                        class="inline-flex items-center justify-center w-8 h-8 text-gray-500 transition bg-white border border-gray-300 rounded-md shrink-0 hover:bg-gray-50 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 dark:text-gray-400 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:hover:text-white dark:focus:ring-offset-gray-900">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                            stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                @endif
            </span>
        </section>

        {{-- Rola sozinho, mas só enquanto o usuário está no fim: se ele subiu para reler algo,
             o texto que chega em streaming não pode arrancar a tela de baixo dele. --}}
        <section x-data="{
            presoNoFim: true,
            observador: null,
            init() {
                this.aoFim();

                // childList/subtree pega mensagem nova; characterData pega token do wire:stream.
                this.observador = new MutationObserver(() => this.presoNoFim && this.aoFim());
                this.observador.observe(this.$el, { childList: true, subtree: true, characterData: true });
            },
            destroy() {
                this.observador?.disconnect();
            },
            aoFim() {
                this.$el.scrollTop = this.$el.scrollHeight;
            },
        }" x-on:scroll="presoNoFim = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80"
            x-on:claudinho-rolar.window="presoNoFim = true; $nextTick(() => aoFim())"
            @class([
                'flex flex-col gap-3 p-4 overflow-y-auto',
                // Inline cresce com a página, dentro de um teto.
                'min-h-[24rem] max-h-[60vh]' => !$flutuante,
                // Flutuante ocupa a sobra da altura do painel. min-h-0 é o que
                // permite ao flex encolher e a rolagem acontecer aqui.
                'grow min-h-0' => $flutuante,
            ])>
            @include('claudinho::livewire.partials.mensagens', [
                'mensagens' => $this->mensagensVisiveis(),
                'prefixo' => 'msg',
                'vazio' => config('claudinho.placeholder_vazio', 'Faça uma pergunta para começar.'),
            ])

            {{-- Ação proposta pelo modelo. É o único ponto do chat em que nada acontece sem
                 um clique: o loop está pausado aqui, com o tool_use ainda sem resultado. --}}
            @foreach ($pendentes as $pendente)
                <article wire:key="pendente-{{ $pendente['id'] }}" class="flex justify-start">
                    <div
                        class="w-full max-w-[80%] px-3 py-2.5 text-sm border rounded-lg border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                        <p class="flex items-start gap-2 font-medium">
                            <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                            </svg>
                            <span>{{ $pendente['confirmacao'] }}</span>
                        </p>

                        <p class="mt-1 text-xs text-amber-700 dark:text-amber-300/80">
                            Esta ferramenta altera dados do sistema. Nada foi alterado ainda.
                        </p>

                        <div class="flex items-center gap-2 mt-2.5">
                            <button type="button" wire:click="confirmar('{{ $pendente['id'] }}')"
                                wire:loading.attr="disabled" wire:target="confirmar,recusar"
                                class="inline-flex items-center px-2.5 py-1.5 text-xs font-medium text-white transition rounded-md bg-amber-600 hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-1 disabled:opacity-50 dark:focus:ring-offset-gray-900">
                                Confirmar e executar
                            </button>

                            <button type="button" wire:click="recusar('{{ $pendente['id'] }}')"
                                wire:loading.attr="disabled" wire:target="confirmar,recusar"
                                class="inline-flex items-center px-2.5 py-1.5 text-xs font-medium text-gray-700 transition bg-white border border-gray-300 rounded-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-400 focus:ring-offset-1 disabled:opacity-50 dark:text-gray-200 dark:bg-gray-900 dark:border-gray-700 dark:hover:bg-gray-800 dark:focus:ring-offset-gray-900">
                                Cancelar
                            </button>
                        </div>
                    </div>
                </article>
            @endforeach

            @if ($respondendo)
                <article wire:key="resposta-em-andamento" wire:init="responder" class="flex justify-start">
                    {{-- O Claudinho animado fica dentro da bolha, à esquerda: antes do primeiro
                         token ele é o conteúdo da bolha, depois vira o avatar do texto que chega. --}}
                    <div
                        class="flex items-start gap-2.5 px-3 py-2 text-sm rounded-lg max-w-[80%] bg-gray-50 text-gray-800 dark:bg-gray-800 dark:text-gray-100">
                        <x-claudinho::pensando class="mt-0.5" />

                        <span wire:stream="resposta" class="whitespace-pre-wrap"></span>
                    </div>
                </article>
            @endif
        </section>

        {{-- Enviar é intenção explícita: volta para o fim mesmo se o usuário tinha subido. --}}
        {{-- Bloquear enquanto há ação pendente não é só UI: pergunta nova deixaria um
             tool_use sem tool_result e a API rejeitaria a conversa inteira. O componente
             barra de novo no servidor, porque HTML desabilitado não é validação. --}}
        @php($bloqueado = $respondendo || $pendentes !== [])
        <form wire:submit="enviar" x-on:submit="$dispatch('claudinho-rolar')"
            class="flex items-center gap-2 p-4 border-t border-gray-100 dark:border-gray-800">
            <section class="grow">
                {{-- text-base no mobile, e não text-sm em toda largura: o Safari do iOS dá
                     zoom sozinho ao focar campo com fonte abaixo de 16px, e não desfaz o
                     zoom ao sair — a página fica deslocada até o usuário pinçar de volta.
                     Não há como consertar do lado do pacote pelo viewport, que é meta tag
                     da aplicação; 16px é o que evita o gatilho. Do sm: para cima volta ao
                     14px do resto do chat, onde o zoom nunca acontece. --}}
                <textarea wire:model="pergunta" rows="2" @disabled($bloqueado)
                    placeholder="{{ $pendentes !== [] ? 'Confirme ou cancele a alteração acima para continuar...' : 'Digite sua pergunta...' }}"
                    x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit() }"
                    class="w-full text-base border-gray-300 rounded-md resize-none sm:text-sm focus:border-sky-500 focus:ring-sky-500 disabled:bg-gray-50 dark:text-gray-100 dark:bg-gray-800 dark:border-gray-700 dark:placeholder-gray-500 dark:disabled:bg-gray-800/50"></textarea>

                @error('pergunta')
                    <span class="text-xs text-red-600 dark:text-red-400">{{ $message }}</span>
                @enderror
            </section>

            {{-- Só ícone: o aria-label é o que sobra de nome acessível, então não pode sair. --}}
            <button type="submit" @disabled($bloqueado) title="Enviar" aria-label="Enviar"
                class="inline-flex items-center justify-center w-10 h-10 text-white transition rounded-md shrink-0 bg-sky-600 hover:bg-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2 disabled:opacity-50 dark:focus:ring-offset-gray-900">
                <span wire:loading.remove wire:target="enviar" class="inline-flex">
                    <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"
                        aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                    </svg>
                </span>

                <span wire:loading wire:target="enviar" class="inline-flex">
                    <svg class="w-5 h-5 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                </span>
            </button>
        </form>

    {{-- O modal de configurações NÃO fica aqui dentro: ele é fixed, e um ancestral
         posicionado com transform vira o bloco contêiner de descendentes fixed. No modo
         flutuante o painel tem transform durante a transição, o que deslocaria o modal.
         Fica ao lado do card, na raiz — a engrenagem fala com ele por evento de window,
         então a posição no DOM é indiferente. --}}
</div>
