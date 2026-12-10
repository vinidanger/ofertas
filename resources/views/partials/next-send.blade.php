{{-- Situação do próximo envio (DispatchScheduler::status) com contagem regressiva ao vivo. --}}
@php
    $icon = ['ready' => 'bi-send-check text-success', 'waiting' => 'bi-hourglass-split text-primary', 'blocked' => 'bi-exclamation-triangle text-danger', 'idle' => 'bi-inbox text-muted'][$st['state']] ?? 'bi-dot';
    $secs = $st['at'] ? max(0, now()->diffInSeconds($st['at'], false)) : null;
@endphp
<div class="small" style="min-width:170px">
    <div class="fw-semibold"><i class="bi {{ $icon }}"></i> {{ $st['label'] }}</div>
    @if ($secs !== null)
        <div>
            <span class="badge bg-primary-subtle text-primary-emphasis" data-countdown="{{ (int) $secs }}">em {{ gmdate($secs >= 3600 ? 'G\h i\m\i\n' : 'i:s', (int) min($secs, 86399)) }}</span>
            <span class="text-muted">às {{ $st['at']->copy()->setTimezone(config('app.timezone'))->format($secs >= 86400 - 60 ? 'd/m H:i' : 'H:i:s') }}</span>
        </div>
    @endif
    @if ($st['detail'])<div class="text-muted" style="font-size:12px">{{ $st['detail'] }}</div>@endif
</div>
