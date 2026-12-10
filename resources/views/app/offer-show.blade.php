@extends('layouts.app')
@section('title', 'Oferta #' . $offer->id)
@section('actions')
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('app.offers.index') }}" class="btn btn-sm btn-light border"><i class="bi bi-arrow-left"></i> Voltar</a>
@endsection

@section('content')
@php $p = $offer->product; $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-body d-flex gap-3">
                @if ($p->image_url)<img src="{{ $p->image_url }}" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:10px;border:1px solid var(--line)">@endif
                <div>
                    <a href="{{ $p->url }}" target="_blank" rel="noopener" class="fw-semibold text-reset">{{ $p->title }}</a>
                    <div class="small text-muted">{{ $p->store->name }} · {{ $offer->group?->name ?? 'grupo removido' }} · origem: {{ ['catalog' => 'catálogo', 'manual' => 'link colado', 'watchlist' => 'watchlist'][$offer->origin] ?? $offer->origin }}</div>
                    <div class="mt-2">
                        @if ($offer->reference_price && $offer->reference_price > $offer->price)<span class="price-old">{{ $money($offer->reference_price) }}</span>@endif
                        <span class="price-now fs-5">{{ $money($offer->price) }}</span>
                        @if ($offer->discount_pct >= 1)<span class="discount">-{{ (int) round($offer->discount_pct) }}%</span>@endif
                    </div>
                    <div class="small mt-1"><span class="status {{ ['sent' => 'ok', 'failed' => 'bad', 'pending' => 'warn'][$offer->status] ?? 'idle' }}">{{ $offer->statusLabel() }}</span> · pontuação {{ $offer->score }}</div>
                </div>
            </div>
            @if ($offer->affiliate_url)
                <div class="card-footer bg-white small">Seu link: <a href="{{ $offer->affiliate_url }}" target="_blank" rel="noopener" class="text-break">{{ $offer->affiliate_url }}</a></div>
            @endif
        </div>

        @if ($offer->caption_sent)
            <div class="card mb-4">
                <div class="card-header">Mensagem enviada</div>
                <div class="card-body wa-preview"><div class="wa-bubble small">{{ $offer->caption_sent }}</div></div>
            </div>
        @endif

        @if ($tracked->isNotEmpty())
            <div class="card">
                <div class="card-header">Cliques</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($tracked as $t)
                        <li class="list-group-item d-flex"><code>{{ $t->publicUrl() }}</code><strong class="ms-auto">{{ $t->clicks }} clique(s)</strong></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header">Linha do tempo</div>
            <ul class="list-group list-group-flush">
                @forelse ($events as $ev)
                    <li class="list-group-item d-flex gap-3">
                        <i class="bi {{ $ev->icon() }} status {{ $ev->tone() }}" style="font-size:18px"></i>
                        <div class="flex-fill">
                            <div class="fw-semibold small">{{ $ev->label() }}@if ($ev->user) <span class="text-muted fw-normal">por {{ $ev->user->name }}</span>@endif</div>
                            @if ($ev->message)<div class="small text-muted text-break">{{ $ev->message }}</div>@endif
                        </div>
                        <div class="small text-muted text-nowrap">{{ $ev->created_at->format('d/m H:i:s') }}</div>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">Sem eventos registrados.</li>
                @endforelse
            </ul>
        </div>

        <div class="card">
            <div class="card-header">Chamadas às integrações desta oferta</div>
            @if ($logs->isEmpty())
                <div class="empty py-4">Nenhuma chamada registrada ainda.</div>
            @else
            <table class="table">
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="small text-nowrap">{{ $log->created_at->format('d/m H:i:s') }}</td>
                        <td class="small">{{ $log->serviceLabel() }} · {{ $log->actionLabel() }}</td>
                        <td class="small"><span class="status {{ $log->status === 'success' ? 'ok' : 'bad' }}">{{ $log->status === 'success' ? 'OK' : 'Erro' }}</span>@if ($log->error)<div class="text-danger text-break">{{ \Illuminate\Support\Str::limit($log->error, 100) }}</div>@endif</td>
                        <td class="text-end"><button class="btn btn-sm btn-light border" data-log-url="{{ route('app.history.integration', $log) }}"><i class="bi bi-search"></i></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>
</div>
@include('partials.integration-log-modal')
@endsection
