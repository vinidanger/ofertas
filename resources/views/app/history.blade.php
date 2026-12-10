@extends('layouts.app')
@section('title', 'Histórico')

@section('content')
@php
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $tone = fn ($s) => $s === 'success' || $s === 'sent' ? 'ok' : 'bad';
@endphp
<ul class="nav nav-underline mb-4">
    @foreach ($tabs as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('app.history.index', ['aba' => $key]) }}" style="{{ $tab === $key ? 'color:var(--accent-dark);border-color:var(--accent)' : 'color:var(--muted)' }}">{{ $label }}</a></li>
    @endforeach
</ul>

@if ($tab === 'envios')
    <form class="d-flex flex-wrap gap-2 mb-3" method="GET">
        <input type="hidden" name="aba" value="envios">
        <select name="status" class="form-select form-select-sm" style="width:auto"><option value="">Todos</option><option value="sent" @selected(request('status') === 'sent')>Enviadas</option><option value="failed" @selected(request('status') === 'failed')>Falharam</option></select>
        <select name="grupo" class="form-select form-select-sm" style="width:auto"><option value="">Todos os grupos</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(request('grupo') == $g->id)>{{ $g->name }}</option>@endforeach</select>
        <input type="date" name="de" value="{{ request('de') }}" class="form-control form-control-sm" style="width:auto">
        <input type="date" name="ate" value="{{ request('ate') }}" class="form-control form-control-sm" style="width:auto">
        <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="width:200px" placeholder="Produto">
        <button class="btn btn-sm btn-light border">Filtrar</button>
        <a href="{{ route('app.reports.export', array_filter(['type' => 'envios', 'de' => request('de'), 'ate' => request('ate')])) }}" class="btn btn-sm btn-light border ms-auto"><i class="bi bi-download"></i> CSV</a>
    </form>
    <div class="card">
        @if ($rows->isEmpty())
            <div class="empty"><i class="bi bi-send"></i>Nenhum envio encontrado.</div>
        @else
        <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Quando</th><th></th><th>Produto</th><th>Grupo</th><th>Preço</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $d)
                <tr>
                    <td class="small text-nowrap">{{ $d->sent_at->format('d/m/Y') }}<br><span class="text-muted">{{ $d->sent_at->format('H:i:s') }}</span></td>
                    <td style="width:56px">@if ($d->product?->image_url)<img src="{{ $d->product->image_url }}" class="offer-thumb" style="width:42px;height:42px" alt="" loading="lazy">@endif</td>
                    <td style="min-width:220px"><div class="offer-title small">{{ $d->product?->title }}</div><small class="text-muted">{{ $d->product?->store?->name }}</small></td>
                    <td class="small">{{ $d->group?->name }}</td>
                    <td class="small text-nowrap">{{ $d->offer ? $money($d->offer->price) : '—' }}</td>
                    <td class="small"><span class="status {{ $tone($d->status) }}">{{ $d->status === 'sent' ? 'Enviada' : 'Falhou' }}</span>@if ($d->error)<div class="text-danger small text-break" style="max-width:260px">{{ \Illuminate\Support\Str::limit($d->error, 120) }}</div>@endif</td>
                    <td class="text-end">@if ($d->offer)<a href="{{ route('app.offers.show', $d->account_offer_id) }}" class="btn btn-sm btn-light border">Detalhes</a>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>

@elseif ($tab === 'integracoes')
    <p class="text-muted small">Cada conversa do sistema com o WhatsApp, a Shopee e o Mercado Livre em nome da sua conta. Útil para entender por que algo falhou.</p>
    <form class="d-flex flex-wrap gap-2 mb-3" method="GET">
        <input type="hidden" name="aba" value="integracoes">
        <select name="servico" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()"><option value="">Todos os serviços</option>@foreach (\App\Models\IntegrationLog::SERVICES as $k => $l)@continue($k === 'mercadopago')<option value="{{ $k }}" @selected(request('servico') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="status" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()"><option value="">Sucesso e erro</option><option value="error" @selected(request('status') === 'error')>Só erros</option><option value="success" @selected(request('status') === 'success')>Só sucesso</option></select>
    </form>
    <div class="card">
        @if ($rows->isEmpty())
            <div class="empty"><i class="bi bi-plug"></i>Nenhuma chamada registrada.</div>
        @else
        <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Quando</th><th>Serviço</th><th>Ação</th><th>Resultado</th><th>Tempo</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $log)
                <tr>
                    <td class="small text-nowrap">{{ $log->created_at->format('d/m H:i:s') }}</td>
                    <td class="small">{{ $log->serviceLabel() }}</td>
                    <td class="small">{{ $log->actionLabel() }}</td>
                    <td class="small"><span class="status {{ $tone($log->status) }}">{{ $log->status === 'success' ? 'OK' : 'Erro' }}{{ $log->http_status ? " ({$log->http_status})" : '' }}</span>@if ($log->error)<div class="text-danger text-break" style="max-width:380px">{{ \Illuminate\Support\Str::limit($log->error, 140) }}</div>@endif</td>
                    <td class="small text-muted">{{ $log->duration_ms !== null ? $log->duration_ms . ' ms' : '' }}</td>
                    <td class="text-end"><button class="btn btn-sm btn-light border" data-log-url="{{ route('app.history.integration', $log) }}"><i class="bi bi-search"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
    @include('partials.integration-log-modal')

@elseif ($tab === 'atividade')
    <p class="text-muted small">Quem fez o quê no painel desta conta.</p>
    <div class="card">
        @if ($rows->isEmpty())
            <div class="empty"><i class="bi bi-person-lines-fill"></i>Nenhuma atividade registrada.</div>
        @else
        <table class="table">
            <tbody>
            @foreach ($rows as $log)
                <tr>
                    <td class="small text-nowrap text-muted" style="width:150px">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                    <td class="small" style="width:180px"><i class="bi bi-person"></i> {{ $log->user?->name ?? 'Sistema' }}</td>
                    <td class="small">{{ $log->message }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>

@else
    <form class="d-flex gap-2 mb-3" method="GET">
        <input type="hidden" name="aba" value="avisos">
        <select name="nivel" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()"><option value="">Todos</option><option value="error" @selected(request('nivel') === 'error')>Erros</option><option value="warning" @selected(request('nivel') === 'warning')>Atenção</option><option value="info" @selected(request('nivel') === 'info')>Informativos</option></select>
    </form>
    <div class="card">
        @if ($rows->isEmpty())
            <div class="empty"><i class="bi bi-journal-check"></i>Nenhum aviso. Tudo certo por aqui.</div>
        @else
        <table class="table">
            <tbody>
            @foreach ($rows as $log)
                <tr>
                    <td style="width:150px" class="small text-muted text-nowrap">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                    <td style="width:110px"><span class="status {{ ['error' => 'bad', 'warning' => 'warn'][$log->level] ?? 'idle' }}">{{ ['error' => 'Erro', 'warning' => 'Atenção'][$log->level] ?? 'Info' }}</span></td>
                    <td class="small">{{ $log->message }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
@endif
<div class="mt-3">{{ $rows->links() }}</div>
@endsection
