@extends('layouts.public')
@section('title', 'Privacidade')

@section('content')
<div class="container py-5" style="max-width: 820px">
    <h1 class="fw-bold mb-4">Política de privacidade</h1>
    <p class="text-muted">Texto-base conforme a LGPD: revise com um advogado antes de vender.</p>
    <h2 class="h5 fw-bold mt-4">Quais dados guardamos</h2>
    <p>Nome, e-mail, celular, CPF/CNPJ (opcional), dados de pagamento processados pelo Mercado Pago (não guardamos dados de cartão), credenciais das contas de afiliado e identificadores de grupos de WhatsApp.</p>
    <h2 class="h5 fw-bold mt-4">Para que usamos</h2>
    <p>Para executar o serviço contratado (gerar links e enviar ofertas), cobrar a assinatura e enviar avisos importantes sobre a conta.</p>
    <h2 class="h5 fw-bold mt-4">Segurança</h2>
    <p>Senhas e credenciais de terceiros são armazenadas com criptografia. O acesso administrativo é registrado em log de auditoria.</p>
    <h2 class="h5 fw-bold mt-4">Exclusão</h2>
    <p>Após o cancelamento, os dados ficam guardados por {{ config('ofertas.billing.data_retention_days') }} dias (para o caso de você voltar) e depois podem ser excluídos a seu pedido.</p>
</div>
@endsection
