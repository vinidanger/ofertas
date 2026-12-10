<!doctype html>
<html lang="pt-BR" @yield('html_attrs')>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Painel') · {{ config('app.name') }}</title>
    <meta name="description" content="@yield('description', 'Automatize seu grupo de ofertas no WhatsApp: capturamos promoções da Shopee e do Mercado Livre, geramos seu link de afiliado e enviamos no seu grupo.')">
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:description" content="@yield('description', 'Ofertas automáticas com seu link de afiliado no seu grupo de WhatsApp.')">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta name="theme-color" content="{{ \App\Support\Brand::accent() }}">
    @if ($favicon = \App\Support\Brand::faviconUrl())
    <link rel="icon" href="{{ $favicon }}">
    <link rel="apple-touch-icon" href="{{ $favicon }}">
    @else
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%23e8590c'/%3E%3Cpath d='M18 4 8 18h7l-2 10 11-15h-7z' fill='white'/%3E%3C/svg%3E">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v=6" rel="stylesheet">
    <style>{!! \App\Support\Brand::cssVars() !!}</style>
    @stack('head')
</head>
<body>
@yield('body')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    window.csrf = document.querySelector('meta[name=csrf-token]').content;
    document.querySelectorAll('[data-confirm]').forEach(el => el.addEventListener('submit', e => { if (!confirm(el.dataset.confirm)) e.preventDefault(); }));
    document.querySelectorAll('.menu-toggle').forEach(b => b.addEventListener('click', () => document.querySelector('.sidebar').classList.toggle('open')));
</script>
<script>
// contagem regressiva: conta a partir dos segundos calculados no servidor (sem depender do relógio do PC)
(() => {
    const els = [...document.querySelectorAll('[data-countdown]')];
    if (!els.length) return;
    const t0 = Date.now();
    const fmt = s => {
        const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), ss = s % 60;
        return h ? `${h}h ${String(m).padStart(2, '0')}min` : `${String(m).padStart(2, '0')}:${String(ss).padStart(2, '0')}`;
    };
    let reloaded = false;
    const tick = () => {
        const passed = Math.floor((Date.now() - t0) / 1000);
        els.forEach(el => {
            const left = Math.max(0, parseInt(el.dataset.countdown, 10) - passed);
            el.textContent = left > 0 ? 'em ' + fmt(left) : 'liberando…';
            // o agendador roda a cada minuto: recarrega um pouco depois de zerar para mostrar a situação nova
            if (left === 0 && !reloaded && passed > 5) { reloaded = true; setTimeout(() => location.reload(), 75000); }
        });
    };
    tick(); setInterval(tick, 1000);
})();
</script>
@stack('scripts')
</body>
</html>
