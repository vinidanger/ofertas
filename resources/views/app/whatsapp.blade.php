@extends('layouts.app')
@section('title', 'WhatsApp')

@section('content')
<div class="row g-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header">Seus números</div>
            @if ($instances->isEmpty())
                <div class="empty"><i class="bi bi-whatsapp"></i>Nenhum número conectado ainda.</div>
            @else
                <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Nome</th><th>Status</th><th>Grupos</th><th>Ritmo (antiban)</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($instances as $i)
                        @php $ab = $summaries[$i->id]; @endphp
                        <tr>
                            <td><strong>{{ $i->name }}</strong><br><small class="text-muted">{{ $i->phone ?: '—' }}</small></td>
                            <td>
                                <span class="status {{ $i->status === 'connected' ? 'ok' : ($i->status === 'qr_pending' ? 'warn' : 'bad') }}">{{ $i->statusLabel() }}</span>
                                @if ($ab['paused'])
                                    <div class="small text-warning-emphasis mt-1"><i class="bi bi-pause-circle"></i> Pausado até {{ $i->paused_until->format('H:i') }}<br><span class="text-muted">{{ $i->pause_reason }}</span></div>
                                @endif
                            </td>
                            <td>{{ $i->sender_groups_count }}</td>
                            <td class="small" style="min-width:190px">
                                @if ($ab['enabled'])
                                    <div>Hoje: <strong>{{ $ab['sent_today'] }}</strong> / {{ $ab['limit_today'] }} · última hora {{ $ab['sent_hour'] }}/{{ $ab['max_per_hour'] }}</div>
                                    <div class="usage-bar my-1"><div style="width: {{ min(100, round($ab['sent_today'] / max(1, $ab['limit_today']) * 100)) }}%"></div></div>
                                    @if ($ab['warmup'])<div class="text-muted"><i class="bi bi-thermometer-half"></i> Aquecimento: dia {{ $ab['warmup_day'] }} de {{ $ab['warmup_days'] }}</div>@endif
                                    @if ($ab['quiet'])<div class="text-muted"><i class="bi bi-moon"></i> Horário de silêncio ({{ $ab['quiet_window'] }})</div>
                                    @elseif ($ab['paused'])
                                    @elseif ($ab['next_send_at'])
                                        @php $abLeft = max(0, now()->diffInSeconds($ab['next_send_at'], false)); @endphp
                                        <div class="text-muted"><i class="bi bi-hourglass-split"></i> Número liberado <span class="badge bg-primary-subtle text-primary-emphasis" data-countdown="{{ (int) $abLeft }}">em {{ gmdate('i:s', (int) min($abLeft, 3599)) }}</span> <span title="espaçamento sorteado entre mensagens do mesmo número">às {{ $ab['next_send_at']->format('H:i:s') }}</span></div>
                                    @elseif ($i->status === 'connected')
                                        <div class="text-success"><i class="bi bi-check-circle"></i> Número livre para enviar</div>
                                    @endif
                                    @if ($i->status === 'connected')<div class="text-muted" style="font-size:12px">O horário de cada grupo aparece em <a href="{{ route('app.groups.index') }}">Grupos → Próximo envio</a>.</div>@endif
                                @else
                                    <span class="text-muted">Antiban desligado pelo ADM</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($i->status !== 'connected')
                                    <button class="btn btn-sm btn-primary" onclick="openQr({{ $i->id }})"><i class="bi bi-qr-code"></i> QR Code</button>
                                @endif
                                @if ($ab['paused'])
                                    <form method="POST" action="{{ route('app.whatsapp.resume', $i) }}" class="d-inline" data-confirm="Retomar os envios agora? A pausa existe para proteger o número.">@csrf<button class="btn btn-sm btn-light border" title="Retomar envios"><i class="bi bi-play-fill"></i></button></form>
                                @endif
                                <form method="POST" action="{{ route('app.whatsapp.status', $i) }}" class="d-inline">@csrf<button class="btn btn-sm btn-light border" title="Atualizar status"><i class="bi bi-arrow-repeat"></i></button></form>
                                <form method="POST" action="{{ route('app.whatsapp.destroy', $i) }}" class="d-inline" data-confirm="Remover este número? Os grupos ligados a ele param de receber ofertas.">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endif
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header">Conectar novo número</div>
            <div class="card-body">
                <form method="POST" action="{{ route('app.whatsapp.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Apelido</label>
                        <input name="name" class="form-control" placeholder="ex.: Número das ofertas" required>
                    </div>
                    <button class="btn btn-primary w-100">Gerar QR Code</button>
                </form>
                <div class="alert alert-light border small mt-3 mb-0">
                    <strong>Dicas para não ter o número bloqueado:</strong>
                    <ul class="mb-0 ps-3 mt-1">
                        <li>Use um número só para as ofertas, não o pessoal.</li>
                        <li>Convide as pessoas pelo link do grupo, não adicione em massa.</li>
                        <li>Mantenha intervalos de 10 min ou mais entre ofertas.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="qrModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Ler QR Code</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <p class="small text-muted">No celular: WhatsApp → <strong>Aparelhos conectados</strong> → <strong>Conectar um aparelho</strong>.</p>
                <div id="qrBox" class="py-3"><div class="spinner-border text-secondary"></div></div>
                <div id="qrStatus" class="small text-muted"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
let qrTimer = null;
let lastQr = null;
// QR pode vir como imagem (data:/http) ou como texto de pareamento ("qrtext:...") que desenhamos aqui
function renderQr(box, qr) {
    if (!qr) { lastQr = null; box.innerHTML = '<div class="spinner-border text-secondary"></div>'; return; }
    if (qr === lastQr) return; // não redesenha o mesmo QR a cada consulta
    lastQr = qr;
    box.innerHTML = '';
    if (qr.startsWith('qrtext:')) {
        const holder = document.createElement('div');
        holder.style.cssText = 'display:inline-block;padding:12px;background:#fff';
        box.appendChild(holder);
        new QRCode(holder, {text: qr.slice(7), width: 260, height: 260, correctLevel: QRCode.CorrectLevel.L});
    } else {
        const img = new Image();
        img.src = qr; img.alt = 'QR Code'; img.style.cssText = 'width:260px;height:260px';
        box.appendChild(img);
    }
}
function openQr(id) {
    lastQr = null;
    const modal = new bootstrap.Modal('#qrModal');
    modal.show();
    const box = document.getElementById('qrBox'), st = document.getElementById('qrStatus');
    const tick = async () => {
        try {
            const r = await fetch(`{{ url('app/whatsapp') }}/${id}/qr`, {headers: {'Accept': 'application/json'}});
            const d = await r.json();
            if (d.status === 'connected') {
                box.innerHTML = '<i class="bi bi-check-circle-fill text-success" style="font-size:64px"></i>';
                st.textContent = 'Conectado! ' + (d.phone || '');
                clearInterval(qrTimer);
                setTimeout(() => location.reload(), 1500);
                return;
            }
            renderQr(box, d.qr);
            st.textContent = d.error || 'Aguardando leitura…';
        } catch (e) { st.textContent = 'Erro ao consultar a API de WhatsApp.'; }
    };
    tick();
    clearInterval(qrTimer);
    qrTimer = setInterval(tick, 5000);
    document.getElementById('qrModal').addEventListener('hidden.bs.modal', () => clearInterval(qrTimer), {once: true});
}
@if (request('qr'))
    document.addEventListener('DOMContentLoaded', () => openQr({{ (int) request('qr') }}));
@endif
</script>
@endpush
