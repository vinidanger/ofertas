@extends('layouts.admin')
@section('title', 'Saúde e coletas')

@section('content')
<div class="row g-4 mb-4">
    @foreach ($stores as $s)
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center">
                    {{ $s->name }}
                    <span class="ms-2">@include('partials.collect-status', ['store' => $s])</span>
                    <form method="POST" action="{{ route('admin.health.collect', $s->key) }}" class="ms-auto">@csrf<button class="btn btn-sm btn-primary"><i class="bi bi-arrow-repeat"></i> Coletar agora</button></form>
                </div>
                <div class="card-body small">
                    <div class="row g-2 mb-2">
                        <div class="col-4"><div class="text-muted">Produtos</div><div class="fw-bold fs-5">{{ $s->products_count }}</div></div>
                        <div class="col-4"><div class="text-muted">Ofertas vivas</div><div class="fw-bold fs-5">{{ $s->live_offers }}</div></div>
                        <div class="col-4"><div class="text-muted">Última coleta</div><div class="fw-bold">{{ $s->last_collect_at?->diffForHumans() ?? '—' }}</div></div>
                    </div>
                    <div class="text-muted">Conexões de clientes: @forelse ($s->connections as $st => $c) {{ $st }}: <strong>{{ $c }}</strong> @empty nenhuma @endforelse</div>
                    @php $skip = app(\App\Services\Catalog\CatalogCollector::class)->skipReason($s->key); @endphp
                    @if ($skip)<div class="alert alert-light border small mt-2 mb-0"><i class="bi bi-pause-circle"></i> {{ $skip }}</div>
                    @elseif ($s->last_collect_error)<div class="alert alert-danger small mt-2 mb-0">{{ $s->last_collect_error }}</div>@endif

                    @if ($s->key === 'ml')
                        @php $mlApi = new \App\Stores\MercadoLivre\MlApi($s); $mc = $mlApi->creds(); @endphp
                        <hr>
                        <div class="d-flex align-items-center mb-2">
                            <span class="fw-semibold">API oficial (aplicação do ML Developers)</span>
                            @if ($mlApi->isConnected())
                                <span class="status ok ms-2">Conectado{{ !empty($mc['api_user']) ? ' · ' . $mc['api_user'] : '' }}</span>
                            @elseif ($mlApi->isConfigured())
                                <span class="status warn ms-2">Falta conectar</span>
                            @else
                                <span class="status idle ms-2">Não configurada</span>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('admin.ml.save') }}" class="row g-2">
                            @csrf
                            <div class="col-md-6"><label class="form-label small mb-0">Client ID</label><input name="api_client_id" class="form-control form-control-sm font-monospace" value="{{ $mc['api_client_id'] ?? '' }}"></div>
                            <div class="col-md-6"><label class="form-label small mb-0">Client Secret</label><input name="api_client_secret" type="password" class="form-control form-control-sm font-monospace" placeholder="{{ !empty($mc['api_client_secret']) ? 'Salvo. Preencha só para trocar.' : '' }}" autocomplete="off"></div>
                            <div class="col-12">
                                <label class="form-label small mb-0">URI de redirect (a mesma cadastrada na aplicação)</label>
                                <input name="api_redirect_uri" class="form-control form-control-sm font-monospace" value="{{ $mc['api_redirect_uri'] ?? '' }}" placeholder="{{ route('admin.ml.callback') }}">
                                <div class="form-text">Em branco = <code>{{ route('admin.ml.callback') }}</code>. O ML exige <strong>https</strong>: se este servidor não tiver, cadastre o endereço do seu domínio e use "Colar URL de retorno" abaixo.</div>
                            </div>
                            <div class="col-md-8"><label class="form-label small mb-0">Categorias (opcional)</label><input name="api_categories" class="form-control form-control-sm font-monospace" value="{{ $mc['api_categories'] ?? '' }}" placeholder="Todas. Ex.: MLB1000,MLB1574,MLB1276"></div>
                            <div class="col-md-4"><label class="form-label small mb-0">Produtos por categoria</label><input name="api_per_category" type="number" min="10" max="50" class="form-control form-control-sm" value="{{ \App\Support\Settings::get('ml.api_per_category', 50) }}"></div>
                            <div class="col-12"><button class="btn btn-sm btn-light border">Salvar aplicação</button></div>
                        </form>
                        @if ($mlApi->isConfigured())
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="POST" action="{{ route('admin.ml.connect') }}">@csrf<button class="btn btn-sm btn-warning"><i class="bi bi-box-arrow-up-right"></i> {{ $mlApi->isConnected() ? 'Reconectar' : 'Conectar com Mercado Livre' }}</button></form>
                                @if ($mlApi->isConnected())
                                    <form method="POST" action="{{ route('admin.ml.test') }}">@csrf<button class="btn btn-sm btn-light border"><i class="bi bi-plug"></i> Testar API</button></form>
                                    <form method="POST" action="{{ route('admin.ml.disconnect') }}" onsubmit="return confirm('Desconectar a API do Mercado Livre?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger">Desconectar</button></form>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('admin.ml.paste') }}" class="input-group input-group-sm mt-2">
                                @csrf
                                <input name="return_url" class="form-control font-monospace" placeholder="Colar URL de retorno (…?code=TG-…) se o redirect não voltou para cá">
                                <button class="btn btn-light border">Concluir conexão</button>
                            </form>
                        @endif
                        <div class="form-text">Com a API conectada, a coleta e a conferência de preço usam a API (sem reCAPTCHA). O link de afiliado continua pelo gerador do painel de afiliados (o ML não tem API pública para isso).</div>
                        <hr>
                        <form method="POST" action="{{ route('admin.health.credentials', $s->key) }}">
                            @csrf
                            <label class="form-label fw-semibold">Cookies da conta ML da plataforma (coleta sem API, opcional)</label>
                            <textarea name="cookies" rows="3" class="form-control font-monospace small" placeholder="{{ !empty(($s->platform_credentials ?? [])['cookies']) ? 'Configurados. Cole de novo para trocar.' : 'Cole o cabeçalho cookie de uma sessão logada no mercadolivre.com.br' }}"></textarea>
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="auto_collect" value="1" id="mlAuto" @checked(\App\Support\Settings::get('ml.auto_collect'))>
                                <label class="form-check-label" for="mlAuto">Coleta automática a cada 30 min</label>
                                <div class="form-text">Desligada por padrão: o ML mostra verificação de segurança (reCAPTCHA) para leitura pelo servidor. Enquanto isso, use a coleta assistida.</div>
                            </div>
                            <div class="form-text">O ML bloqueia acesso anônimo ("tráfego suspeito"). Use uma conta da plataforma, logada pelo navegador. Os clientes usam os próprios cookies só para gerar links.</div>
                            <input type="hidden" name="active" value="1">
                            <button class="btn btn-sm btn-light border mt-2">Salvar</button>
                        </form>
                    @else
                        <div class="text-muted mt-2">Credenciais de coleta em <a href="{{ route('admin.settings.edit') }}">Configurações</a>.</div>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card mb-4">
    <div class="card-header">Histórico de coletas</div>
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>Início</th><th>Loja</th><th>Resultado</th><th class="text-end">Lidos</th><th class="text-end">Ofertas novas</th><th class="text-end">Distribuídas</th><th class="text-end">Duração</th></tr></thead>
        <tbody>
        @forelse ($runs as $r)
            <tr>
                <td class="small text-nowrap">{{ $r->started_at->format('d/m H:i') }}</td>
                <td class="small">{{ $r->store->name }}</td>
                <td class="small"><span class="status {{ ['ok' => 'ok', 'partial' => 'warn', 'running' => 'idle'][$r->status] ?? 'bad' }}">{{ ['ok' => 'OK', 'partial' => 'Parcial', 'running' => 'Rodando', 'error' => 'Erro'][$r->status] ?? $r->status }}</span>@if ($r->error)<div class="text-danger text-break">{{ \Illuminate\Support\Str::limit($r->error, 140) }}</div>@endif</td>
                <td class="text-end">{{ $r->seen }}</td>
                <td class="text-end">{{ $r->new_offers }}</td>
                <td class="text-end">{{ $r->matched }}</td>
                <td class="text-end small text-muted">{{ $r->duration_ms !== null ? number_format($r->duration_ms / 1000, 1, ',', '') . ' s' : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted">Nenhuma coleta ainda.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">Fila</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item d-flex">Jobs na fila<strong class="ms-auto">{{ $queue['jobs'] }}</strong></li>
                <li class="list-group-item d-flex">Jobs com falha<strong class="ms-auto {{ $queue['failed'] ? 'text-danger' : '' }}">{{ $queue['failed'] }}</strong></li>
                <li class="list-group-item d-flex">Ofertas aprovadas aguardando<strong class="ms-auto">{{ $queue['approved'] }}</strong></li>
                <li class="list-group-item d-flex">Ofertas em envio<strong class="ms-auto">{{ $queue['queued'] }}</strong></li>
            </ul>
        </div>
        <div class="card mb-4">
            <div class="card-header">Envios (24h)</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item d-flex">Enviadas<strong class="ms-auto text-success">{{ $dispatch24h['sent'] ?? 0 }}</strong></li>
                <li class="list-group-item d-flex">Falharam<strong class="ms-auto text-danger">{{ $dispatch24h['failed'] ?? 0 }}</strong></li>
            </ul>
        </div>
        <div class="card">
            <div class="card-header">Instâncias WhatsApp</div>
            <ul class="list-group list-group-flush">
                @forelse ($instances as $st => $c)
                    <li class="list-group-item d-flex">{{ \App\Models\WhatsappInstance::STATUS_LABELS[$st] ?? $st }}<strong class="ms-auto">{{ $c }}</strong></li>
                @empty
                    <li class="list-group-item text-muted">Nenhuma.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Erros mais comuns (24h) <span class="fw-normal text-muted">— se o mesmo erro do ML aparecer para muitos clientes, o gerador de links mudou</span></div>
            <table class="table">
                <tbody>
                @forelse ($linkErrors as $e)
                    <tr><td class="small">{{ $e->error }}</td><td class="text-end fw-bold">{{ $e->c }}</td></tr>
                @empty
                    <tr><td class="text-center text-muted">Nenhum erro nas últimas 24h.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
