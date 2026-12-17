{{-- A tela do arquivo. Três colunas, e três níveis: quem conversou, que conversas
     teve, o que foi dito em cada uma.

     Por que três e não duas, como no painel do histórico: ali cada número tem UMA
     conversa — a que está em andamento —, e lista + conversa bastam. Aqui o mesmo
     número tem dezenas ao longo dos meses, e sem o nível do meio a lista de contatos
     viraria a mesma pessoa repetida trinta vezes antes de aparecer a segunda.

     A ALTURA vem de quem colocou o componente na página; o min-h é o piso para a tela
     não nascer espremida onde o container não tem altura definida. A rolagem acontece
     DENTRO de cada coluna (min-h-0 + overflow-y-auto), e não na página: quem está
     comparando duas conversas não quer perder o cabeçalho ao descer numa delas. --}}
@php($contato = $this->contato())
@php($conversa = $this->conversa())
@php($contatos = $this->contatos())
@php($conversas = $this->conversas())

@php($rotuloDoMotivo = fn (?string $motivo): string => match ($motivo) {
    'inatividade' => 'encerrada por inatividade',
    'troca_de_usuario' => 'o número passou a responder por outra pessoa',
    'reinicio' => 'reiniciada pelo canal',
    default => 'encerrada por inatividade',
})

<div class="flex w-full h-full gap-3 min-h-[34rem]">

    {{-- ─────────────── CONTATOS ─────────────── --}}
    <section @class([
        'flex-col min-h-0 bg-white border border-gray-200 rounded-lg shadow-sm dark:bg-gray-900 dark:border-gray-800',
        'flex w-full lg:w-[20rem] lg:shrink-0' => $contato === null,
        // Com um contato aberto ele ocupa o lugar, e a lista volta onde cabem os dois.
        'hidden lg:flex lg:w-[20rem] lg:shrink-0' => $contato !== null && $conversa === null,
        // Com a conversa aberta são três painéis, e só a partir do xl cabem.
        'hidden xl:flex xl:w-[20rem] xl:shrink-0' => $conversa !== null,
    ])>
        <header class="flex items-center justify-between gap-2 px-3 py-2 border-b border-gray-100 shrink-0 dark:border-gray-800">
            <h2 class="flex items-center min-w-0 gap-2 text-sm font-medium text-gray-900 dark:text-gray-100">
                <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                    stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                </svg>

                <span class="truncate">Arquivo de conversas</span>
            </h2>
        </header>

        @if (! $this->temTabela())
            {{-- As migrations do pacote são carregadas, não rodadas — e esta tela depende
                 de uma que só chegou agora. Sem esta linha a tela abriria vazia e
                 pareceria "nunca ninguém conversou". --}}
            <p class="p-4 text-xs text-amber-800 dark:text-amber-200">
                A tabela do arquivo ainda não existe. Rode <code class="font-mono">php artisan migrate</code> para as
                conversas encerradas começarem a ser guardadas.
            </p>
        @else
            <div class="flex flex-col gap-1 px-3 py-2 border-b border-gray-100 shrink-0 dark:border-gray-800">
                {{-- text-base no mobile pelo mesmo motivo do campo de pergunta: abaixo de
                     16px o Safari do iOS dá zoom sozinho ao focar e não desfaz. --}}
                <input type="search" wire:model.live.debounce.300ms="busca" placeholder="Buscar número ou nome..."
                    aria-label="Buscar número ou nome no arquivo"
                    class="w-full text-base border-gray-300 rounded-md sm:text-sm focus:border-sky-500 focus:ring-sky-500 dark:text-gray-100 dark:bg-gray-800 dark:border-gray-700 dark:placeholder-gray-500">

                {{-- Até onde a busca por nome chegou. Sem isto, o teto da varredura leria
                     como "essa pessoa não existe" — que é conclusão bem diferente de "não
                     achei entre os mais recentes". --}}
                @if ($this->atingiuTeto())
                    <span class="text-[11px] text-gray-400 dark:text-gray-500">
                        Procurando por nome nos {{ (int) config('claudinho.historico.varredura', 200) }} contatos
                        mais recentes. Pelo número a busca alcança todos.
                    </span>
                @endif
            </div>

            <ul class="flex flex-col min-h-0 overflow-y-auto grow divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($contatos as $linha)
                    @php($aberto = $contato !== null
                        && $contato['canal'] === $linha['canal']
                        && $contato['identificador'] === $linha['identificador'])

                    <li wire:key="contato-{{ $linha['canal'] }}-{{ $linha['identificador'] }}">
                        <button type="button"
                            wire:click="abrirContato(@js($linha['canal']), @js($linha['identificador']))"
                            aria-current="{{ $aberto ? 'true' : 'false' }}"
                            @class([
                                'w-full px-3 py-2.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-500',
                                'hover:bg-gray-50 dark:hover:bg-gray-800' => !$aberto,
                                'bg-sky-50 border-l-2 border-sky-500 dark:bg-sky-950/50' => $aberto,
                            ])>
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="text-sm font-medium text-gray-900 truncate dark:text-gray-100">
                                    {{ $linha['identificador'] }}
                                </span>

                                {{-- O relativo é o que a pessoa lê; a data exata fica no title,
                                     para quando ela precisar comparar com um horário de fora. --}}
                                <span class="text-xs text-gray-400 shrink-0 dark:text-gray-500"
                                    title="{{ $linha['ultima']?->format('d/m/Y H:i:s') }}">
                                    {{ $linha['ultima']?->diffForHumans() }}
                                </span>
                            </span>

                            <span class="flex flex-wrap items-center gap-1.5 mt-1">
                                <span
                                    class="inline-flex items-center px-1.5 py-0.5 text-[11px] font-medium text-gray-600 rounded bg-gray-100 dark:text-gray-300 dark:bg-gray-800">
                                    {{ $linha['canal'] }}
                                </span>

                                <span class="text-xs text-gray-500 truncate dark:text-gray-400">
                                    {{ $linha['usuario'] }}
                                </span>

                                <span class="text-[11px] text-gray-400 dark:text-gray-500">
                                    {{ $linha['conversas'] }} {{ $linha['conversas'] === 1 ? 'conversa' : 'conversas' }}
                                </span>

                                @if ($linha['pendente'])
                                    <span
                                        class="inline-flex items-center px-1.5 py-0.5 text-[11px] font-medium rounded text-amber-800 bg-amber-100 dark:text-amber-200 dark:bg-amber-950">
                                        aguardando confirmação
                                    </span>
                                @elseif ($linha['ativa'])
                                    <span
                                        class="inline-flex items-center px-1.5 py-0.5 text-[11px] font-medium rounded text-emerald-800 bg-emerald-100 dark:text-emerald-200 dark:bg-emerald-950">
                                        em andamento
                                    </span>
                                @endif
                            </span>

                            @if ($linha['previa'] !== '')
                                <span class="block mt-1 text-xs text-gray-500 line-clamp-2 dark:text-gray-400">
                                    {{ $linha['previa'] }}
                                </span>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="p-4 text-xs text-center text-gray-400 dark:text-gray-500">
                        @if (trim($busca) !== '')
                            Nenhum contato com "{{ $busca }}".
                        @else
                            {{-- Dizer de ONDE vem o arquivo evita a conclusão errada de que ele
                                 está quebrado: a conversa da tela do chat não é gravada. --}}
                            Nenhuma conversa guardada ainda. O arquivo guarda as conversas dos canais
                            externos (WhatsApp e afins) — a da tela do chat vive só enquanto a página
                            está aberta.
                        @endif
                    </li>
                @endforelse

                {{-- O corte não pode ser silencioso: lista truncada sem este botão lê como
                     lista inteira, e é assim que alguém conclui que um contato não existe. --}}
                @if (count($contatos) >= $this->limitePagina() * $paginasDeContatos)
                    <li class="p-2 text-center shrink-0">
                        <button type="button" wire:click="verMaisContatos"
                            class="px-3 py-1.5 text-xs font-medium text-gray-600 transition rounded-md hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:text-gray-300 dark:hover:bg-gray-800">
                            Mostrar mais contatos
                        </button>
                    </li>
                @endif
            </ul>
        @endif
    </section>

    {{-- ─────────────── CONVERSAS DO CONTATO ─────────────── --}}
    @if ($contato !== null)
        <section @class([
            'flex-col min-h-0 bg-white border border-gray-200 rounded-lg shadow-sm dark:bg-gray-900 dark:border-gray-800',
            'flex w-full lg:w-[21rem] lg:shrink-0' => $conversa === null,
            'hidden lg:flex lg:w-[21rem] lg:shrink-0' => $conversa !== null,
        ])>
            <header class="flex items-start justify-between gap-2 px-3 py-2 border-b border-gray-100 shrink-0 dark:border-gray-800">
                {{-- Abaixo do lg a lista de contatos está escondida, e o cabeçalho inteiro é
                     o caminho de volta para ela. Dali para cima ela está do lado, e o que
                     resta é fechar a coluna. --}}
                <button type="button" wire:click="fecharContato"
                    class="inline-flex items-start gap-1.5 min-w-0 px-1.5 py-1 -ml-1.5 text-left transition rounded-md hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:hover:bg-gray-800">
                    <svg class="w-4 h-4 mt-0.5 text-gray-400 shrink-0 lg:hidden" fill="none" viewBox="0 0 24 24"
                        stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                    </svg>

                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-gray-900 truncate dark:text-gray-100">
                            {{ $contato['identificador'] }}
                        </span>
                        <span class="block text-xs text-gray-500 truncate dark:text-gray-400">
                            {{ $contato['usuario'] }}
                        </span>
                    </span>
                </button>

                <span class="text-[11px] text-gray-400 shrink-0 dark:text-gray-500">
                    {{ $contato['arquivadas'] }} no arquivo
                </span>
            </header>

            <ul class="flex flex-col min-h-0 overflow-y-auto grow divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($conversas as $linha)
                    @php($aberta = $conversa !== null
                        && $conversa['tipo'] === $linha['tipo']
                        && $conversa['id'] === $linha['id'])

                    <li wire:key="sessao-{{ $linha['tipo'] }}-{{ $linha['id'] }}">
                        <button type="button" wire:click="abrir('{{ $linha['tipo'] }}', {{ $linha['id'] }})"
                            aria-current="{{ $aberta ? 'true' : 'false' }}"
                            @class([
                                'w-full px-3 py-2.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-500',
                                'hover:bg-gray-50 dark:hover:bg-gray-800' => !$aberta,
                                'bg-sky-50 border-l-2 border-sky-500 dark:bg-sky-950/50' => $aberta,
                            ])>
                            <span class="flex items-baseline justify-between gap-2">
                                {{-- O intervalo, e não só uma data: é o que se lê num registro
                                     de auditoria. Começo nulo é o das conversas que já estavam
                                     em andamento quando a coluna passou a existir — dizer "sem
                                     registro" é melhor que inventar um horário. --}}
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                    @if ($linha['iniciada_em'] !== null)
                                        {{ $linha['iniciada_em']->format('d/m/Y H:i') }}
                                    @else
                                        <span class="text-gray-400 dark:text-gray-500">começo sem registro</span>
                                    @endif
                                </span>

                                <span class="text-xs text-gray-400 shrink-0 dark:text-gray-500">
                                    {{ $linha['falas'] }} {{ $linha['falas'] === 1 ? 'fala' : 'falas' }}
                                </span>
                            </span>

                            <span class="flex flex-wrap items-center gap-1.5 mt-1 text-[11px]">
                                @if ($linha['pendente'])
                                    <span
                                        class="inline-flex items-center px-1.5 py-0.5 font-medium rounded text-amber-800 bg-amber-100 dark:text-amber-200 dark:bg-amber-950">
                                        aguardando confirmação
                                    </span>
                                @elseif ($linha['ativa'])
                                    <span
                                        class="inline-flex items-center px-1.5 py-0.5 font-medium rounded text-emerald-800 bg-emerald-100 dark:text-emerald-200 dark:bg-emerald-950">
                                        em andamento
                                    </span>
                                @else
                                    <span class="text-gray-500 dark:text-gray-400">
                                        {{ $rotuloDoMotivo($linha['motivo']) }}
                                        @if ($linha['encerrada_em'] !== null)
                                            · {{ $linha['encerrada_em']->format('H:i') }}
                                        @endif
                                    </span>
                                @endif
                            </span>

                            @if ($linha['previa'] !== '')
                                <span class="block mt-1 text-xs text-gray-500 line-clamp-2 dark:text-gray-400">
                                    {{ $linha['previa'] }}
                                </span>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="p-4 text-xs text-center text-gray-400 dark:text-gray-500">
                        Este contato ainda não tem conversa guardada.
                    </li>
                @endforelse

                {{-- Pelo total do contato, e não pelo tamanho da lista: a conversa em
                     andamento entra nela sem sair do arquivo, e a contagem bruta ofereceria
                     "mostrar mais antigas" quando já não há nenhuma. --}}
                @if ($contato['arquivadas'] > $this->limitePagina() * $paginasDeConversas)
                    <li class="p-2 text-center shrink-0">
                        <button type="button" wire:click="verMaisConversas"
                            class="px-3 py-1.5 text-xs font-medium text-gray-600 transition rounded-md hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:text-gray-300 dark:hover:bg-gray-800">
                            Mostrar conversas mais antigas
                        </button>
                    </li>
                @endif
            </ul>
        </section>
    @endif

    {{-- ─────────────── A CONVERSA ─────────────── --}}
    @if ($conversa !== null)
        <section class="flex flex-col w-full min-w-0 min-h-0 bg-white border border-gray-200 rounded-lg shadow-sm grow dark:bg-gray-900 dark:border-gray-800">
            <header class="flex items-start justify-between gap-2 px-3 py-2 border-b border-gray-100 shrink-0 dark:border-gray-800">
                <button type="button" wire:click="fecharConversa"
                    class="inline-flex items-start gap-1.5 min-w-0 px-1.5 py-1 -ml-1.5 text-left transition rounded-md lg:hidden hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:hover:bg-gray-800">
                    <svg class="w-4 h-4 mt-0.5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24"
                        stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                    </svg>

                    <span class="text-sm font-medium text-gray-900 truncate dark:text-gray-100">
                        {{ $conversa['identificador'] }}
                    </span>
                </button>

                <h3 class="hidden min-w-0 text-sm font-medium text-gray-900 truncate lg:block dark:text-gray-100">
                    {{ $conversa['identificador'] }} · {{ $conversa['usuario'] }}
                </h3>

                <button type="button" wire:click="fecharConversa" title="Fechar esta conversa"
                    aria-label="Fechar esta conversa"
                    class="hidden lg:inline-flex items-center justify-center w-8 h-8 text-gray-500 transition rounded-md shrink-0 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </header>

            <section class="px-3 py-2 text-xs text-gray-500 border-b border-gray-100 shrink-0 dark:border-gray-800 dark:text-gray-400">
                <span class="font-medium text-gray-700 dark:text-gray-300">{{ $conversa['canal'] }}</span>

                @if ($conversa['iniciada_em'] !== null)
                    · {{ $conversa['iniciada_em']->format('d/m/Y H:i') }}
                    @if ($conversa['encerrada_em'] !== null)
                        até {{ $conversa['encerrada_em']->format('d/m/Y H:i') }}
                    @endif
                @elseif ($conversa['encerrada_em'] !== null)
                    · encerrada em {{ $conversa['encerrada_em']->format('d/m/Y H:i') }}
                @endif

                · {{ $conversa['falas'] }} {{ $conversa['falas'] === 1 ? 'fala' : 'falas' }}

                @if ($conversa['ativa'])
                    · <span class="text-emerald-700 dark:text-emerald-400">em andamento</span>
                @else
                    · {{ $rotuloDoMotivo($conversa['motivo']) }}
                @endif
            </section>

            <section class="flex flex-col min-h-0 gap-3 p-3 overflow-y-auto grow">
                @include('claudinho::livewire.partials.mensagens', [
                    'mensagens' => $conversa['mensagens'],
                    'prefixo' => 'arquivo-'.$conversa['tipo'].'-'.$conversa['id'],
                    'vazio' => 'Esta conversa não tem mensagem nenhuma.',
                ])

                {{-- A pendência aparece como aviso, e não como o card de confirmar/cancelar do
                     chat: quem decide está do outro lado, no aplicativo de mensagens, e um
                     botão aqui executaria a alteração em nome dele. --}}
                @foreach ($conversa['pendentes'] as $pendente)
                    <article wire:key="arquivo-pendente-{{ $pendente['id'] }}"
                        class="px-3 py-2 text-xs border rounded-lg border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                        <span class="font-medium">Aguardando a confirmação de quem está conversando:</span>
                        {{ $pendente['confirmacao'] ?? $pendente['nome'] }}
                    </article>
                @endforeach
            </section>
        </section>
    @endif
</div>
