@extends('layouts.app')
@section('title', 'Lojas')

@section('content')
<p class="text-muted">Conecte suas contas de afiliado. Os links enviados nos grupos são gerados com a <strong>sua</strong> conta, então a comissão é sua.</p>

<div class="row g-4">
@foreach ($stores as $store)
    @php $c = $connections[$store->id] ?? null; @endphp
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-shop me-2"></i>{{ $store->name }}
                @if ($c)
                    <span class="ms-auto status {{ $c->status === 'ok' ? 'ok' : ($c->status === 'pending' ? 'idle' : 'bad') }}">{{ $c->statusLabel() }}</span>
                @else
                    <span class="ms-auto status idle">Não conectada</span>
                @endif
            </div>
            <div class="card-body">
                @if ($c?->last_error)
                    <div class="alert alert-warning small">{{ $c->last_error }}</div>
                @endif

                <form method="POST" action="{{ route('app.connections.update', $store->key) }}" id="conn-{{ $store->key }}">
                    @csrf
                    @if ($store->key === 'shopee')
                        <div class="mb-3">
                            <label class="form-label">App ID</label>
                            <input name="app_id" class="form-control" value="{{ old('app_id', $c?->credential('app_id')) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Secret</label>
                            <input type="password" name="secret" class="form-control" placeholder="{{ $c ? '•••••• (deixe vazio para manter)' : '' }}" autocomplete="off">
                        </div>
                        <details class="mb-3 small">
                            <summary class="fw-semibold">Onde encontro isso?</summary>
                            <ol class="mt-2 text-muted ps-3">
                                <li>Entre em <a href="https://affiliate.shopee.com.br" target="_blank" rel="noopener">affiliate.shopee.com.br</a> com sua conta de afiliado aprovada.</li>
                                <li>Abra <strong>Open API</strong> no menu (se não aparecer, solicite o acesso pelo próprio painel).</li>
                                <li>Copie o <strong>App ID</strong> e o <strong>Secret</strong> e cole aqui.</li>
                            </ol>
                        </details>
                    @else
                        <div class="mb-3">
                            <label class="form-label">Sua etiqueta (tag) de afiliado</label>
                            <input name="tag" class="form-control" value="{{ old('tag', $c?->credential('tag')) }}" placeholder="ex.: seunome" required>
                            <div class="form-text">É a etiqueta que aparece no Gerador de links do painel de afiliados.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Cookies da sessão</label>
                            <textarea name="cookies" rows="4" class="form-control font-monospace small" placeholder="{{ $c ? 'Já salvos. Cole novamente só se a sessão expirar.' : '_csrf=...; _d2id=...; ssid=...' }}"></textarea>
                        </div>
                        <details class="mb-3 small">
                            <summary class="fw-semibold">Como copiar os cookies (2 minutos)</summary>
                            <ol class="mt-2 text-muted ps-3">
                                <li>No computador, entre no <a href="https://www.mercadolivre.com.br/afiliados" target="_blank" rel="noopener">painel de afiliados do Mercado Livre</a> e abra o <strong>Gerador de links</strong>.</li>
                                <li>Aperte <kbd>F12</kbd> → aba <strong>Rede (Network)</strong> → recarregue a página (<kbd>F5</kbd>).</li>
                                <li>Clique na primeira linha (o documento da página) → <strong>Cabeçalhos da solicitação</strong> → copie o valor inteiro de <code>cookie</code>.</li>
                                <li>Cole aqui. Quando a sessão expirar (algumas semanas), avisamos você no WhatsApp para repetir.</li>
                            </ol>
                        </details>
                    @endif
                </form>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" form="conn-{{ $store->key }}">{{ $c ? 'Salvar e testar' : 'Conectar' }}</button>
                        @if ($c)
                            <form method="POST" action="{{ route('app.connections.test', $store->key) }}">@csrf<button class="btn btn-light border">Testar</button></form>
                            <form method="POST" action="{{ route('app.connections.destroy', $store->key) }}" class="ms-auto" data-confirm="Desconectar {{ $store->name }}?">@csrf @method('DELETE')<button class="btn btn-link text-danger">Desconectar</button></form>
                        @endif
                    </div>
                @if ($c?->checked_at)
                    <div class="small text-muted mt-2">Último teste: {{ $c->checked_at->format('d/m/Y H:i') }}</div>
                @endif
            </div>
        </div>
    </div>
@endforeach
</div>
@endsection
