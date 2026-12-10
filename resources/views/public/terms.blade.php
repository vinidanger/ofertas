@extends('layouts.public')
@section('title', 'Termos de uso')

@php
    use App\Support\Brand;
    $app = Brand::name();
    $email = Brand::legal('legal_email');
    $updated = Brand::legal('legal_updated');
    $forum = Brand::legal('legal_forum');
    $grace = (int) config('ofertas.billing.grace_days', 3);
    $retention = (int) config('ofertas.billing.data_retention_days', 30);
    $contact = $email ? 'o e-mail <a href="mailto:' . e($email) . '">' . e($email) . '</a>' : 'os canais de atendimento informados no site';
@endphp

@section('content')
<article class="container legal">
    <h1>Termos de uso</h1>
    <p class="legal-meta">@if ($updated) Última atualização: {{ $updated }} @else Vigente a partir da publicação nesta página @endif</p>

    @include('public.legal._identity')

    <p>Estes Termos regem o uso do site e da plataforma {{ $app }}. Ao criar uma conta ou usar o serviço, você declara que leu, entendeu e aceita estes Termos e a <a href="{{ route('privacy') }}">Política de privacidade</a>. Se não concordar, não use o serviço.</p>

    <ol class="legal-toc">
        <li><a href="#t1">Definições</a></li>
        <li><a href="#t2">O serviço</a></li>
        <li><a href="#t3">Cadastro e conta</a></li>
        <li><a href="#t4">Planos, teste grátis e pagamento</a></li>
        <li><a href="#t5">Direito de arrependimento</a></li>
        <li><a href="#t6">Cancelamento e inadimplência</a></li>
        <li><a href="#t7">Contas e plataformas de terceiros</a></li>
        <li><a href="#t8">Grupos, mensagens e publicidade</a></li>
        <li><a href="#t9">Condutas proibidas</a></li>
        <li><a href="#t10">Preços, ofertas e comissões</a></li>
        <li><a href="#t11">Disponibilidade e suporte</a></li>
        <li><a href="#t12">Responsabilidades</a></li>
        <li><a href="#t13">Propriedade intelectual</a></li>
        <li><a href="#t14">Suspensão e encerramento</a></li>
        <li><a href="#t15">Alterações dos Termos</a></li>
        <li><a href="#t16">Lei aplicável e foro</a></li>
    </ol>

    <h2 id="t1">1. Definições</h2>
    <ul>
        <li><strong>Plataforma ou serviço:</strong> o site, o painel e as automações do {{ $app }}.</li>
        <li><strong>Cliente ou você:</strong> a pessoa física maior de 18 anos ou a pessoa jurídica que cria uma conta.</li>
        <li><strong>Plataformas de terceiros:</strong> lojas e programas de afiliados (como Shopee e Mercado Livre), o WhatsApp e os provedores de pagamento, que não pertencem ao {{ $app }}.</li>
        <li><strong>Grupos:</strong> os grupos de WhatsApp administrados pelo cliente e escolhidos por ele para receber as ofertas.</li>
    </ul>

    <h2 id="t2">2. O serviço</h2>
    <p>O {{ $app }} é um software oferecido por assinatura (SaaS) que:</p>
    <ul>
        <li>encontra ofertas em lojas on-line;</li>
        <li>gera links com o código de afiliado do próprio cliente;</li>
        <li>envia essas ofertas, nos horários configurados por ele, aos grupos de WhatsApp conectados ao seu número;</li>
        <li>apresenta relatórios de envios, cliques e comissões.</li>
    </ul>
    <p>O {{ $app }} é uma ferramenta de automação. Não é loja, não vende os produtos anunciados, não intermedeia compras e não é parte nas relações entre o cliente, os participantes dos grupos e as lojas. O {{ $app }} não é afiliado, patrocinado nem endossado pela Shopee, pelo Mercado Livre ou pelo WhatsApp (Meta). As marcas citadas pertencem aos seus titulares.</p>

    <h2 id="t3">3. Cadastro e conta</h2>
    <p>Você deve informar dados verdadeiros, completos e atualizados. O login e a senha são pessoais: você é responsável por mantê-los em sigilo e por tudo o que for feito com eles. Avise-nos imediatamente por {!! $contact !!} em caso de uso não autorizado. Podemos recusar ou cancelar cadastros com dados falsos.</p>

    <h2 id="t4">4. Planos, teste grátis e pagamento</h2>
    <ul>
        <li><strong>Planos:</strong> os planos, preços e limites (número de grupos, envios e lojas) são os informados no site e no painel no momento da contratação.</li>
        <li><strong>Teste grátis:</strong> quando houver, o teste tem a duração indicada no plano. Ao fim do teste, a assinatura só continua se você cadastrar um meio de pagamento.</li>
        <li><strong>Cobrança:</strong> a assinatura é mensal e pré-paga.
            <ul>
                <li>No cartão de crédito, a cobrança é recorrente e automática a cada ciclo, até o cancelamento.</li>
                <li>No Pix, a cobrança é gerada antes do vencimento de cada ciclo.</li>
            </ul>
        </li>
        <li><strong>Processamento:</strong> os pagamentos são processados pelo Mercado Pago. O {{ $app }} não armazena os dados completos do seu cartão.</li>
        <li><strong>Reajuste:</strong> o preço pode ser reajustado. Avisaremos com pelo menos 30 dias de antecedência, e o novo valor só vale a partir do ciclo seguinte ao aviso. Se não concordar, você pode cancelar antes do novo valor entrar em vigor.</li>
        <li><strong>Mudança de plano:</strong> as mudanças de plano valem conforme as regras exibidas no painel no momento da alteração.</li>
    </ul>

    <h2 id="t5">5. Direito de arrependimento</h2>
    <p>Como a contratação é feita pela internet, o consumidor pode desistir em até <strong>7 (sete) dias</strong> contados da contratação ou do primeiro pagamento, sem precisar justificar (art. 49 do Código de Defesa do Consumidor). Para isso, basta pedir por {!! $contact !!}. O valor pago será devolvido integralmente, pelo mesmo meio de pagamento, no prazo de processamento do meio utilizado.</p>

    <h2 id="t6">6. Cancelamento e inadimplência</h2>
    <ul>
        <li><strong>Como cancelar:</strong> você pode cancelar a qualquer momento pelo próprio painel, sem multa e sem fidelidade. O acesso continua até o fim do ciclo já pago e não há cobrança nos ciclos seguintes. Fora da hipótese do item 5, não há reembolso proporcional do ciclo em curso.</li>
        <li><strong>Falta de pagamento:</strong> se o pagamento não for confirmado, o serviço continua por um prazo de tolerância de {{ $grace }} dias. Depois disso, os envios automáticos são pausados até a regularização.</li>
        <li><strong>Dados após o cancelamento:</strong> as configurações da conta ficam guardadas por {{ $retention }} dias, conforme a Política de privacidade.</li>
    </ul>

    <h2 id="t7">7. Contas e plataformas de terceiros</h2>
    <p>O cliente conecta ao serviço as <strong>próprias</strong> contas de afiliado e o <strong>próprio</strong> número de WhatsApp, e autoriza o {{ $app }} a usá-los em seu nome exclusivamente para executar o serviço. O cliente declara que é titular dessas contas ou está autorizado a usá-las, e se compromete a cumprir os termos, as políticas e os programas de afiliados de cada plataforma, inclusive as políticas de uso do WhatsApp.</p>
    <p>As plataformas de terceiros podem alterar suas regras e interfaces, limitar ou suspender contas, bloquear números de WhatsApp, recusar ou estornar comissões, ou encerrar programas a qualquer momento. Esses atos são de responsabilidade das próprias plataformas e estão fora do controle do {{ $app }}. O serviço adota limites de ritmo de envio para reduzir riscos, mas não garante que um número ou uma conta não será restringido.</p>

    <h2 id="t8">8. Grupos, mensagens e publicidade</h2>
    <p>O cliente é o único responsável:</p>
    <ul>
        <li>pelos grupos que administra e pelos participantes que inclui neles, devendo garantir que entraram por vontade própria, por exemplo pelo link de convite, e que podem sair quando quiserem;</li>
        <li>pelo conteúdo das mensagens enviadas em seu nome, inclusive os textos e modelos que configurar;</li>
        <li>pelo cumprimento das normas de publicidade, do Código de Defesa do Consumidor e do Código Brasileiro de Autorregulamentação Publicitária, inclusive a identificação clara de que as mensagens são publicidade e podem gerar comissão;</li>
        <li>como controlador, pelo tratamento dos dados pessoais dos participantes dos seus grupos, nos termos da LGPD.</li>
    </ul>

    <h2 id="t9">9. Condutas proibidas</h2>
    <p>É proibido usar o serviço para:</p>
    <ul>
        <li>enviar mensagens a pessoas que não consentiram em recebê-las (spam) ou adicionar pessoas a grupos sem autorização;</li>
        <li>divulgar produtos ilícitos, falsificados, proibidos ou que violem os termos das lojas e dos programas de afiliados;</li>
        <li>fazer publicidade enganosa ou abusiva, ou fraudar cliques, vendas ou comissões;</li>
        <li>violar direitos de terceiros, como direitos autorais, marcas, imagem e privacidade;</li>
        <li>contornar limites do plano, sobrecarregar a infraestrutura, explorar falhas de segurança, fazer engenharia reversa ou revender o acesso sem autorização;</li>
        <li>praticar qualquer ato contrário à lei, à moral ou aos bons costumes.</li>
    </ul>

    <h2 id="t10">10. Preços, ofertas e comissões</h2>
    <p>Preços, descontos, estoque e condições dos produtos são definidos pelas lojas e podem mudar a qualquer momento. O {{ $app }} revalida as ofertas antes do envio para reduzir divergências, mas não garante:</p>
    <ul>
        <li>que o preço ou a disponibilidade continuarão os mesmos no momento do clique;</li>
        <li>volume de cliques, vendas ou faturamento;</li>
        <li>que as comissões serão aprovadas ou pagas pelas plataformas.</li>
    </ul>
    <p>A compra do produto é uma relação exclusiva entre o comprador e a loja.</p>

    <h2 id="t11">11. Disponibilidade e suporte</h2>
    <p>Trabalhamos para manter o serviço disponível de forma contínua. Ainda assim, podem ocorrer interrupções por:</p>
    <ul>
        <li>manutenção, que avisaremos com antecedência sempre que possível;</li>
        <li>falhas de provedores;</li>
        <li>instabilidade ou mudanças nas plataformas de terceiros;</li>
        <li>caso fortuito ou força maior.</li>
    </ul>
    <p>O suporte é prestado pelos canais informados no site, em horário comercial.</p>

    <h2 id="t12">12. Responsabilidades</h2>
    <p>O {{ $app }} responde pela prestação do serviço nos termos da lei. Ele não responde por danos causados:</p>
    <ul>
        <li>por culpa exclusiva do cliente ou de terceiros, inclusive as plataformas de terceiros;</li>
        <li>pelo conteúdo das mensagens e das ofertas divulgadas pelo cliente;</li>
        <li>por bloqueios, suspensões ou alterações promovidos pelas plataformas de terceiros;</li>
        <li>por lucros cessantes ou comissões não recebidas por motivos alheios ao serviço.</li>
    </ul>
    <p>Quando o cliente for pessoa jurídica que não se enquadre como consumidora, a responsabilidade total do {{ $app }} fica limitada ao valor pago pelo cliente nos 12 meses anteriores ao fato. Nada nestes Termos exclui ou limita direitos que o Código de Defesa do Consumidor garante ao consumidor.</p>
    <p>O cliente se compromete a indenizar o {{ $app }} por prejuízos decorrentes de violação destes Termos, da lei ou de direitos de terceiros causada por ele.</p>

    <h2 id="t13">13. Propriedade intelectual</h2>
    <p>O software, a marca, o layout e os conteúdos da plataforma pertencem ao {{ $app }} ou aos seus licenciantes. A assinatura concede ao cliente uma licença de uso pessoal, não exclusiva e intransferível, válida enquanto a assinatura estiver ativa. Os modelos de mensagem e as configurações criados pelo cliente continuam sendo dele.</p>

    <h2 id="t14">14. Suspensão e encerramento</h2>
    <p>Podemos suspender ou encerrar a conta que violar estes Termos, a lei ou as políticas das plataformas de terceiros, ou que coloque em risco a segurança do serviço ou de outros usuários. Sempre que possível, a suspensão será precedida de aviso e de prazo para correção, salvo em casos graves ou por determinação legal. Se o encerramento não decorrer de culpa do cliente, devolveremos o valor proporcional ao período pago e não utilizado.</p>

    <h2 id="t15">15. Alterações dos Termos</h2>
    <p>Estes Termos podem ser atualizados. A data da última atualização fica no topo da página. Mudanças relevantes serão avisadas pelo painel ou por e-mail com antecedência razoável. Continuar usando o serviço depois que a mudança entrar em vigor significa aceitá-la. Se não concordar, você pode cancelar a qualquer momento.</p>

    <h2 id="t16">16. Lei aplicável e foro</h2>
    <p>Estes Termos são regidos pelas leis da República Federativa do Brasil. Para clientes consumidores, fica eleito o foro do domicílio do consumidor (art. 101, I, do Código de Defesa do Consumidor). Para os demais clientes, fica eleito o foro da comarca @if ($forum) de {{ $forum }}@else da sede do {{ $app }}@endif, com renúncia a qualquer outro, por mais privilegiado que seja.</p>
    <p>Antes de recorrer ao Judiciário, recomendamos procurar o nosso atendimento por {!! $contact !!}. A plataforma pública <a href="https://www.consumidor.gov.br" target="_blank" rel="noopener">consumidor.gov.br</a> também está disponível para consumidores.</p>
</article>
@endsection
