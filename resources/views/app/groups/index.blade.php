@extends('layouts.app')
@section('title', 'Grupos')
@section('actions')
    <a href="{{ route('app.groups.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo grupo</a>
@endsection

@section('content')
<div class="card">
    @if ($groups->isEmpty())
        <div class="empty"><i class="bi bi-people"></i>Nenhum grupo cadastrado.<br><a href="{{ route('app.groups.create') }}" class="btn btn-primary btn-sm mt-3">Cadastrar o primeiro</a></div>
    @else
        <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Grupo</th><th>Números</th><th>Horário</th><th>Ritmo</th><th>Hoje</th><th>Próximo envio</th><th>Modo</th><th></th></tr></thead>
            <tbody>
            @foreach ($groups as $g)
                <tr class="{{ !$g->active || $g->paused_by_plan ? 'opacity-50' : '' }}">
                    <td>
                        <strong>{{ $g->name }}</strong>
                        @if ($g->paused_by_plan)<br><span class="badge bg-warning text-dark">Pausado: limite do plano</span>@elseif (!$g->active)<br><span class="badge bg-secondary">Inativo</span>@endif
                    </td>
                    <td class="small">
                        @forelse ($g->senders as $s)
                            <span class="status {{ $s->status === 'connected' ? ($s->isPaused() ? 'warn' : 'ok') : 'bad' }}" title="{{ $s->statusLabel() }}">{{ $s->name }}</span>@if (!$loop->last)<br>@endif
                        @empty
                            —
                        @endforelse
                        @if ($g->senders->count() > 1)<div class="text-muted" style="font-size:11px">{{ $g->sender_strategy === 'priority' ? 'por prioridade' : 'em rodízio' }}</div>@endif
                    </td>
                    <td class="small text-nowrap">{{ substr($g->window_start, 0, 5) }}–{{ substr($g->window_end, 0, 5) }}</td>
                    <td class="small text-nowrap">a cada {{ $g->min_interval_minutes }} min<br><span class="text-muted">máx. {{ $g->max_per_day }}/dia</span></td>
                    <td>{{ $g->sent_today }}</td>
                    <td>@include('partials.next-send', ['st' => $nextSend[$g->id]])</td>
                    <td class="small">{{ $g->auto_approve ? 'Automático' : 'Com aprovação' }}</td>
                    <td class="text-end text-nowrap">
                        <form method="POST" action="{{ route('app.groups.test', $g) }}" class="d-inline">@csrf<button class="btn btn-sm btn-light border" title="Enviar mensagem de teste"><i class="bi bi-send"></i></button></form>
                        <a href="{{ route('app.groups.edit', $g) }}" class="btn btn-sm btn-light border"><i class="bi bi-pencil"></i></a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>
<p class="small text-muted mt-2">Grupos usados: {{ $groups->count() }} / {{ $limit ?? '∞' }}</p>
@endsection
