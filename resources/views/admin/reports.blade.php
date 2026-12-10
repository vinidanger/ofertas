@extends('layouts.admin')
@section('title', 'Relatórios')
@section('actions')
    <a href="{{ route('admin.reports.export', 'clientes') }}" class="btn btn-sm btn-light border"><i class="bi bi-download"></i> Clientes (CSV)</a>
    <a href="{{ route('admin.reports.export', 'faturas') }}" class="btn btn-sm btn-light border"><i class="bi bi-download"></i> Faturas (CSV)</a>
@endsection

@section('content')
@php $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); $last = end($months); @endphp
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Receita no mês</div><div class="value">{{ $money($last['revenue']) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Receita 12 meses</div><div class="value">{{ $money(array_sum(array_column($months, 'revenue'))) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Conversão de teste em pagante</div><div class="value">{{ $trialConversion !== null ? $trialConversion . '%' : '—' }}</div><div class="small text-muted">contas de 7 a 90 dias</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Envios no mês</div><div class="value">{{ number_format($last['sends'], 0, ',', '.') }}</div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Receita e clientes por mês</div>
            <div class="card-body"><div style="height:280px"><canvas id="monthsChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">Assinaturas ativas por plano</div>
            <table class="table">
                <tbody>
                @forelse ($plans as $p)
                    <tr><td>{{ $p->name }}</td><td class="small text-muted">{{ $p->is_lifetime ? 'vitalícia' : (\App\Models\Subscription::STATUS_LABELS[$p->status] ?? $p->status) }}</td><td class="text-end fw-bold">{{ $p->c }}</td></tr>
                @empty
                    <tr><td class="text-muted text-center">Sem assinaturas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">Envios da plataforma (30 dias)</div>
    <div class="card-body"><div style="height:220px"><canvas id="sendsChart"></canvas></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Integrações (7 dias)</div>
            <table class="table">
                <thead><tr><th>Serviço</th><th class="text-end">Sucesso</th><th class="text-end">Erro</th><th class="text-end">Taxa de erro</th><th class="text-end">Tempo médio</th></tr></thead>
                <tbody>
                @forelse ($services as $s)
                    @php $total = $s->ok + $s->err; $rate = $total ? round($s->err / $total * 100, 1) : 0; @endphp
                    <tr>
                        <td><a href="{{ route('admin.logs.index', ['service' => $s->service]) }}">{{ \App\Models\IntegrationLog::SERVICES[$s->service] ?? $s->service }}</a></td>
                        <td class="text-end">{{ (int) $s->ok }}</td>
                        <td class="text-end {{ $s->err ? 'text-danger' : '' }}">{{ (int) $s->err }}</td>
                        <td class="text-end {{ $rate >= 20 ? 'text-danger fw-bold' : '' }}">{{ $rate }}%</td>
                        <td class="text-end small">{{ $s->ms ? number_format($s->ms, 0, ',', '.') . ' ms' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted">Sem chamadas registradas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Clientes que mais enviam (30 dias)</div>
            <table class="table">
                <thead><tr><th>Conta</th><th class="text-end">Envios</th><th class="text-end">Cliques</th></tr></thead>
                <tbody>
                @forelse ($topAccounts as $row)
                    <tr><td>@if ($row['account'])<a href="{{ route('admin.accounts.show', $row['account']) }}">{{ $row['account']->name }}</a>@endif</td><td class="text-end">{{ $row['sends'] }}</td><td class="text-end">{{ $row['clicks'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted">Sem envios.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const accent = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim() || '#e8590c';
const months = @json(array_values($months));
const series = @json($series);
new Chart(document.getElementById('monthsChart'), {
    data: {
        labels: months.map(m => m.label),
        datasets: [
            {type: 'bar', label: 'Receita (R$)', data: months.map(m => m.revenue), backgroundColor: accent, borderRadius: 3, yAxisID: 'y'},
            {type: 'line', label: 'Novos clientes', data: months.map(m => m.new_accounts), borderColor: '#1f6feb', tension: .3, yAxisID: 'y1'},
            {type: 'line', label: 'Cancelamentos', data: months.map(m => m.canceled), borderColor: '#c92a2a', tension: .3, yAxisID: 'y1'},
        ],
    },
    options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}},
        scales: {y: {beginAtZero: true, position: 'left'}, y1: {beginAtZero: true, position: 'right', grid: {drawOnChartArea: false}, ticks: {precision: 0}}, x: {grid: {display: false}}}},
});
new Chart(document.getElementById('sendsChart'), {
    type: 'bar',
    data: {
        labels: Object.keys(series).map(d => d.slice(8, 10) + '/' + d.slice(5, 7)),
        datasets: [
            {label: 'Enviadas', data: Object.values(series).map(d => d.sent), backgroundColor: accent, borderRadius: 3},
            {label: 'Falhas', data: Object.values(series).map(d => d.failed), backgroundColor: '#f1a7a7', borderRadius: 3},
        ],
    },
    options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}}, scales: {x: {stacked: true, grid: {display: false}}, y: {stacked: true, beginAtZero: true, ticks: {precision: 0}}}},
});
</script>
@endpush
