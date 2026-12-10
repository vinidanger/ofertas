@extends('layouts.admin')
@section('title', 'Faturas')

@section('content')
<div class="filter-pills mb-3">
    @foreach (['' => 'Todas', 'pending' => 'Pendentes', 'overdue' => 'Vencidas', 'paid' => 'Pagas', 'refunded' => 'Estornadas', 'canceled' => 'Canceladas'] as $k => $l)
        <a href="{{ route('admin.invoices.index', array_filter(['status' => $k])) }}" class="{{ (string) $status === (string) $k ? 'active' : '' }}">{{ $l }}</a>
    @endforeach
</div>
<div class="card">
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>#</th><th>Cliente</th><th>Valor</th><th>Forma</th><th>Vencimento</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($invoices as $inv)
            <tr>
                <td>{{ $inv->id }}</td>
                <td><a href="{{ route('admin.accounts.show', $inv->account_id) }}">{{ $inv->account?->name }}</a></td>
                <td>R$ {{ number_format((float) $inv->amount, 2, ',', '.') }}</td>
                <td class="small">{{ $inv->method ?? '—' }}</td>
                <td class="small">{{ $inv->due_date->format('d/m/Y') }}</td>
                <td><span class="status {{ $inv->status === 'paid' ? 'ok' : ($inv->status === 'overdue' ? 'bad' : ($inv->status === 'pending' ? 'warn' : 'idle')) }}">{{ $inv->statusLabel() }}</span>@if ($inv->paid_at)<br><small class="text-muted">{{ $inv->paid_at->format('d/m H:i') }}</small>@endif</td>
                <td class="text-end">
                    @if (in_array($inv->status, ['pending', 'overdue']))
                        <form method="POST" action="{{ route('admin.invoices.paid', $inv) }}" data-confirm="Marcar como paga?">@csrf<button class="btn btn-sm btn-success">Marcar paga</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted">Nenhuma fatura.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
<div class="mt-3">{{ $invoices->links() }}</div>
@endsection
