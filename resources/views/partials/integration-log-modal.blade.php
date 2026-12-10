{{-- Modal de detalhe de log de integração. Uso: botão com data-log-url="{{ url }}" --}}
<div class="modal fade" id="logModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Detalhe da chamada</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="logBody"><div class="text-center py-4"><div class="spinner-border text-secondary"></div></div></div>
        </div>
    </div>
</div>
@push('scripts')
<script>
document.addEventListener('click', async e => {
    const btn = e.target.closest('[data-log-url]');
    if (!btn) return;
    e.preventDefault();
    const body = document.getElementById('logBody');
    body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-secondary"></div></div>';
    bootstrap.Modal.getOrCreateInstance('#logModal').show();
    try {
        const r = await fetch(btn.dataset.logUrl, {headers: {'Accept': 'application/json'}});
        const d = await r.json();
        const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
        const pretty = s => { if (!s) return '<span class="text-muted">—</span>'; try { return esc(JSON.stringify(JSON.parse(s), null, 2)); } catch (_) { return esc(s); } };
        const rows = Object.entries(d).filter(([k]) => !['enviado', 'resposta'].includes(k))
            .map(([k, v]) => `<tr><th class="small text-muted text-capitalize" style="width:140px">${esc(k.replace('_', ' '))}</th><td class="small text-break">${v === null || v === '' ? '—' : esc(typeof v === 'object' ? JSON.stringify(v) : v)}</td></tr>`).join('');
        body.innerHTML = `<table class="table table-sm mb-3">${rows}</table>
            <div class="small fw-semibold mb-1">Enviado</div><pre class="small bg-light border rounded p-2" style="white-space:pre-wrap;max-height:260px;overflow:auto">${pretty(d.enviado)}</pre>
            <div class="small fw-semibold mb-1">Resposta</div><pre class="small bg-light border rounded p-2 mb-0" style="white-space:pre-wrap;max-height:260px;overflow:auto">${pretty(d.resposta)}</pre>
            <div class="small text-muted mt-2">Tokens, senhas e cookies aparecem mascarados.</div>`;
    } catch (_) { body.innerHTML = '<div class="alert alert-danger mb-0">Não foi possível carregar.</div>'; }
});
</script>
@endpush
