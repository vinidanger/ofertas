@extends('layouts.app')
@section('title', 'Watchlist')

@section('content')
<p class="text-muted">Produtos que você quer vigiar. Quando o preço chegar no seu alvo (ou cair 10% abaixo da média, se não houver alvo), criamos a oferta para você aprovar.</p>

<div class="card mb-4">
    <div class="card-body">
        <form method="POST" action="{{ route('app.watchlist.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-7"><label class="form-label">Link do produto</label><input type="url" name="url" class="form-control" required placeholder="https://shopee.com.br/... ou https://www.mercadolivre.com.br/..."></div>
            <div class="col-md-3"><label class="form-label">Avisar quando chegar a (R$)</label><input type="number" step="0.01" name="target_price" class="form-control" placeholder="opcional"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Vigiar</button></div>
        </form>
    </div>
</div>

<div class="card">
    @if ($items->isEmpty())
        <div class="empty"><i class="bi bi-eye"></i>Nenhum produto na watchlist.</div>
    @else
        <div class="table-responsive">
        <table class="table">
            <thead><tr><th></th><th>Produto</th><th>Preço atual</th><th>Média 30 dias</th><th>Alvo</th><th></th></tr></thead>
            <tbody>
            @foreach ($items as $item)
                @php $p = $item->product; $avg = $p->averagePrice(); @endphp
                <tr class="{{ $item->active ? '' : 'opacity-50' }}">
                    <td style="width:64px">@if ($p->image_url)<img src="{{ $p->image_url }}" class="offer-thumb" alt="" loading="lazy">@endif</td>
                    <td><a href="{{ $p->url }}" target="_blank" rel="noopener" class="offer-title text-reset text-decoration-none">{{ $p->title }}</a><small class="text-muted">{{ $p->store->name }}</small></td>
                    <td class="price-now text-nowrap">R$ {{ number_format((float) $p->current_price, 2, ',', '.') }}</td>
                    <td class="text-nowrap text-muted">{{ $avg ? 'R$ ' . number_format($avg, 2, ',', '.') : '—' }}</td>
                    <td style="width:220px">
                        <form method="POST" action="{{ route('app.watchlist.update', $item) }}" class="d-flex gap-1">
                            @csrf @method('PUT')
                            <input type="number" step="0.01" name="target_price" value="{{ $item->target_price }}" class="form-control form-control-sm" placeholder="sem alvo">
                            <input type="hidden" name="active" value="{{ $item->active ? 1 : 0 }}">
                            <button class="btn btn-sm btn-light border"><i class="bi bi-check"></i></button>
                        </form>
                    </td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('app.watchlist.destroy', $item) }}" data-confirm="Remover da watchlist?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>
<div class="mt-3">{{ $items->links() }}</div>
<p class="small text-muted">Usados: {{ $items->total() }} / {{ $limit ?? '∞' }}</p>
@endsection
