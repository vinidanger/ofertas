@extends('layouts.admin')
@section('title', 'Visão geral')

@section('content')
@php $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">MRR (receita recorrente)</div><div class="value">{{ $money($mrr) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Recebido no mês</div><div class="value">{{ $money($revenueMonth) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Clientes</div><div class="value">{{ $accountsTotal }}</div><div class="small text-muted">+{{ $newThisMonth }} no mês · {{ $canceledThisMonth }} cancelaram</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Envios hoje</div><div class="value">{{ $sendsToday }}</div><div class="small {{ $failsToday ? 'text-danger' : 'text-muted' }}">{{ $failsToday }} falhas</div></div></div>
</div>

@if ($alerts)
    <div class="card mb-4 border-danger-subtle">
        <div class="card-header d-flex">Alertas recentes <a href="{{ route('admin.system.index') }}" class="ms-auto small fw-normal">Sistema</a></div>
        <ul class="list-group list-group-flush small">
            @foreach ($alerts as $a)
                <li class="list-group-item d-flex gap-2"><span class="status {{ $a['level'] === 'danger' ? 'bad' : 'warn' }}"></span><div><strong>{{ $a['title'] }}</strong> — {{ $a['message'] }}</div><span class="ms-auto text-muted text-nowrap">{{ \Carbon\Carbon::parse($a['at'])->diffForHumans() }}</span></li>
            @endforeach
        </ul>
    </div>
@endif
<div class="alert alert-light border d-flex align-items-center gap-2 small">
    <i class="bi bi-plug"></i> {{ $errors24h }} erro(s) de integração nas últimas 24h.
    <a href="{{ route('admin.logs.index', ['status' => 'error']) }}" class="ms-auto">Ver logs</a>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">Assinaturas por status</div>
            <ul class="list-group list-group-flush">
                @foreach (['active' => 'Ativas', 'trial' => 'Em teste', 'past_due' => 'Pagamento pendente', 'suspended' => 'Suspensas', 'canceled' => 'Canceladas', 'lifetime' => 'Vitalícias'] as $k => $label)
                    <a href="{{ route('admin.accounts.index', ['status' => $k]) }}" class="list-group-item list-group-item-action d-flex">{{ $label }}<strong class="ms-auto">{{ $byStatus[$k] ?? 0 }}</strong></a>
                @endforeach
            </ul>
        </div>
        <div class="card">
            <div class="card-header d-flex">Coletas <a href="{{ route('admin.health.index') }}" class="ms-auto small fw-normal">Saúde</a></div>
            <ul class="list-group list-group-flush">
                @foreach ($stores as $s)
                    <li class="list-group-item">
                        <div class="d-flex"><strong>{{ $s->name }}</strong><span class="ms-auto">@include('partials.collect-status', ['store' => $s])</span></div>
                        <small class="text-muted">{{ $s->last_collect_at?->diffForHumans() ?? '—' }}</small>
                        @if ($s->last_collect_error && $s->last_collect_status !== 'skipped' && !app(\App\Services\Catalog\CatalogCollector::class)->skipReason($s->key))<div class="small text-danger">{{ \Illuminate\Support\Str::limit($s->last_collect_error, 120) }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header d-flex">Novos clientes <a href="{{ route('admin.accounts.index') }}" class="ms-auto small fw-normal">Todos</a></div>
            <div class="table-responsive">
            <table class="table">
                <tbody>
                @forelse ($recentAccounts as $a)
                    <tr>
                        <td><a href="{{ route('admin.accounts.show', $a) }}" class="fw-semibold">{{ $a->name }}</a><br><small class="text-muted">{{ $a->owner?->email }}</small></td>
                        <td>{{ $a->subscription?->plan?->name }}</td>
                        <td><span class="small">{{ $a->subscription?->statusLabel() }}</span></td>
                        <td class="small text-muted text-nowrap">{{ $a->created_at->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td class="text-muted text-center">Nenhum cliente ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
        <div class="card">
            <div class="card-header">Faturas vencidas</div>
            <table class="table">
                <tbody>
                @forelse ($overdue as $inv)
                    <tr>
                        <td><a href="{{ route('admin.accounts.show', $inv->account_id) }}">{{ $inv->account?->name }}</a></td>
                        <td>{{ $money($inv->amount) }}</td>
                        <td class="small text-muted">venceu {{ $inv->due_date->format('d/m') }}</td>
                    </tr>
                @empty
                    <tr><td class="text-muted text-center">Nenhuma fatura vencida.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
