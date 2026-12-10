@extends('layouts.admin')
@section('title', 'Logs de integração')

@section('content')
<div class="row g-3 mb-3">
    @foreach (\App\Models\IntegrationLog::SERVICES as $key => $label)
        @php $s = $last24[$key] ?? null; $ok = (int) ($s->ok ?? 0); $err = (int) ($s->err ?? 0); @endphp
        <div class="col-6 col-lg-3">
            <a href="{{ route('admin.logs.index', ['service' => $key]) }}" class="text-decoration-none text-reset">
                <div class="card stat">
                    <div class="label">{{ $label }} · 24h</div>
                    <div class="d-flex gap-3 align-items-baseline"><span class="value">{{ $ok + $err }}</span><span class="small {{ $err ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $err }} erro(s)</span></div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<form class="card card-body mb-3" method="GET">
    <div class="row g-2">
        <div class="col-6 col-md-2"><select name="service" class="form-select form-select-sm"><option value="">Serviço</option>@foreach (\App\Models\IntegrationLog::SERVICES as $k => $l)<option value="{{ $k }}" @selected(request('service') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select name="status" class="form-select form-select-sm"><option value="">Status</option><option value="error" @selected(request('status') === 'error')>Erro</option><option value="success" @selected(request('status') === 'success')>Sucesso</option></select></div>
        <div class="col-6 col-md-2"><select name="action" class="form-select form-select-sm"><option value="">Ação</option>@foreach ($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ \App\Models\IntegrationLog::ACTIONS[$a] ?? $a }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><input type="date" name="de" value="{{ request('de') }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><input type="date" name="ate" value="{{ request('ate') }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Texto do erro"></div>
    </div>
    @if (request('account'))<input type="hidden" name="account" value="{{ request('account') }}">@endif
    <div class="d-flex gap-2 mt-2 align-items-center">
        <button class="btn btn-sm btn-primary">Filtrar</button>
        <a href="{{ route('admin.logs.index') }}" class="btn btn-sm btn-light border">Limpar</a>
        @if ($account)<span class="small">Conta: <strong>{{ $account->name }}</strong></span>@endif
    </div>
</form>

<div class="card">
    @if ($logs->isEmpty())
        <div class="empty"><i class="bi bi-plug"></i>Nenhum registro.</div>
    @else
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>Quando</th><th>Conta</th><th>Serviço</th><th>Ação</th><th>Resultado</th><th>Tempo</th><th></th></tr></thead>
        <tbody>
        @foreach ($logs as $log)
            <tr>
                <td class="small text-nowrap">{{ $log->created_at->format('d/m H:i:s') }}</td>
                <td class="small">@if ($log->account)<a href="{{ route('admin.logs.index', ['account' => $log->account_id]) }}">{{ \Illuminate\Support\Str::limit($log->account->name, 24) }}</a>@else<span class="text-muted">plataforma</span>@endif</td>
                <td class="small">{{ $log->serviceLabel() }}@if ($log->direction === 'in') <span class="badge bg-light text-dark border">recebido</span>@endif</td>
                <td class="small">{{ $log->actionLabel() }}</td>
                <td class="small"><span class="status {{ $log->status === 'success' ? 'ok' : 'bad' }}">{{ $log->status === 'success' ? 'OK' : 'Erro' }}{{ $log->http_status ? " ({$log->http_status})" : '' }}</span>@if ($log->error)<div class="text-danger text-break" style="max-width:420px">{{ \Illuminate\Support\Str::limit($log->error, 150) }}</div>@endif</td>
                <td class="small text-muted text-nowrap">{{ $log->duration_ms !== null ? number_format($log->duration_ms, 0, ',', '.') . ' ms' : '' }}</td>
                <td class="text-end"><button class="btn btn-sm btn-light border" data-log-url="{{ route('admin.logs.show', $log) }}"><i class="bi bi-search"></i></button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
<div class="mt-3">{{ $logs->links() }}</div>
<p class="small text-muted">Guardamos sucessos por 30 dias e erros por 90 dias. Tokens, senhas e cookies são mascarados antes de gravar.</p>
@include('partials.integration-log-modal')
@endsection
