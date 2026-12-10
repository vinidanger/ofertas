@extends('layouts.app')
@section('title', 'Fatura #' . $invoice->id)

@section('content')
<div class="card mx-auto" style="max-width:520px">
    <div class="card-body text-center p-4" id="invoiceBox">
        <div class="text-muted">Valor</div>
        <div class="display-6 fw-bold mb-1">R$ {{ number_format((float) $invoice->amount, 2, ',', '.') }}</div>
        <div class="mb-3"><span class="status {{ $invoice->status === 'paid' ? 'ok' : 'warn' }}" id="invStatus">{{ $invoice->statusLabel() }}</span></div>

        @if ($invoice->status === 'paid')
            <i class="bi bi-check-circle-fill text-success" style="font-size:56px"></i>
            <p class="mt-2">Pagamento confirmado em {{ $invoice->paid_at?->format('d/m/Y H:i') }}.</p>
        @elseif ($invoice->pix_qr_base64)
            <img src="data:image/png;base64,{{ $invoice->pix_qr_base64 }}" alt="QR Code Pix" style="width:240px;height:240px">
            <div class="input-group mt-3">
                <input class="form-control font-monospace small" id="pixCode" value="{{ $invoice->pix_qr_code }}" readonly>
                <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('pixCode').value); this.textContent='Copiado!'">Copiar</button>
            </div>
            <p class="small text-muted mt-3 mb-0">Abra o app do banco → Pix → <strong>Pix copia e cola</strong> ou leia o QR Code. A confirmação é automática; esta página atualiza sozinha.</p>
        @else
            <p class="text-muted">O Pix desta fatura ainda não foi gerado.</p>
            <form method="POST" action="{{ route('app.billing.checkout') }}">@csrf<button name="method" value="pix" class="btn btn-primary">Gerar Pix</button></form>
        @endif
    </div>
</div>
<p class="text-center mt-3"><a href="{{ route('app.billing.index') }}">← Voltar para assinatura</a></p>
@endsection

@if ($invoice->status !== 'paid')
@push('scripts')
<script>
setInterval(async () => {
    const r = await fetch(location.href, {headers: {'Accept': 'application/json'}});
    const d = await r.json();
    if (d.status === 'paid') location.reload();
}, 8000);
</script>
@endpush
@endif
