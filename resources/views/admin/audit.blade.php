@extends('layouts.admin')
@section('title', 'Auditoria')

@section('content')
<div class="card">
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Conta</th><th>Detalhes</th></tr></thead>
        <tbody>
        @forelse ($logs as $log)
            <tr>
                <td class="small text-nowrap">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                <td class="small">{{ $log->admin?->name }}</td>
                <td class="small font-monospace">{{ $log->action }}</td>
                <td class="small">@if ($log->account)<a href="{{ route('admin.accounts.show', $log->account_id) }}">{{ $log->account->name }}</a>@endif</td>
                <td class="small text-muted font-monospace">{{ $log->payload ? json_encode($log->payload, JSON_UNESCAPED_UNICODE) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted">Sem registros.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
<div class="mt-3">{{ $logs->links() }}</div>
@endsection
