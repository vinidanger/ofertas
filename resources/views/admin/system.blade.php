@extends('layouts.admin')
@section('title', 'Sistema')
@section('actions')
    <form method="POST" action="{{ route('admin.system.alerts') }}">@csrf<button class="btn btn-sm btn-light border"><i class="bi bi-activity"></i> Verificar problemas agora</button></form>
@endsection

@section('content')
@php $beatOk = $heartbeat && \Carbon\Carbon::parse($heartbeat)->gt(now()->subMinutes(3)); @endphp
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card stat h-100">
            <div class="label">Agendador (schedule)</div>
            <div class="fw-bold fs-5"><span class="status {{ $beatOk ? 'ok' : 'bad' }}">{{ $beatOk ? 'Rodando' : 'Parado' }}</span></div>
            <div class="small text-muted">{{ $heartbeat ? 'último sinal ' . \Carbon\Carbon::parse($heartbeat)->diffForHumans() : 'nunca rodou' }}</div>
            @unless ($beatOk)<div class="small mt-1">Rode <code>php artisan schedule:work</code> (ou o cron a cada minuto na VPS).</div>@endunless
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat h-100">
            <div class="label">Fila</div>
            @forelse ($jobs as $q)
                <div class="small"><strong>{{ $q->queue }}</strong>: {{ $q->c }} tarefa(s) · mais antiga {{ \Carbon\Carbon::createFromTimestamp($q->oldest)->diffForHumans() }}</div>
            @empty
                <div class="fw-bold fs-5"><span class="status ok">Vazia</span></div>
            @endforelse
            <div class="small text-muted mt-1">Worker: <code>php artisan queue:work</code></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat h-100">
            <div class="label">Versões</div>
            <div class="small">PHP {{ $php }} · Laravel {{ $laravel }}</div>
            <div class="small text-muted">Fuso: {{ config('app.timezone') }}</div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">Alertas recentes da plataforma</div>
    <ul class="list-group list-group-flush small">
        @forelse ($alerts as $a)
            <li class="list-group-item d-flex gap-2"><span class="status {{ $a['level'] === 'danger' ? 'bad' : 'warn' }}"></span><div><strong>{{ $a['title'] }}</strong> — {{ $a['message'] }}</div><span class="ms-auto text-muted text-nowrap">{{ \Carbon\Carbon::parse($a['at'])->format('d/m H:i') }}</span></li>
        @empty
            <li class="list-group-item text-muted">Nenhum alerta. A verificação roda a cada 15 minutos e avisa no seu WhatsApp (Configurações → celular para alertas).</li>
        @endforelse
    </ul>
</div>

<div class="card mb-4">
    <div class="card-header">Tarefas que falharam ({{ $failed->count() }})</div>
    @if ($failed->isEmpty())
        <div class="empty py-4">Nenhuma tarefa com falha.</div>
    @else
    <div class="table-responsive">
    <table class="table">
        <tbody>
        @foreach ($failed as $f)
            @php $payload = json_decode($f->payload, true); @endphp
            <tr>
                <td class="small text-nowrap">{{ \Carbon\Carbon::parse($f->failed_at)->format('d/m H:i') }}</td>
                <td class="small"><strong>{{ class_basename($payload['displayName'] ?? '?') }}</strong> <span class="text-muted">({{ $f->queue }})</span><div class="text-danger text-break">{{ \Illuminate\Support\Str::limit(strtok($f->exception, "\n"), 220) }}</div></td>
                <td class="text-end text-nowrap">
                    <form method="POST" action="{{ route('admin.system.retry', $f->uuid) }}" class="d-inline">@csrf<button class="btn btn-sm btn-light border">Tentar de novo</button></form>
                    <form method="POST" action="{{ route('admin.system.forget', $f->uuid) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger">Descartar</button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>

<div class="card">
    <div class="card-header d-flex align-items-center">
        Log de erros da aplicação
        <form class="ms-auto" method="GET">
            <select name="nivel" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Todos os níveis</option>
                @foreach (['error', 'warning', 'info', 'critical'] as $l)<option value="{{ $l }}" @selected($level === $l)>{{ $l }}</option>@endforeach
            </select>
        </form>
    </div>
    @if (!$logLines)
        <div class="empty py-4">Log vazio.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($logLines as $i => $line)
                <div class="list-group-item small">
                    <div class="d-flex gap-2">
                        <span class="text-muted text-nowrap">{{ $line['at'] }}</span>
                        <span class="badge {{ in_array($line['level'], ['error', 'critical', 'emergency', 'alert']) ? 'text-bg-danger' : ($line['level'] === 'warning' ? 'text-bg-warning' : 'text-bg-light border') }}">{{ $line['level'] }}</span>
                        <span class="text-break">{{ $line['message'] }}</span>
                    </div>
                    @if ($line['trace'])
                        <details class="mt-1"><summary class="text-muted">detalhes</summary><pre class="small bg-light border rounded p-2 mb-0" style="white-space:pre-wrap;max-height:240px;overflow:auto">{{ $line['trace'] }}</pre></details>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
