@extends('layouts.admin')
@section('title', 'Cupons')
@section('actions')
    <a href="{{ route('admin.coupons.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo cupom</a>
@endsection

@section('content')
<div class="card">
    <table class="table">
        <thead><tr><th>Código</th><th>Desconto</th><th>Duração</th><th>Usos</th><th>Expira</th><th></th></tr></thead>
        <tbody>
        @forelse ($coupons as $c)
            <tr class="{{ $c->isValid() ? '' : 'opacity-50' }}">
                <td class="font-monospace fw-bold">{{ $c->code }}</td>
                <td>{{ $c->label() }}</td>
                <td>{{ $c->duration_months ? "{$c->duration_months} mês(es)" : 'para sempre' }}</td>
                <td>{{ $c->used }} / {{ $c->max_uses ?? '∞' }}</td>
                <td class="small">{{ $c->expires_at?->format('d/m/Y') ?? '—' }}</td>
                <td class="text-end"><a href="{{ route('admin.coupons.edit', $c) }}" class="btn btn-sm btn-light border"><i class="bi bi-pencil"></i></a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted">Nenhum cupom.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
