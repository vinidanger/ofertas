@extends('layouts.app')
@section('title', $template->exists ? 'Editar modelo' : 'Novo modelo')

@section('content')
<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" action="{{ $template->exists ? route('app.templates.update', $template) : route('app.templates.store') }}" class="card">
            @csrf
            @if ($template->exists) @method('PUT') @endif
            <div class="card-body">
                <div class="mb-3"><label class="form-label">Nome</label><input name="name" class="form-control" value="{{ old('name', $template->name) }}" required></div>
                <div class="mb-3">
                    <label class="form-label">Texto</label>
                    <textarea name="body" id="body" rows="11" class="form-control font-monospace small" required>{{ old('body', $template->body) }}</textarea>
                    <div class="form-text">Negrito: <code>*texto*</code> · Itálico: <code>_texto_</code> · Riscado: <code>~texto~</code></div>
                </div>
                <div class="mb-3">
                    <div class="small fw-semibold mb-1">Variáveis (clique para inserir)</div>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach (\App\Models\MessageTemplate::PLACEHOLDERS as $ph => $desc)
                            <button type="button" class="btn btn-sm btn-light border" title="{{ $desc }}" onclick="insertPh('{{ $ph }}')">{{ $ph }}</button>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="active" value="1">
                <button class="btn btn-primary">Salvar</button>
                <a href="{{ route('app.templates.index') }}" class="btn btn-light border">Cancelar</a>
            </div>
        </form>
        @if ($template->exists)
            <form method="POST" action="{{ route('app.templates.destroy', $template) }}" class="mt-3" data-confirm="Excluir este modelo?">@csrf @method('DELETE')<button class="btn btn-link text-danger p-0">Excluir modelo</button></form>
        @endif
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Prévia</div>
            <div class="card-body wa-preview"><div class="wa-bubble" id="preview">…</div></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const body = document.getElementById('body');
function insertPh(ph) {
    const s = body.selectionStart, e = body.selectionEnd;
    body.value = body.value.slice(0, s) + ph + body.value.slice(e);
    body.focus(); body.selectionStart = body.selectionEnd = s + ph.length;
    refresh();
}
function waFormat(t) {
    const esc = t.replace(/&/g, '&amp;').replace(/</g, '&lt;');
    return esc.replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/_([^_\n]+)_/g, '<em>$1</em>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
}
let timer;
async function refresh() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        const r = await fetch('{{ route('app.templates.preview') }}', {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrf}, body: JSON.stringify({body: body.value})});
        const d = await r.json();
        document.getElementById('preview').innerHTML = waFormat(d.text || '');
    }, 300);
}
body.addEventListener('input', refresh);
refresh();
</script>
@endpush
