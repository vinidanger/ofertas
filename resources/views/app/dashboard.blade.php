@extends('layouts.app')
@section('title', 'Início')

@section('content')
@php $pendingSteps = collect($steps)->where('done', false)->count(); @endphp

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Enviadas hoje</div><div class="value">{{ $stats['sent_today'] }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Enviadas no mês</div><div class="value">{{ $stats['sent_month'] }}</div></div></div>
    <div class="col-6 col-lg-3"><a href="{{ route('app.offers.index') }}" class="text-decoration-none text-reset"><div class="card stat"><div class="label">Aguardando aprovação</div><div class="value" style="color:var(--accent)">{{ $stats['pending'] }}</div></div></a></div>
    <div class="col-6 col-lg-3"><a href="{{ route('app.offers.index', ['status' => 'approved']) }}" class="text-decoration-none text-reset"><div class="card stat"><div class="label">Na fila de envio</div><div class="value">{{ $stats['queue'] }}</div></div></a></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        @if ($pendingSteps)
            <div class="card mb-4">
                <div class="card-header">Primeiros passos <span class="text-muted fw-normal">— faltam {{ $pendingSteps }}</span></div>
                <div class="steps">
                    @foreach ($steps as $i => $step)
                        <a href="{{ $step['route'] }}" class="step {{ $step['done'] ? 'done' : '' }}">
                            <span class="dot">{!! $step['done'] ? '<i class="bi bi-check"></i>' : $i + 1 !!}</span>
                            <span class="text">{{ $step['label'] }}</span>
                            @unless ($step['done'])<i class="bi bi-chevron-right ms-auto text-muted"></i>@endunless
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header d-flex">Últimos envios <a href="{{ route('app.reports.index') }}" class="ms-auto small fw-normal">Relatórios</a></div>
            @if ($recentDispatches->isEmpty())
                <div class="empty"><i class="bi bi-send"></i>Nenhum envio ainda.</div>
            @else
                <div class="table-responsive">
                    <table class="table">
                        <tbody>
                        @foreach ($recentDispatches as $d)
                            <tr>
                                <td style="width:60px">@if ($d->product?->image_url)<img src="{{ $d->product->image_url }}" class="offer-thumb" alt="" loading="lazy">@endif</td>
                                <td><div class="offer-title small">{{ $d->product?->title }}</div><small class="text-muted">{{ $d->product?->store?->name }} → {{ $d->group?->name }}</small></td>
                                <td class="text-nowrap small">
                                    <span class="status {{ $d->status === 'sent' ? 'ok' : 'bad' }}">{{ $d->status === 'sent' ? 'Enviada' : 'Falhou' }}</span><br>
                                    <span class="text-muted">{{ $d->sent_at->format('d/m H:i') }}</span>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header">Conexões</div>
            <div class="card-body">
                @forelse ($instances as $i)
                    <div class="d-flex align-items-center mb-2"><i class="bi bi-whatsapp me-2"></i>{{ $i->name }}<span class="ms-auto status {{ $i->status === 'connected' ? 'ok' : 'bad' }}">{{ $i->statusLabel() }}</span></div>
                @empty
                    <div class="d-flex align-items-center mb-2 text-muted"><i class="bi bi-whatsapp me-2"></i>Nenhum WhatsApp<a href="{{ route('app.whatsapp.index') }}" class="ms-auto small">Conectar</a></div>
                @endforelse
                @forelse ($connections as $c)
                    <div class="d-flex align-items-center mb-2"><i class="bi bi-shop me-2"></i>{{ $c->store->name }}<span class="ms-auto status {{ $c->status === 'ok' ? 'ok' : ($c->status === 'pending' ? 'idle' : 'bad') }}">{{ $c->statusLabel() }}</span></div>
                @empty
                    <div class="d-flex align-items-center text-muted"><i class="bi bi-shop me-2"></i>Nenhuma loja<a href="{{ route('app.connections.index') }}" class="ms-auto small">Conectar</a></div>
                @endforelse
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex">Uso do plano <a href="{{ route('app.billing.index') }}" class="ms-auto small fw-normal">{{ $subscription?->plan?->name }}</a></div>
            <div class="card-body">
                @foreach ($usage as $key => $u)
                    @continue(in_array($key, ['members']))
                    <div class="mb-3">
                        <div class="d-flex small mb-1"><span>{{ $u['label'] }}</span><span class="ms-auto text-muted">{{ $u['used'] }} / {{ $u['limit'] ?? '∞' }}</span></div>
                        <div class="usage-bar"><div style="width: {{ $u['limit'] ? min(100, round($u['used'] / max(1, $u['limit']) * 100)) : ($u['used'] ? 8 : 0) }}%"></div></div>
                    </div>
                @endforeach
            </div>
        </div>

        @if ($logs->isNotEmpty())
            <div class="card">
                <div class="card-header d-flex">Avisos recentes <a href="{{ route('app.history.index', ['aba' => 'avisos']) }}" class="ms-auto small fw-normal">Ver todos</a></div>
                <ul class="list-group list-group-flush">
                    @foreach ($logs as $log)
                        <li class="list-group-item small"><span class="status {{ $log->level === 'error' ? 'bad' : 'warn' }}"></span> {{ $log->message }}<br><span class="text-muted">{{ $log->created_at->format('d/m H:i') }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
@endsection
