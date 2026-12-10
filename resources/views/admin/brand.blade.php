@extends('layouts.admin')
@section('title', 'Marca e landing')

@section('content')
@php
    use App\Support\Brand;
    $images = [
        'logo' => ['Logo', 'Usada no topo da landing, no login e nos painéis. PNG com fundo transparente fica melhor.', Brand::get('logo')],
        'logo_dark' => ['Logo para fundo escuro (opcional)', 'Mostrada no tema escuro e na barra lateral dos painéis. Sem ela, usa a logo normal.', Brand::get('logo_dark')],
        'favicon' => ['Ícone da aba (opcional)', 'Quadrado, de preferência 512×512. Sem ele, usa a logo.', Brand::get('favicon')],
    ];
@endphp
<form method="POST" action="{{ route('admin.brand.update') }}" enctype="multipart/form-data" class="row g-4" style="max-width:1180px">
    @csrf @method('PUT')
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header">Identidade</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label">Nome da plataforma</label>
                        <input name="name" class="form-control" maxlength="60" value="{{ Brand::get('name') }}" placeholder="{{ config('app.name') }}" data-preview="name">
                        <div class="form-text">Aparece na landing, no título das páginas, nos e-mails e na assinatura dos avisos de WhatsApp.</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Cor de destaque</label>
                        <div class="input-group">
                            <input type="color" class="form-control form-control-color" value="{{ Brand::accent() }}" id="accentPicker" style="max-width:56px">
                            <input name="accent" class="form-control font-monospace" value="{{ Brand::get('accent') ?: Brand::accent() }}" id="accentHex" maxlength="7">
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-2">
                            @foreach (['#e8590c', '#ffd60a', '#7c3aed', '#2563eb', '#059669', '#e11d48', '#0f172a'] as $c)
                                <button type="button" class="swatch" style="background:{{ $c }}" data-color="{{ $c }}" title="{{ $c }}"></button>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">Tema da landing</label>
                        <select name="theme" class="form-select">
                            @foreach (Brand::THEMES as $k => $label)<option value="{{ $k }}" @selected(Brand::theme() === $k)>{{ $label }}</option>@endforeach
                        </select>
                        <div class="form-text">Tema inicial. O visitante ainda pode trocar no botão de sol/lua.</div>
                    </div>
                    <div class="col-md-5 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="show_name" value="1" id="showName" @checked(Brand::get('show_name', '1') === '1')>
                            <label class="form-check-label" for="showName">Mostrar o nome ao lado da logo</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Imagens</div>
            <div class="card-body">
                @foreach ($images as $field => [$label, $hint, $path])
                    <div class="d-flex gap-3 align-items-start {{ !$loop->last ? 'pb-3 mb-3 border-bottom' : '' }}">
                        <div class="brand-thumb {{ $field === 'logo_dark' ? 'dark' : '' }}">
                            @if ($path)<img src="{{ asset($path) }}" alt="">@else<i class="bi bi-image text-muted"></i>@endif
                        </div>
                        <div class="flex-fill">
                            <label class="form-label mb-1">{{ $label }}</label>
                            <input type="file" name="{{ $field }}" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm" data-thumb>
                            <div class="form-text">{{ $hint }} PNG, JPG ou WEBP, até 2 MB.</div>
                            @if ($path)
                                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_{{ $field }}" value="1" id="rm{{ $field }}"><label class="form-check-label small text-danger" for="rm{{ $field }}">Remover</label></div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Textos da landing</div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach (Brand::TEXTS as $key => [$label, $default, $rows])
                        <div class="col-12">
                            <label class="form-label">{{ $label }}</label>
                            @if ($rows > 1)
                                <textarea name="{{ $key }}" rows="{{ $rows }}" class="form-control" maxlength="400" placeholder="{{ $default }}">{{ Brand::get($key) }}</textarea>
                            @else
                                <input name="{{ $key }}" class="form-control" maxlength="400" value="{{ Brand::get($key) }}" placeholder="{{ $default }}">
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="form-text mt-2">Campo em branco usa o texto padrão (mostrado em cinza).</div>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-header">Dados jurídicos (termos e privacidade)</div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach (Brand::LEGAL as $key => [$label, $hint])
                        <div class="{{ in_array($key, ['legal_name', 'legal_address', 'legal_email']) ? 'col-12' : 'col-md-6' }}">
                            <label class="form-label">{{ $label }}</label>
                            <input name="{{ $key }}" class="form-control" maxlength="255" value="{{ old($key, Brand::get($key)) }}" placeholder="{{ $hint }}" @if ($key === 'legal_email') type="email" @endif>
                        </div>
                    @endforeach
                </div>
                <div class="form-text mt-2">Aparecem nas páginas <a href="{{ route('terms') }}" target="_blank">Termos de uso</a> e <a href="{{ route('privacy') }}" target="_blank">Política de privacidade</a>. A LGPD e o Código de Defesa do Consumidor exigem identificar quem presta o serviço: preencha todos.</div>
            </div>
        </div>
        <button class="btn btn-primary">Salvar marca e landing</button>
        <a href="{{ route('home') }}?preview=1" target="_blank" class="btn btn-light border ms-2"><i class="bi bi-box-arrow-up-right"></i> Ver landing</a>
    </div>

    <div class="col-lg-5">
        <div class="card position-sticky" style="top:80px">
            <div class="card-header">Prévia</div>
            <div class="card-body">
                <div class="brand-preview" id="brandPreview" style="--pv: {{ Brand::accent() }}">
                    <div class="pv-nav">
                        @if (Brand::logoUrl())<img src="{{ Brand::logoUrl() }}" alt="" data-pv-logo>@endif
                        <strong data-pv-name>{{ Brand::name() }}</strong>
                        <span class="pv-btn ms-auto">{{ Brand::text('cta_label') }}</span>
                    </div>
                    <div class="pv-hero">
                        <span class="pv-badge">{{ Brand::text('hero_badge') }}</span>
                        <div class="pv-title">{!! Brand::heroTitleHtml() !!}</div>
                        <div class="pv-sub">{{ \Illuminate\Support\Str::limit(Brand::text('hero_subtitle'), 110) }}</div>
                    </div>
                </div>
                <div class="form-text mt-2">A prévia mostra a cor e o nome na hora. Logo e textos aparecem depois de salvar.</div>
            </div>
        </div>
    </div>
</form>

@push('head')
<style>
    .swatch { width: 26px; height: 26px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 0 0 1px var(--line); cursor: pointer; }
    .brand-thumb { width: 86px; height: 86px; flex: none; border-radius: 12px; border: 1px dashed var(--line); display: grid; place-items: center; background: #fff; overflow: hidden; font-size: 24px; }
    .brand-thumb.dark { background: #15171c; }
    .brand-thumb img { max-width: 90%; max-height: 90%; object-fit: contain; }
    .brand-preview { border-radius: 14px; overflow: hidden; border: 1px solid var(--line); background: radial-gradient(circle at 85% 0%, color-mix(in srgb, var(--pv) 22%, transparent), transparent 60%), #fff; }
    .pv-nav { display: flex; align-items: center; gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--line); }
    .pv-nav img { height: 28px; max-width: 90px; object-fit: contain; }
    .pv-btn { background: var(--pv); color: #fff; font-size: 11px; font-weight: 700; padding: 5px 10px; border-radius: 999px; }
    .pv-hero { padding: 22px 16px 26px; }
    .pv-badge { font-size: 10.5px; font-weight: 700; color: var(--pv); background: color-mix(in srgb, var(--pv) 12%, transparent); padding: 3px 9px; border-radius: 999px; }
    .pv-title { font-size: 22px; font-weight: 800; letter-spacing: -.5px; line-height: 1.15; margin: 12px 0 8px; }
    .pv-title .hl { color: var(--pv); }
    .pv-sub { font-size: 12.5px; color: var(--muted); }
</style>
@endpush
@push('scripts')
<script>
(() => {
    const pv = document.getElementById('brandPreview');
    const hex = document.getElementById('accentHex'), picker = document.getElementById('accentPicker');
    const contrast = c => { const n = parseInt(c.slice(1), 16); return (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255)) > 165 ? '#111' : '#fff'; };
    const set = c => {
        if (!/^#[0-9a-f]{6}$/i.test(c)) return;
        hex.value = c; picker.value = c;
        pv.style.setProperty('--pv', c);
        pv.querySelector('.pv-btn').style.color = contrast(c);
    };
    picker.addEventListener('input', () => set(picker.value));
    hex.addEventListener('input', () => set(hex.value.trim()));
    document.querySelectorAll('.swatch').forEach(b => b.addEventListener('click', () => set(b.dataset.color)));
    set(hex.value);
    document.querySelector('[data-preview=name]').addEventListener('input', e => pv.querySelector('[data-pv-name]').textContent = e.target.value || e.target.placeholder);
    document.querySelectorAll('[data-thumb]').forEach(inp => inp.addEventListener('change', () => {
        const f = inp.files[0]; if (!f) return;
        const box = inp.closest('.d-flex').querySelector('.brand-thumb');
        box.innerHTML = ''; const img = new Image(); img.src = URL.createObjectURL(f); box.appendChild(img);
        if (inp.name === 'logo') { let l = pv.querySelector('[data-pv-logo]'); if (!l) { l = new Image(); l.dataset.pvLogo = 1; pv.querySelector('.pv-nav').prepend(l); } l.src = img.src; }
    }));
})();
</script>
@endpush
@endsection
