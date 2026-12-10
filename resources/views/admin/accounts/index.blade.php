@extends('layouts.admin')
@section('title', 'Clientes')

@section('content')
<div class="d-flex flex-wrap gap-3 align-items-center mb-3">
    <div class="filter-pills">
        @foreach (['' => 'Todos', 'active' => 'Ativos', 'trial' => 'Em teste', 'past_due' => 'Pendentes', 'suspended' => 'Suspensos', 'canceled' => 'Cancelados', 'lifetime' => 'Vitalícios'] as $k => $label)
            <a href="{{ route('admin.accounts.index', array_filter(['status' => $k, 'q' => request('q')])) }}" class="{{ (string) $status === (string) $k ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <form class="ms-auto" method="GET">
        <input type="hidden" name="status" value="{{ $status }}">
        <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Nome, e-mail ou celular">
    </form>
</div>
<div class="card">
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>Conta</th><th>Plano</th><th>Assinatura</th><th>Vence</th><th>Criada</th></tr></thead>
        <tbody>
        @forelse ($accounts as $a)
            @php $s = $a->subscription; @endphp
            <tr>
                <td><a href="{{ route('admin.accounts.show', $a) }}" class="fw-semibold">{{ $a->name }}</a> @if ($a->status !== 'active')<span class="badge bg-secondary">{{ $a->status }}</span>@endif<br><small class="text-muted">{{ $a->owner?->email }} · {{ $a->owner?->phone }}</small></td>
                <td>{{ $s?->plan?->name }}</td>
                <td><span class="status {{ $s?->is_lifetime || $s?->status === 'active' ? 'ok' : (in_array($s?->status, ['trial']) ? 'warn' : 'bad') }}">{{ $s?->statusLabel() }}</span></td>
                <td class="small">{{ $s?->is_lifetime ? '—' : ($s?->current_period_end?->format('d/m/Y') ?? '—') }}</td>
                <td class="small text-muted">{{ $a->created_at->format('d/m/Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted">Nenhum cliente.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
<div class="mt-3">{{ $accounts->links() }}</div>
@endsection
