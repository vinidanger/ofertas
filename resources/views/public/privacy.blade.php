@extends('layouts.public')
@section('title', 'Política de privacidade')

@php
    use App\Support\Brand;
    $app = Brand::name();
    $email = Brand::legal('legal_email');
    $updated = Brand::legal('legal_updated');
    $retention = (int) config('ofertas.billing.data_retention_days', 30);
    $contact = $email ? 'o e-mail <a href="mailto:' . e($email) . '">' . e($email) . '</a>' : 'os canais de atendimento informados no site';
@endphp

@section('content')
<article class="container legal">
    <h1>Política de privacidade</h1>
    <p class="legal-meta">@if ($updated) Última atualização: {{ $updated }} @else Vigente a partir da publicação nesta página @endif</p>

    @include('public.legal._identity')

    <p>Esta Política explica como o {{ $app }} trata dados pessoais no site, no painel e na prestação do serviço de automação de ofertas, em conformidade com a Lei Geral de Proteção de Dados Pessoais (Lei nº 13.709/2018, “LGPD”), com o Marco Civil da Internet (Lei nº 12.965/2014) e com o Código de Defesa do Consumidor (Lei nº 8.078/1990). Ao usar o serviço, você declara que leu e compreendeu esta Política. Ela complementa os <a href="{{ route('terms') }}">Termos de uso</a>.</p>

    <ol class="legal-toc">
        <li><a href="#p1">Quem somos e papéis na LGPD</a></li>
        <li><a href="#p2">Dados que tratamos</a></li>
        <li><a href="#p3">Finalidades e bases legais</a></li>
        <li><a href="#p4">Dados dos participantes dos grupos</a></li>
        <li><a href="#p5">Compartilhamento</a></li>
        <li><a href="#p6">Transferência internacional</a></li>
        <li><a href="#p7">Cookies e armazenamento local</a></li>
        <li><a href="#p8">Segurança</a></li>
        <li><a href="#p9">Prazo de guarda e exclusão</a></li>
        <li><a href="#p10">Seus direitos</a></li>
        <li><a href="#p11">Crianças e adolescentes</a></li>
        <li><a href="#p12">Encarregado e contato</a></li>
        <li><a href="#p13">Alterações desta Política</a></li>
    </ol>

    <h2 id="p1">1. Quem somos e papéis na LGPD</h2>
    <p>O {{ $app }}, identificado no quadro acima, é o <strong>controlador</strong> dos dados pessoais dos clientes que se cadastram na plataforma (dados de conta, de cobrança e de uso do painel).</p>
    <p>Em relação aos dados dos participantes dos grupos de WhatsApp administrados pelo cliente, o <strong>cliente é o controlador</strong> e o {{ $app }} atua como <strong>operador</strong>, tratando esses dados apenas para executar o serviço contratado e conforme as instruções do cliente (art. 39 da LGPD).</p>

    <h2 id="p2">2. Dados que tratamos</h2>
    <h3>2.1 Fornecidos por você</h3>
    <ul>
        <li><strong>Cadastro:</strong> nome, e-mail, número de celular, senha (guardada apenas em forma de hash irreversível) e, quando informado, CPF ou CNPJ.</li>
        <li><strong>Integrações:</strong> credenciais e identificadores das suas contas de afiliado (por exemplo, Shopee e Mercado Livre), como chaves de API, tokens de acesso e cookies de sessão que você nos fornece ou autoriza.</li>
        <li><strong>WhatsApp:</strong> número conectado, nome e identificador dos grupos escolhidos por você, horários e modelos de mensagem configurados.</li>
        <li><strong>Atendimento:</strong> o conteúdo das mensagens que você nos envia.</li>
    </ul>
    <h3>2.2 Coletados automaticamente</h3>
    <ul>
        <li><strong>Registros de acesso:</strong> endereço IP, data e hora de acesso, navegador e páginas acessadas no painel.</li>
        <li><strong>Uso do serviço:</strong> ofertas enviadas, links gerados, cliques contabilizados, conversões e comissões importadas das plataformas de afiliados, e registros de erros e envios.</li>
    </ul>
    <h3>2.3 Recebidos de terceiros</h3>
    <ul>
        <li><strong>Pagamentos:</strong> status da assinatura, meio de pagamento utilizado e identificadores da transação, informados pelo Mercado Pago. <strong>Não recebemos nem armazenamos o número completo do seu cartão.</strong></li>
        <li><strong>Plataformas de afiliados:</strong> relatórios de cliques, pedidos e comissões da sua conta, quando você conecta a integração.</li>
    </ul>

    <h2 id="p3">3. Finalidades e bases legais</h2>
    <table>
        <thead><tr><th>Finalidade</th><th>Base legal (LGPD, art. 7º)</th></tr></thead>
        <tbody>
            <tr><td>Criar e manter sua conta, autenticar seu acesso e prestar o serviço contratado (buscar ofertas, gerar links de afiliado, enviar mensagens aos grupos, montar relatórios)</td><td>Execução de contrato (inciso V)</td></tr>
            <tr><td>Cobrar a assinatura, emitir comprovantes e cumprir obrigações fiscais e contábeis</td><td>Execução de contrato (V) e cumprimento de obrigação legal (II)</td></tr>
            <tr><td>Guardar registros de acesso à aplicação por 6 meses</td><td>Obrigação legal — art. 15 do Marco Civil da Internet (II)</td></tr>
            <tr><td>Avisos operacionais sobre a sua conta (cobrança, conexão do WhatsApp caída, credencial expirada)</td><td>Execução de contrato (V)</td></tr>
            <tr><td>Prevenir fraudes e abusos, proteger a segurança da plataforma e dos usuários</td><td>Legítimo interesse (IX)</td></tr>
            <tr><td>Melhorar o serviço com estatísticas de uso agregadas</td><td>Legítimo interesse (IX)</td></tr>
            <tr><td>Defender direitos em processos judiciais, administrativos ou arbitrais</td><td>Exercício regular de direitos (VI)</td></tr>
        </tbody>
    </table>
    <p>Não usamos seus dados para publicidade de terceiros e não vendemos dados pessoais. Não tomamos decisões sobre você baseadas unicamente em tratamento automatizado que afetem seus interesses (art. 20 da LGPD).</p>

    <h2 id="p4">4. Dados dos participantes dos grupos</h2>
    <p>O serviço envia mensagens para grupos de WhatsApp escolhidos pelo cliente. Não acessamos o conteúdo das conversas dos grupos nem coletamos a lista de participantes para outras finalidades.</p>
    <p>Para contar cliques nos links de oferta, quando alguém clica em um link encurtado do serviço, registramos data e hora, o navegador (user agent) e uma <strong>versão cifrada e irreversível do endereço IP</strong> (hash). Usamos esses dados apenas para contar cliques únicos e descartar robôs, e não identificamos quem clicou. Depois do clique, a pessoa é levada à loja (por exemplo, Shopee ou Mercado Livre), que passa a tratar os dados dela conforme a política de privacidade da própria loja.</p>
    <p>O cliente, como controlador, é responsável por informar os participantes dos seus grupos sobre o envio de ofertas com links de afiliado e por atender aos pedidos deles.</p>

    <h2 id="p5">5. Compartilhamento</h2>
    <p>Compartilhamos dados apenas na medida necessária, com:</p>
    <ul>
        <li><strong>Mercado Pago</strong>, para processar pagamentos e assinaturas.</li>
        <li><strong>Provedor da API de WhatsApp</strong>, para conectar o seu número e enviar as mensagens que você programou.</li>
        <li><strong>Plataformas de afiliados</strong> (Shopee, Mercado Livre e outras que você conectar), para gerar seus links e obter seus relatórios, sempre em nome da sua própria conta.</li>
        <li><strong>Fornecedores de infraestrutura</strong>: hospedagem, rede de distribuição e proteção (CDN), envio de e-mails e fontes tipográficas.</li>
        <li><strong>Autoridades públicas</strong>, quando houver obrigação legal ou ordem judicial.</li>
        <li><strong>Sucessores</strong>, em caso de reorganização societária, fusão ou venda do negócio, mantidas as garantias desta Política.</li>
    </ul>
    <p>Esses fornecedores só podem usar os dados para as finalidades descritas aqui e devem adotar medidas de segurança compatíveis.</p>

    <h2 id="p6">6. Transferência internacional</h2>
    <p>Alguns fornecedores (por exemplo, a rede de distribuição de conteúdo e o serviço de fontes tipográficas) podem processar dados, como o endereço IP de acesso, em servidores fora do Brasil. Essas transferências ocorrem nas hipóteses do art. 33 da LGPD, em especial quando são necessárias para executar o contrato e com fornecedores que adotam cláusulas contratuais e garantias de proteção de dados.</p>

    <h2 id="p7">7. Cookies e armazenamento local</h2>
    <ul>
        <li><strong>Cookies essenciais:</strong> mantêm sua sessão logada e protegem os formulários contra ataques (token CSRF). Sem eles, o painel não funciona, por isso não podem ser desativados.</li>
        <li><strong>Armazenamento local do navegador:</strong> guarda apenas a sua preferência de tema (claro ou escuro).</li>
    </ul>
    <p>Não usamos cookies de publicidade nem ferramentas de rastreamento de terceiros para marketing. Você pode apagar cookies nas configurações do navegador, mas precisará entrar de novo.</p>

    <h2 id="p8">8. Segurança</h2>
    <p>Adotamos medidas técnicas e administrativas para proteger os dados (art. 46 da LGPD), entre elas:</p>
    <ul>
        <li>tráfego criptografado com HTTPS;</li>
        <li>senhas guardadas com hash;</li>
        <li>credenciais de terceiros (tokens, chaves e cookies das contas de afiliado) criptografadas no banco de dados;</li>
        <li>separação dos dados de cada cliente;</li>
        <li>acesso administrativo restrito e registrado em log de auditoria.</li>
    </ul>
    <p>Nenhum sistema é totalmente imune a incidentes. Se ocorrer um incidente de segurança que possa gerar risco ou dano relevante, comunicaremos os titulares afetados e a Autoridade Nacional de Proteção de Dados (ANPD), nos termos do art. 48 da LGPD.</p>

    <h2 id="p9">9. Prazo de guarda e exclusão</h2>
    <ul>
        <li><strong>Conta ativa:</strong> os dados ficam guardados enquanto a assinatura estiver ativa.</li>
        <li><strong>Após o cancelamento:</strong> os dados ficam guardados por {{ $retention }} dias, para que você possa voltar sem perder suas configurações. Depois disso, ou antes, se você pedir, eles são excluídos ou anonimizados.</li>
        <li><strong>Registros de acesso:</strong> 6 meses (art. 15 do Marco Civil da Internet).</li>
        <li><strong>Dados fiscais e de cobrança:</strong> pelo prazo exigido pela legislação tributária, em regra 5 anos.</li>
        <li><strong>Defesa em processos:</strong> dados necessários a processos judiciais, administrativos ou arbitrais ficam guardados até o fim dos prazos de prescrição aplicáveis.</li>
    </ul>
    <p>Quando você desconecta uma integração, as credenciais dela deixam de ser usadas pelo serviço.</p>

    <h2 id="p10">10. Seus direitos</h2>
    <p>Nos termos do art. 18 da LGPD, você pode solicitar, a qualquer momento e gratuitamente:</p>
    <ul>
        <li>confirmação de que tratamos seus dados e acesso a eles;</li>
        <li>correção de dados incompletos, inexatos ou desatualizados;</li>
        <li>anonimização, bloqueio ou eliminação de dados desnecessários, excessivos ou tratados em desconformidade com a lei;</li>
        <li>portabilidade dos dados a outro fornecedor;</li>
        <li>eliminação dos dados tratados com base no consentimento, quando for o caso;</li>
        <li>informação sobre as entidades com as quais compartilhamos dados;</li>
        <li>revisão de decisões tomadas unicamente com base em tratamento automatizado;</li>
        <li>oposição a tratamento realizado em desconformidade com a lei.</li>
    </ul>
    <p>Muitos dados podem ser consultados e corrigidos diretamente no painel. Para os demais pedidos, escreva para {!! $contact !!}. Poderemos pedir informações para confirmar sua identidade e responderemos em até 15 dias. Você também pode apresentar reclamação à ANPD (<a href="https://www.gov.br/anpd" target="_blank" rel="noopener">gov.br/anpd</a>) ou aos órgãos de defesa do consumidor.</p>

    <h2 id="p11">11. Crianças e adolescentes</h2>
    <p>O serviço é destinado a maiores de 18 anos e a pessoas jurídicas. Não coletamos intencionalmente dados de crianças e adolescentes. Se identificarmos um cadastro desse tipo, ele será excluído.</p>

    <h2 id="p12">12. Encarregado e contato</h2>
    <p>Dúvidas, pedidos e reclamações sobre privacidade e proteção de dados podem ser enviados ao encarregado pelo tratamento de dados pessoais (art. 41 da LGPD) por {!! $contact !!}.</p>

    <h2 id="p13">13. Alterações desta Política</h2>
    <p>Podemos atualizar esta Política para refletir mudanças no serviço ou na legislação. A data da última atualização fica no topo da página. Mudanças relevantes serão avisadas pelo painel ou por e-mail antes de entrarem em vigor.</p>
</article>
@endsection
