@extends('layouts.app')
@section('title', 'Ofertas')
@section('actions')
    @if ($canManual)
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#manualModal"><i class="bi bi-link-45deg"></i> Oferta por link</button>
    @endif
@endsection

@section('content')
@php
    $tabs = ['pending' => 'Aguardando', 'approved' => 'Na fila', 'sent' => 'Enviadas', 'failed' => 'Falharam', 'rejected' => 'Rejeitadas', 'expired' => 'Expiradas', 'all' => 'Todas'];
@endphp
<div class="d-flex flex-wrap gap-3 align-items-center mb-3">
    <div class="filter-pills">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('app.offers.index', array_merge(request()->except('page'), ['status' => $key])) }}" class="{{ $status === $key ? 'active' : '' }}">
                {{ $label }}@if ($key !== 'all' && ($counts[$key] ?? 0)) ({{ $counts[$key] }})@endif
            </a>
        @endforeach
    </div>
    <form class="ms-auto d-flex flex-wrap gap-2" method="GET">
        <input type="hidden" name="status" value="{{ $status }}">
        <select name="group" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Todos os grupos</option>
            @foreach ($groups as $g)<option value="{{ $g->id }}" @selected(request('group') == $g->id)>{{ $g->name }}</option>@endforeach
        </select>
        <select name="store" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Todas as lojas</option>
            <option value="shopee" @selected(request('store') === 'shopee')>Shopee</option>
            <option value="ml" @selected(request('store') === 'ml')>Mercado Livre</option>
        </select>
        <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Buscar produto">
    </form>
</div>

<form method="POST" action="{{ route('app.offers.bulk') }}" id="bulkForm">
    @csrf
    <div class="card">
        @if ($offers->isEmpty())
            <div class="empty"><i class="bi bi-lightning-charge"></i>
                @if ($status === 'pending')
                    Nenhuma oferta aguardando. As ofertas chegam conforme a coleta encontra promoções que batem com os filtros dos seus grupos.
                @else
                    Nada por aqui.
                @endif
            </div>
        @else
            <div class="d-flex gap-2 p-2 border-bottom bg-light align-items-center">
                <input type="checkbox" class="form-check-input ms-2" id="checkAll">
                <button name="action" value="approve" class="btn btn-sm btn-success"><i class="bi bi-check-lg"></i> Aprovar</button>
                <button name="action" value="reject" class="btn btn-sm btn-light border"><i class="bi bi-x-lg"></i> Rejeitar</button>
                <span class="small text-muted ms-2">Aprovadas saem no próximo horário livre de cada grupo, por ordem de pontuação.</span>
            </div>
            <div class="table-responsive">
            <table class="table">
                <tbody>
                @foreach ($offers as $o)
                    @php $p = $o->product; @endphp
                    <tr>
                        <td style="width:36px"><input type="checkbox" name="ids[]" value="{{ $o->id }}" class="form-check-input row-check"></td>
                        <td style="width:64px">@if ($p->image_url)<img src="{{ $p->image_url }}" class="offer-thumb" alt="" loading="lazy">@endif</td>
                        <td style="min-width:260px">
                            <a href="{{ route('app.offers.show', $o) }}" class="offer-title text-reset text-decoration-none">{{ $p->title }}</a>
                            <div class="small text-muted mt-1">
                                {{ $p->store->name }} · {{ $o->group?->name }}
                                @if ($p->rating) · ⭐ {{ number_format((float) $p->rating, 1, ',', '') }}@endif
                                @if ($p->sales_count) · {{ number_format($p->sales_count, 0, ',', '.') }} vendidos @endif
                                @if ($p->commission_rate) · comissão {{ rtrim(rtrim(number_format((float) $p->commission_rate, 1, ',', ''), '0'), ',') }}%@endif
                            </div>
                            @if ($o->error)<div class="small text-danger mt-1"><i class="bi bi-exclamation-circle"></i> {{ $o->error }}</div>@endif
                        </td>
                        <td class="text-nowrap">
                            @if ($o->reference_price && $o->reference_price > $o->price)<div class="price-old">R$ {{ number_format((float) $o->reference_price, 2, ',', '.') }}</div>@endif
                            <div class="price-now">R$ {{ number_format((float) $o->price, 2, ',', '.') }}</div>
                            @if ($o->discount_pct >= 1)<span class="discount">-{{ (int) round($o->discount_pct) }}%</span>@endif
                        </td>
                        <td class="small text-nowrap">
                            <span class="status {{ ['sent' => 'ok', 'failed' => 'bad', 'rejected' => 'idle', 'expired' => 'idle', 'pending' => 'warn'][$o->status] ?? 'ok' }}">{{ $o->statusLabel() }}</span>
                            <div class="text-muted">{{ $o->updated_at->format('d/m H:i') }}</div>
                        </td>
                        <td class="text-end text-nowrap">
                            @if (in_array($o->status, ['pending', 'approved', 'failed']))
                                <button type="button" class="btn btn-sm btn-light border" title="Enviar agora" onclick="postAction('{{ route('app.offers.send', $o) }}')"><i class="bi bi-send"></i></button>
                            @endif
                            <button type="button" class="btn btn-sm btn-light border" title="Editar legenda" onclick="editCaption({{ $o->id }}, @js($o->caption ?? ''))"><i class="bi bi-pencil"></i></button>
                            @if ($o->affiliate_url)<a href="{{ $o->affiliate_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-light border" title="Seu link"><i class="bi bi-link"></i></a>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
</form>
<div class="mt-3">{{ $offers->links() }}</div>

<form method="POST" id="actionForm">@csrf</form>

<div class="modal fade" id="captionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="captionForm">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title">Legenda personalizada</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <textarea name="caption" id="captionText" rows="8" class="form-control"></textarea>
                <div class="form-text">Deixe vazio para usar o modelo do grupo. Use <code>{link}</code> onde o seu link deve aparecer.</div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Salvar</button></div>
        </form>
    </div>
</div>

@if ($canManual)
<div class="modal fade" id="manualModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('app.offers.manual') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Criar oferta a partir de um link</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Link do produto (Shopee ou Mercado Livre)</label>
                    <input type="url" name="url" class="form-control" required placeholder="https://...">
                </div>
                <label class="form-label">Enviar para</label>
                @forelse ($groups as $g)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="groups[]" value="{{ $g->id }}" id="mg{{ $g->id }}" checked><label class="form-check-label" for="mg{{ $g->id }}">{{ $g->name }}</label></div>
                @empty
                    <div class="text-muted small">Cadastre um grupo primeiro.</div>
                @endforelse
                <div class="mt-3">
                    <label class="form-label">Legenda <span class="text-muted">(opcional)</span></label>
                    <textarea name="caption" rows="4" class="form-control" placeholder="Vazio = modelo do grupo. Use {link}."></textarea>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Criar e aprovar</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
document.getElementById('checkAll')?.addEventListener('change', e => document.querySelectorAll('.row-check').forEach(c => c.checked = e.target.checked));
function postAction(url) { const f = document.getElementById('actionForm'); f.action = url; f.submit(); }
function editCaption(id, text) {
    const f = document.getElementById('captionForm');
    f.action = `{{ url('app/ofertas') }}/${id}`;
    document.getElementById('captionText').value = text;
    new bootstrap.Modal('#captionModal').show();
}
</script>
@endpush
