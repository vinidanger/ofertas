@extends('layouts.public')
@section('title', 'Termos de uso')

@section('content')
<div class="container py-5" style="max-width: 820px">
    <h1 class="fw-bold mb-4">Termos de uso</h1>
    <p class="text-muted">Texto-base: revise com um advogado antes de vender.</p>
    <h2 class="h5 fw-bold mt-4">1. O serviço</h2>
    <p>O {{ config('app.name') }} automatiza a busca de ofertas, a geração de links de afiliado e o envio de mensagens para grupos de WhatsApp indicados pelo cliente.</p>
    <h2 class="h5 fw-bold mt-4">2. Contas de terceiros</h2>
    <p>O cliente conecta as <strong>próprias</strong> contas de afiliado (Shopee, Mercado Livre) e o <strong>próprio</strong> número de WhatsApp. O cliente é responsável por cumprir os termos dessas plataformas, inclusive os programas de afiliados e as políticas do WhatsApp. Bloqueios de número ou de conta de afiliado aplicados por essas plataformas não são de responsabilidade do {{ config('app.name') }}.</p>
    <h2 class="h5 fw-bold mt-4">3. Grupos e destinatários</h2>
    <p>O cliente declara que os participantes dos seus grupos entraram por vontade própria (por exemplo, pelo link de convite) e é responsável pelo conteúdo das mensagens, inclusive pelas regras de publicidade aplicáveis.</p>
    <h2 class="h5 fw-bold mt-4">4. Preços e ofertas</h2>
    <p>Preços e disponibilidade mudam a qualquer momento nas lojas. O {{ config('app.name') }} revalida as informações antes do envio, mas não garante preço, estoque ou comissão.</p>
    <h2 class="h5 fw-bold mt-4">5. Assinatura</h2>
    <p>Cobrança mensal por cartão (recorrente) ou Pix. Sem pagamento, após o período de carência, os envios são pausados. O cancelamento mantém o acesso até o fim do período pago.</p>
    <h2 class="h5 fw-bold mt-4">6. Dados</h2>
    <p>Credenciais de terceiros são armazenadas criptografadas e usadas apenas para executar o serviço. Veja a <a href="{{ route('privacy') }}">política de privacidade</a>.</p>
</div>
@endsection
