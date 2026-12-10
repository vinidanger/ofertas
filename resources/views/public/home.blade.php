@extends('layouts.public')
@section('title', \App\Support\Brand::text('hero_title'))
@section('description', \App\Support\Brand::text('hero_subtitle'))

@php
    use App\Support\Brand;
    $trial = (int) $plans->max('trial_days');
    $offers = [
        ['🍟', 'Air Fryer 4L Digital Inox', '399,90', '229,90', 43, 'meli.la/…'],
        ['🎧', 'Fone Bluetooth com cancelamento de ruído', '249,90', '129,90', 48, 's.shopee.com.br/…'],
        ['⌚', 'Smartwatch tela AMOLED 1.9"', '299,00', '159,00', 47, 'meli.la/…'],
        ['🧹', 'Aspirador robô com mapeamento', '1.299,00', '799,00', 38, 's.shopee.com.br/…'],
    ];
@endphp

@section('content')
{{-- HERO --}}
<section class="lp-hero">
    <div class="lp-aurora" aria-hidden="true"><span></span><span></span><span></span></div>
    <div class="lp-grid-bg" aria-hidden="true"></div>
    <div class="container position-relative">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <span class="lp-badge" data-reveal><span class="pulse"></span>{{ Brand::text('hero_badge') }}</span>
                <h1 class="lp-h1" data-reveal>{!! Brand::heroTitleHtml() !!}</h1>
                <p class="lp-lead" data-reveal>{{ Brand::text('hero_subtitle') }}</p>
                <div class="d-flex flex-wrap gap-3 mt-4" data-reveal>
                    <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-lg lp-shine" data-magnetic>
                        {{ Brand::text('cta_label') }}{{ $trial ? " por {$trial} dias" : '' }} <i class="bi bi-arrow-right"></i>
                    </a>
                    <a href="#como-funciona" class="lp-btn lp-btn-ghost lp-btn-lg">Como funciona</a>
                </div>
                <div class="lp-ticks" data-reveal>
                    <span><i class="bi bi-check-circle-fill"></i> Sem cartão no teste</span>
                    <span><i class="bi bi-check-circle-fill"></i> Cancele quando quiser</span>
                    <span><i class="bi bi-check-circle-fill"></i> A comissão é 100% sua</span>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="lp-stage" data-tilt>
                    <div class="lp-chip lp-chip-a" data-float><i class="bi bi-cursor-fill"></i><div><small>Cliques hoje</small><strong data-count="412">0</strong></div></div>
                    <div class="lp-chip lp-chip-b" data-float><i class="bi bi-cash-coin"></i><div><small>Comissão do mês</small><strong>R$ <span data-count="1860">0</span></strong></div></div>
                    <div class="lp-chip lp-chip-c" data-float><i class="bi bi-shield-check"></i><div><small>Preço conferido</small><strong>antes do envio</strong></div></div>

                    <div class="lp-phone">
                        <div class="lp-phone-top">
                            <div class="avatar"><i class="bi bi-people-fill"></i></div>
                            <div><strong>Grupo de Ofertas 🔥</strong><small data-typing-label>online</small></div>
                        </div>
                        <div class="lp-chat" data-chat>
                            @foreach ($offers as [$emoji, $title, $de, $por, $off, $link])
                                <template>
                                    <div class="lp-msg">
                                        <div class="img">{{ $emoji }}</div>
                                        <div class="t">🔥 <b>{{ $title }}</b></div>
                                        <div class="de">De: <s>R$ {{ $de }}</s> ❌</div>
                                        <div class="por">💸 Por: <b>R$ {{ $por }}</b></div>
                                        <div class="off">📉 {{ $off }}% OFF</div>
                                        <div class="lk">🛒 {{ $link }}</div>
                                        <div class="time">agora ✓✓</div>
                                    </div>
                                </template>
                            @endforeach
                            <div class="lp-typing"><span></span><span></span><span></span></div>
                        </div>
                    </div>
                </div>
                <div class="lp-muted small text-center mt-3">Exemplo ilustrativo de mensagens enviadas no grupo.</div>
            </div>
        </div>
    </div>
</section>

{{-- FAIXA --}}
<section class="lp-marquee" aria-label="Lojas e destaques">
    <div class="track">
        @for ($i = 0; $i < 2; $i++)
            <span><i class="bi bi-bag-heart" style="color:#ee4d2d"></i> Shopee · API oficial de afiliados</span>
            <span><i class="bi bi-bag-check" style="color:#3483fa"></i> Mercado Livre · Programa de afiliados</span>
            <span><i class="bi bi-whatsapp" style="color:#25d366"></i> Envio no seu WhatsApp</span>
            <span><i class="bi bi-graph-down-arrow"></i> Histórico de preço</span>
            <span><i class="bi bi-shield-check"></i> Antiban com intervalos aleatórios</span>
            <span><i class="bi bi-cursor"></i> Cliques e comissões por grupo</span>
        @endfor
    </div>
</section>

{{-- COMO FUNCIONA --}}
<section class="lp-section" id="como-funciona">
    <div class="container">
        <div class="lp-head" data-reveal>
            <div class="lp-eyebrow">Como funciona</div>
            <h2 class="lp-h2">Do achado da oferta ao link no grupo, sem copiar e colar nada.</h2>
            <p class="lp-lead">Você configura uma vez. Depois o sistema trabalha o dia inteiro, no ritmo que você definir.</p>
        </div>
        <div class="lp-steps" data-steps>
            <div class="line" aria-hidden="true"><span></span></div>
            @foreach ([
                ['bi-search', 'Capturamos as ofertas', 'Buscamos as promoções da Shopee e do Mercado Livre várias vezes por hora.'],
                ['bi-funnel', 'Filtramos o desconto real', 'Comparamos com o histórico de preço. Preço inflado para "dar desconto" fica de fora.'],
                ['bi-link-45deg', 'Geramos o seu link', 'O link é criado com a sua conta de afiliado. Cada venda gera comissão para você.'],
                ['bi-send', 'Enviamos no grupo', 'Foto, preço "de/por" e o link, no horário e no intervalo que você escolheu.'],
            ] as $i => [$icon, $t, $d])
                <div class="lp-step" data-reveal style="--d: {{ $i * 120 }}ms">
                    <div class="ic"><i class="bi {{ $icon }}"></i><span>{{ $i + 1 }}</span></div>
                    <h3>{{ $t }}</h3>
                    <p>{{ $d }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- RECURSOS (bento) --}}
<section class="lp-section lp-alt" id="recursos">
    <div class="container">
        <div class="lp-head" data-reveal>
            <div class="lp-eyebrow">Recursos</div>
            <h2 class="lp-h2">Tudo o que um grupo de ofertas profissional precisa.</h2>
        </div>
        <div class="lp-bento">
            <article class="lp-card span-2 tall" data-spot data-reveal>
                <i class="bi bi-graph-down-arrow"></i>
                <h3>Desconto de verdade</h3>
                <p>Histórico de preço de cada produto. Só passa oferta abaixo da média dos últimos 30 dias.</p>
                <div class="lp-spark" aria-hidden="true">
                    <svg viewBox="0 0 300 90" preserveAspectRatio="none"><path d="M0,30 C30,28 45,20 70,26 C95,32 110,18 140,24 C170,30 185,22 210,28 C235,34 250,40 265,62 C275,76 288,80 300,82" /></svg>
                    <span class="tag">-43% hoje</span>
                </div>
            </article>
            @foreach ([
                ['bi-funnel', 'Filtros por grupo', 'Desconto mínimo, nota, vendas, preço máximo e palavras proibidas.'],
                ['bi-clock', 'Horário e ritmo', 'Janela de envio, intervalo aleatório e limite por dia. Nada de spam de madrugada.'],
                ['bi-check2-square', 'Aprovação ou automático', 'Aprove em lote com um clique ou deixe 100% automático.'],
                ['bi-cursor', 'Contagem de cliques', 'Cliques por oferta, por grupo e por horário.'],
            ] as [$icon, $t, $d])
                <article class="lp-card" data-spot data-reveal><i class="bi {{ $icon }}"></i><h3>{{ $t }}</h3><p>{{ $d }}</p></article>
            @endforeach
            <article class="lp-card span-2" data-spot data-reveal>
                <i class="bi bi-cash-coin"></i>
                <h3>Vendas e comissões</h3>
                <p>Importamos as vendas da Shopee e mostramos qual grupo vendeu e quanto você ganhou.</p>
                <div class="lp-bars" aria-hidden="true">@foreach ([38, 52, 44, 70, 61, 86, 74] as $h)<span style="--h: {{ $h }}%"></span>@endforeach</div>
            </article>
            @foreach ([
                ['bi-eye', 'Watchlist', 'Vigie produtos e receba a oferta quando o preço chegar no alvo.'],
                ['bi-arrow-repeat', 'Preço conferido', 'Se o preço subiu ou esgotou, a oferta não sai.'],
                ['bi-chat-square-text', 'Mensagens do seu jeito', 'Modelos com variáveis e prévia no formato do WhatsApp.'],
                ['bi-bell', 'Avisos no seu WhatsApp', 'Número desconectou? Você fica sabendo na hora.'],
            ] as [$icon, $t, $d])
                <article class="lp-card" data-spot data-reveal><i class="bi {{ $icon }}"></i><h3>{{ $t }}</h3><p>{{ $d }}</p></article>
            @endforeach
        </div>
    </div>
</section>

{{-- COMPARATIVO --}}
<section class="lp-section">
    <div class="container" style="max-width:920px">
        <div class="lp-head text-center mx-auto" data-reveal>
            <div class="lp-eyebrow">Manual × automático</div>
            <h2 class="lp-h2">Quanto tempo você gasta hoje?</h2>
        </div>
        <div class="lp-compare" data-reveal>
            <div class="row-h"><span></span><span>Fazendo na mão</span><span>Com o {{ Brand::name() }}</span></div>
            @foreach ([
                ['Procurar promoções', 'Horas por dia', 'Automático'],
                ['Conferir se o desconto é real', 'Quase impossível', 'Histórico de preço'],
                ['Gerar link de afiliado', 'Um por um', 'Automático'],
                ['Postar no grupo', 'Copiar e colar', 'Nos horários definidos'],
                ['Saber o que deu resultado', 'Não sabe', 'Cliques e vendas por grupo'],
                ['Postar enquanto dorme ou trabalha', 'Não', 'Sim'],
            ] as [$a, $b, $c])
                <div class="row-c"><span>{{ $a }}</span><span class="no"><i class="bi bi-x-lg"></i> {{ $b }}</span><span class="yes"><i class="bi bi-check-lg"></i> {{ $c }}</span></div>
            @endforeach
        </div>
    </div>
</section>

{{-- PLANOS --}}
<section class="lp-section lp-alt" id="planos">
    <div class="container">
        <div class="lp-head text-center mx-auto" data-reveal>
            <div class="lp-eyebrow">Planos</div>
            <h2 class="lp-h2">Comece grátis. Pague quando estiver dando resultado.</h2>
            <p class="lp-lead mx-auto">Cartão (renova sozinho) ou Pix mensal, pelo Mercado Pago.</p>
        </div>
        @include('public._plans')
    </div>
</section>

{{-- FAQ --}}
<section class="lp-section" id="faq">
    <div class="container" style="max-width:820px">
        <div class="lp-head text-center mx-auto" data-reveal>
            <div class="lp-eyebrow">Dúvidas</div>
            <h2 class="lp-h2">Perguntas frequentes</h2>
        </div>
        <div class="lp-faq" data-reveal>
            @foreach ([
                ['Preciso ser afiliado da Shopee e do Mercado Livre?', 'Sim. Os links são gerados com a sua conta de afiliado, então você precisa estar aprovado no programa de cada loja que quiser usar. Pode começar com só uma delas.'],
                ['A comissão vai para quem?', 'Para você. O sistema usa as suas credenciais de afiliado para criar cada link. Nós cobramos só a mensalidade.'],
                ['Qual número de WhatsApp é usado?', 'O seu. Você conecta pelo QR Code, igual ao WhatsApp Web. Recomendamos um número só para as ofertas.'],
                ['Meu número pode ser bloqueado?', 'O WhatsApp pode bloquear números que mandam spam ou recebem muitas denúncias. Por isso o sistema respeita horários, intervalos aleatórios e limites por dia. Convide as pessoas pelo link do grupo em vez de adicionar em massa.'],
                ['As ofertas saem sozinhas ou eu aprovo?', 'Você escolhe por grupo: envio automático ou com aprovação (aprova várias de uma vez no painel).'],
                ['Como sei se está dando resultado?', 'O painel mostra envios, cliques por oferta e grupo, melhor horário e, na Shopee, as vendas e comissões de cada grupo.'],
                ['E se o preço mudar antes do envio?', 'Conferimos o preço na loja antes de enviar. Se subiu ou esgotou, a oferta não sai.'],
                ['Posso cancelar quando quiser?', 'Pode. O acesso continua até o fim do período pago e não há multa.'],
            ] as $i => [$q, $a])
                <details @if (!$i) open @endif>
                    <summary>{{ $q }}<i class="bi bi-plus-lg"></i></summary>
                    <div class="ans"><p>{{ $a }}</p></div>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- CTA FINAL --}}
<section class="lp-section pt-0">
    <div class="container">
        <div class="lp-final" data-reveal>
            <div class="lp-aurora small" aria-hidden="true"><span></span><span></span></div>
            <h2 class="lp-h2">{{ Brand::text('final_title') }}</h2>
            <p>{{ Brand::text('final_text') }}</p>
            <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-lg lp-shine" data-magnetic>{{ Brand::text('cta_label') }} <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</section>
@endsection
