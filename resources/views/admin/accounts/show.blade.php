@extends('layouts.admin')
@section('title', $account->name)
@section('actions')
    <form method="POST" action="{{ route('admin.accounts.impersonate', $account) }}">@csrf<button class="btn btn-sm btn-dark"><i class="bi bi-incognito"></i> Entrar na conta</button></form>
@endsection

@section('content')
@php $sub = $account->subscription; $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">Dono</div>
            <div class="card-body small">
                <div class="fw-semibold">{{ $account->owner?->name }}</div>
                <div>{{ $account->owner?->email }}</div>
                <div>{{ $account->owner?->phone }}</div>
                <div class="text-muted mt-2">Criada em {{ $account->created_at->format('d/m/Y H:i') }} · último login {{ $account->owner?->last_login_at?->format('d/m H:i') ?? '—' }}</div>
                <div class="text-muted">Enviadas no mês: {{ $sentMonth }}</div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Assinatura</div>
            <div class="card-body">
                <div class="d-flex align-items-baseline gap-2 mb-1"><span class="fw-bold fs-5">{{ $sub?->plan?->name }}</span><span class="status {{ $sub?->isUsable() ? 'ok' : 'bad' }}">{{ $sub?->statusLabel() }}</span></div>
                @if ($sub && !$sub->is_lifetime)
                    <div class="small text-muted">{{ $money($sub->nextAmount()) }}/mês · vence {{ $sub->current_period_end?->format('d/m/Y') ?? '—' }} · {{ $sub->payment_method ?? 'sem forma de pagamento' }}</div>
                @endif

                <form method="POST" action="{{ route('admin.accounts.plan', $account) }}" class="mt-3">
                    @csrf
                    <label class="form-label small">Trocar plano (sem cobrar)</label>
                    <select name="plan_id" class="form-select form-select-sm mb-2">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($sub?->plan_id === $p->id)>{{ $p->name }}{{ $p->is_public ? '' : ' (privado)' }}</option>@endforeach</select>
                    <div class="input-group input-group-sm mb-2">
                        <select name="status" class="form-select"><option value="">manter status</option>@foreach (\App\Models\Subscription::STATUS_LABELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <button class="btn btn-light border">Aplicar</button>
                    </div>
                </form>

                <form method="POST" action="{{ route('admin.accounts.days', $account) }}">
                    @csrf
                    <label class="form-label small">Dar dias extras</label>
                    <div class="input-group input-group-sm mb-3"><input type="number" name="days" min="1" value="30" class="form-control"><button class="btn btn-light border">Adicionar</button></div>
                </form>

                @if ($sub?->is_lifetime)
                    <form method="POST" action="{{ route('admin.accounts.lifetime', $account) }}" data-confirm="Remover o vitalício? A conta passa a precisar pagar.">
                        @csrf <input type="hidden" name="plan_id" value="{{ $sub->plan_id }}"><input type="hidden" name="revoke" value="1">
                        <button class="btn btn-sm btn-outline-danger w-100">Remover vitalício</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.accounts.lifetime', $account) }}" data-confirm="Conceder plano vitalício (sem cobrança)?">
                        @csrf
                        <label class="form-label small">Conceder vitalício</label>
                        <div class="input-group input-group-sm"><select name="plan_id" class="form-select">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($p->slug === 'vitalicio')>{{ $p->name }}</option>@endforeach</select><button class="btn btn-primary">Conceder</button></div>
                    </form>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">Status da conta</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.accounts.status', $account) }}" class="d-flex gap-2">
                    @csrf
                    <select name="status" class="form-select form-select-sm">@foreach (['active' => 'Ativa', 'suspended' => 'Suspensa', 'canceled' => 'Encerrada'] as $k => $l)<option value="{{ $k }}" @selected($account->status === $k)>{{ $l }}</option>@endforeach</select>
                    <button class="btn btn-sm btn-light border">Salvar</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header">Uso do plano</div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ($usage as $u)
                        <div class="col-6 col-md-4"><div class="small text-muted">{{ $u['label'] }}</div><div class="fw-bold">{{ $u['used'] }} / {{ $u['limit'] ?? '∞' }}</div></div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Conexões</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($connections as $c)
                            <li class="list-group-item"><div class="d-flex">{{ $c->store->name }}<span class="ms-auto status {{ $c->status === 'ok' ? 'ok' : 'bad' }}">{{ $c->statusLabel() }}</span></div>@if ($c->last_error)<div class="text-danger">{{ \Illuminate\Support\Str::limit($c->last_error, 140) }}</div>@endif</li>
                        @endforeach
                        @foreach ($instances as $i)
                            <li class="list-group-item d-flex"><i class="bi bi-whatsapp me-1"></i>{{ $i->name }} {{ $i->phone }}<span class="ms-auto status {{ $i->status === 'connected' ? 'ok' : 'bad' }}">{{ $i->statusLabel() }}</span></li>
                        @endforeach
                        @if ($connections->isEmpty() && $instances->isEmpty())<li class="list-group-item text-muted">Nada conectado.</li>@endif
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Grupos ({{ $groups->count() }})</div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($groups as $g)
                            <li class="list-group-item d-flex">{{ $g->name }}<span class="ms-auto text-muted">{{ $g->active ? ($g->paused_by_plan ? 'pausado (plano)' : 'ativo') : 'inativo' }}</span></li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum grupo.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Faturas</div>
            <div class="table-responsive">
            <table class="table">
                <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td class="small">#{{ $inv->id }} · {{ $inv->due_date->format('d/m/Y') }}</td>
                        <td>{{ $money($inv->amount) }}</td>
                        <td class="small">{{ $inv->statusLabel() }} {{ $inv->method ? "({$inv->method})" : '' }}</td>
                        <td class="text-end text-nowrap">
                            @if (in_array($inv->status, ['pending', 'overdue']))
                                <form method="POST" action="{{ route('admin.invoices.paid', $inv) }}" class="d-inline" data-confirm="Marcar como paga e liberar 1 mês?">@csrf<button class="btn btn-sm btn-success">Marcar paga</button></form>
                                <form method="POST" action="{{ route('admin.invoices.cancel', $inv) }}" class="d-inline">@csrf<button class="btn btn-sm btn-light border">Cancelar</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="text-muted text-center">Sem faturas.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex">Avisos e erros da conta <a href="{{ route('admin.logs.index', ['account' => $account->id]) }}" class="ms-auto small fw-normal">Logs de integração desta conta</a></div>
            <ul class="list-group list-group-flush small">
                @forelse ($logs as $log)
                    <li class="list-group-item"><span class="text-muted">{{ $log->created_at->format('d/m H:i') }}</span> · <span class="status {{ $log->level === 'error' ? 'bad' : ($log->level === 'warning' ? 'warn' : 'idle') }}"></span> {{ $log->message }}</li>
                @empty
                    <li class="list-group-item text-muted">Nenhum registro.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
