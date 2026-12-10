@extends('layouts.app')
@section('title', 'Relatórios')

@section('actions')
    <div class="dropdown">
        <button class="btn btn-light border btn-sm dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-download"></i> Exportar CSV</button>
        <ul class="dropdown-menu dropdown-menu-end">
            @foreach (['envios' => 'Envios', 'cliques' => 'Cliques', 'vendas' => 'Vendas e comissões'] as $type => $label)
                <li><a class="dropdown-item" href="{{ route('app.reports.export', array_merge(['type' => $type], request()->only('dias', 'de', 'ate'))) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    </div>
@endsection

@section('content')
@php
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp

<div class="d-flex flex-wrap gap-2 align-items-center mb-4">
    <div class="filter-pills">
        @foreach ([1 => 'Hoje', 7 => '7 dias', 30 => '30 dias', 90 => '90 dias'] as $d => $label)
            <a href="{{ route('app.reports.index', ['dias' => $d]) }}" class="{{ $days === $d ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <form class="d-flex gap-1 align-items-center ms-lg-2" method="GET">
        <input type="date" name="de" value="{{ request('de', $report->from->toDateString()) }}" class="form-control form-control-sm">
        <span class="text-muted small">até</span>
        <input type="date" name="ate" value="{{ request('ate', $report->to->toDateString()) }}" class="form-control form-control-sm">
        <button class="btn btn-sm btn-light border">Ver</button>
    </form>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Ofertas enviadas</div><div class="value">{{ $num($summary['sent']) }}</div><div class="small text-muted">{{ $summary['success_rate'] !== null ? $summary['success_rate'] . '% de sucesso' : 'sem envios' }} · {{ $summary['failed'] }} falhas</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Cliques</div><div class="value">{{ $tracking ? $num($summary['clicks']) : '—' }}</div><div class="small text-muted">@if ($tracking){{ $num($summary['unique_clicks']) }} pessoas · {{ $summary['clicks_per_send'] ?? 0 }} por oferta @else<a href="{{ route('app.groups.index') }}">ative "contar cliques" no grupo</a>@endif</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Vendas (Shopee)</div><div class="value">{{ $hasReports ? $num($summary['sales']) : '—' }}</div><div class="small text-muted">{{ $hasReports ? $money($summary['revenue']) . ' em pedidos' : 'disponível no plano Pro' }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="card stat"><div class="label">Comissão (Shopee)</div><div class="value" style="color:var(--ok)">{{ $hasReports ? $money($summary['commission']) : '—' }}</div><div class="small text-muted">desconto médio enviado: {{ $summary['avg_discount'] }}%</div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex align-items-center">Dia a dia <span class="ms-auto small fw-normal text-muted">{{ $report->from->format('d/m/Y') }} – {{ $report->to->format('d/m/Y') }}</span></div>
    <div class="card-body"><div style="height:260px"><canvas id="dailyChart"></canvas></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Por grupo</div>
            <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Grupo</th><th class="text-end">Enviadas</th><th class="text-end">Falhas</th><th class="text-end">Cliques</th><th class="text-end">Vendas</th><th class="text-end">Comissão</th></tr></thead>
                <tbody>
                @forelse ($byGroup as $row)
                    <tr>
                        <td>{{ $row['group']->name }}@unless ($row['group']->track_clicks)<i class="bi bi-eye-slash text-muted ms-1" title="Não conta cliques"></i>@endunless</td>
                        <td class="text-end">{{ $row['sent'] }}</td>
                        <td class="text-end {{ $row['failed'] ? 'text-danger' : 'text-muted' }}">{{ $row['failed'] }}</td>
                        <td class="text-end">{{ $row['group']->track_clicks ? $row['clicks'] : '—' }}</td>
                        <td class="text-end">{{ $hasReports ? $row['sales'] : '—' }}</td>
                        <td class="text-end">{{ $hasReports ? $money($row['commission']) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Nenhum grupo.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">Melhor horário <span class="fw-normal text-muted small">— envios × cliques por hora</span></div>
            <div class="card-body"><div style="height:220px"><canvas id="hourChart"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Produtos que mais {{ $topProducts->sum('clicks') > 0 ? 'receberam cliques' : 'foram enviados' }}</div>
            <table class="table">
                <tbody>
                @forelse ($topProducts as $row)
                    <tr>
                        <td style="width:56px">@if ($row->product?->image_url)<img src="{{ $row->product->image_url }}" class="offer-thumb" style="width:42px;height:42px" alt="" loading="lazy">@endif</td>
                        <td><div class="offer-title small">{{ $row->product?->title }}</div><small class="text-muted">{{ $row->product?->store?->name }}</small></td>
                        <td class="text-end text-nowrap small">{{ $row->sends }} envio(s)@if ($row->clicks > 0)<br><strong>{{ $row->clicks }} cliques</strong>@endif</td>
                    </tr>
                @empty
                    <tr><td class="text-muted text-center">Sem dados no período.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header">Por loja</div>
            <ul class="list-group list-group-flush">
                @forelse ($byStore as $name => $c)
                    <li class="list-group-item d-flex">{{ $name }}<strong class="ms-auto">{{ $c }}</strong></li>
                @empty
                    <li class="list-group-item text-muted">Sem envios.</li>
                @endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-header">Motivos de falha</div>
            <ul class="list-group list-group-flush small">
                @forelse ($failures as $f)
                    <li class="list-group-item d-flex gap-2"><span class="text-break">{{ $f->error }}</span><strong class="ms-auto">{{ $f->c }}</strong></li>
                @empty
                    <li class="list-group-item text-muted">Nenhuma falha no período. 🎉</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex align-items-center">
        Últimas vendas (Shopee)
        @if ($hasReports)
            <form method="POST" action="{{ route('app.reports.sync') }}" class="ms-auto">@csrf<button class="btn btn-sm btn-light border"><i class="bi bi-arrow-repeat"></i> Atualizar agora</button></form>
        @endif
    </div>
    @if (!$hasReports)
        <div class="empty py-4">O relatório de vendas e comissões está disponível nos planos com relatórios. <a href="{{ route('app.billing.index') }}">Ver planos</a></div>
    @elseif ($conversions->isEmpty())
        <div class="empty py-4">Nenhuma venda no período. As vendas da Shopee são importadas a cada 3 horas.</div>
    @else
        <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Data</th><th>Produto</th><th>Grupo</th><th>Status</th><th class="text-end">Valor</th><th class="text-end">Comissão</th></tr></thead>
            <tbody>
            @foreach ($conversions as $c)
                <tr>
                    <td class="small text-nowrap">{{ $c->purchased_at?->format('d/m H:i') }}</td>
                    <td class="small">{{ \Illuminate\Support\Str::limit($c->product_name, 70) }}</td>
                    <td class="small">{{ $c->group?->name ?? '—' }}</td>
                    <td class="small">{{ $c->order_status }}</td>
                    <td class="text-end">{{ $money($c->amount) }}</td>
                    <td class="text-end fw-semibold" style="color:var(--ok)">{{ $money($c->commission) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>
<p class="small text-muted mt-3"><i class="bi bi-info-circle"></i> O Mercado Livre não oferece relatório de vendas por API: acompanhe as comissões do ML no painel de afiliados de lá. Na Shopee, cada grupo usa o Sub ID <code>g</code> + número do grupo.</p>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const accent = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim() || '#e8590c';
const daily = @json($daily);
const hours = @json($hours);
const fmtDay = d => d.slice(8, 10) + '/' + d.slice(5, 7);
const base = {responsive: true, maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}, x: {grid: {display: false}}}};

new Chart(document.getElementById('dailyChart'), {
    data: {
        labels: Object.keys(daily).map(fmtDay),
        datasets: [
            {type: 'bar', label: 'Enviadas', data: Object.values(daily).map(d => d.sent), backgroundColor: accent, borderRadius: 3},
            {type: 'bar', label: 'Falhas', data: Object.values(daily).map(d => d.failed), backgroundColor: '#f1a7a7', borderRadius: 3},
            {type: 'line', label: 'Cliques', data: Object.values(daily).map(d => d.clicks), borderColor: '#1f6feb', backgroundColor: '#1f6feb', tension: .3, pointRadius: 2, yAxisID: 'y'},
            {type: 'line', label: 'Vendas', data: Object.values(daily).map(d => d.sales), borderColor: '#198754', backgroundColor: '#198754', tension: .3, pointRadius: 2},
        ],
    },
    options: base,
});
new Chart(document.getElementById('hourChart'), {
    data: {
        labels: hours.map((_, h) => h + 'h'),
        datasets: [
            {type: 'bar', label: 'Envios', data: hours.map(h => h.sent), backgroundColor: accent, borderRadius: 2},
            {type: 'line', label: 'Cliques', data: hours.map(h => h.clicks), borderColor: '#1f6feb', tension: .3, pointRadius: 0},
        ],
    },
    options: base,
});
</script>
@endpush
