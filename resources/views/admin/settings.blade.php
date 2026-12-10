@extends('layouts.admin')
@section('title', 'Configurações')

@section('content')
@php $groups = collect($fields)->groupBy(fn ($f) => $f[1], true); @endphp
<form method="POST" action="{{ route('admin.settings.update') }}" style="max-width:860px">
    @csrf @method('PUT')
    @foreach ($groups as $groupName => $items)
        <div class="card mb-4">
            <div class="card-header">{{ $groupName }}</div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ($items as $key => [$label, $g, $secret])
                        <div class="col-md-6">
                            <label class="form-label">{{ $label }}</label>
                            <input name="{{ $key }}" type="{{ $secret ? 'password' : 'text' }}" class="form-control {{ $secret ? 'font-monospace' : '' }}" value="{{ $secret ? '' : $values[$key] }}" placeholder="{{ $secret ? ($values[$key] ?: 'não configurado') : '' }}" autocomplete="off">
                        </div>
                    @endforeach
                </div>
                @if ($groupName === 'Mercado Pago')
                    <div class="alert alert-light border small mt-3 mb-0">
                        URL do webhook para cadastrar no Mercado Pago (Suas integrações → Webhooks), eventos <strong>Pagamentos</strong> e <strong>Planos e assinaturas</strong>:<br>
                        <code>{{ $webhookUrl }}</code>
                    </div>
                @endif
                @if ($groupName === 'E-mail (SMTP)')
                    <div class="alert alert-light border small mt-3 mb-0">Usado para "esqueci minha senha". Sem servidor configurado, os e-mails ficam só no log do sistema (ADM → Sistema).</div>
                @endif
                @if ($groupName === 'Plataforma')
                    <div class="alert alert-light border small mt-3 mb-0">A API de WhatsApp tem tela própria: <a href="{{ route('admin.whatsapp-api.edit') }}">ADM → API do WhatsApp</a>.</div>
                @endif
            </div>
        </div>
    @endforeach
    <p class="small text-muted">Campos secretos em branco mantêm o valor atual. Valores salvos aqui têm prioridade sobre o <code>.env</code>.</p>
    <button class="btn btn-primary">Salvar configurações</button>
</form>
@endsection
