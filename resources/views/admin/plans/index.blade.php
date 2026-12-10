@extends('layouts.admin')
@section('title', 'Planos')
@section('actions')
    <a href="{{ route('admin.plans.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo plano</a>
@endsection

@section('content')
<div class="card">
    <div class="table-responsive">
    <table class="table">
        <thead><tr><th>Plano</th><th>Preço</th><th>Grupos</th><th>Envios/dia</th><th>Automático</th><th>Visível</th><th>Assinantes</th><th></th></tr></thead>
        <tbody>
        @foreach ($plans as $p)
            <tr class="{{ $p->is_active ? '' : 'opacity-50' }}">
                <td><strong>{{ $p->name }}</strong><br><small class="text-muted">{{ $p->slug }}</small></td>
                <td>R$ {{ number_format((float) $p->price_monthly, 2, ',', '.') }}</td>
                <td>{{ $p->limit('groups') ?? '∞' }}</td>
                <td>{{ $p->limit('sends_per_day') ?? '∞' }}</td>
                <td>{!! $p->feature('auto_approve') ? '<i class="bi bi-check-lg text-success"></i>' : '—' !!}</td>
                <td>{{ $p->is_public ? 'Público' : 'Privado' }}</td>
                <td>{{ $counts[$p->id] ?? 0 }}</td>
                <td class="text-end"><a href="{{ route('admin.plans.edit', $p) }}" class="btn btn-sm btn-light border"><i class="bi bi-pencil"></i></a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
<p class="small text-muted mt-2">Planos "privados" não aparecem na página de preços — use para vitalício, parcerias e cortesias.</p>
@endsection
