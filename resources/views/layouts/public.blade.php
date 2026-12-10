@extends('layouts.base')

@php
    use App\Support\Brand;
    $supportWa = preg_replace('/\D/', '', (string) \App\Support\Settings::get('support.whatsapp', ''));
    $supportEmail = (string) \App\Support\Settings::get('support.email', '');
    $defaultTheme = Brand::theme();
@endphp

@section('html_attrs')data-bs-theme="{{ $defaultTheme === 'dark' ? 'dark' : 'light' }}" data-theme-default="{{ $defaultTheme }}" class="lp"@endsection

@push('head')
    {{-- aplica o tema antes de pintar (sem "piscar" claro → escuro) --}}
    <script>
        (() => {
            const root = document.documentElement;
            const saved = localStorage.getItem('lp-theme');
            const def = root.dataset.themeDefault;
            const pick = saved || (def === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : def);
            root.dataset.bsTheme = pick;
            root.classList.add('js');
        })();
    </script>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700;12..96,800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/landing.css') }}?v=3" rel="stylesheet">
@endpush

@section('body')
<div class="lp-progress" aria-hidden="true"></div>
<nav class="lp-nav">
    <div class="container d-flex align-items-center gap-3">
        <a href="{{ route('home') }}" class="lp-brand">@include('partials.brand-logo', ['swap' => true])</a>
        <div class="lp-links d-none d-lg-flex">
            <a href="{{ route('home') }}#como-funciona">Como funciona</a>
            <a href="{{ route('home') }}#recursos">Recursos</a>
            <a href="{{ route('pricing') }}">Planos</a>
            <a href="{{ route('home') }}#faq">Dúvidas</a>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2 gap-md-3">
            <button type="button" class="lp-theme" data-theme-toggle aria-label="Alternar tema claro/escuro" title="Tema claro/escuro">
                <i class="bi bi-sun-fill"></i><i class="bi bi-moon-stars-fill"></i>
            </button>
            @auth
                <a href="{{ route(\App\Http\Controllers\PublicController::panelRoute()) }}" class="lp-btn lp-btn-primary lp-btn-sm">Ir para o painel <i class="bi bi-arrow-right"></i></a>
            @else
                <a href="{{ route('login') }}" class="lp-link d-none d-sm-inline">Entrar</a>
                <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-sm">{{ Brand::text('cta_label') }}</a>
            @endauth
        </div>
    </div>
</nav>

<main>
    @yield('content')
</main>

<footer class="lp-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <a href="{{ route('home') }}" class="lp-brand">@include('partials.brand-logo', ['swap' => true])</a>
                <p class="lp-muted small mt-3 mb-0" style="max-width:380px">{{ Brand::text('footer_text') }}</p>
            </div>
            <div class="col-6 col-md-3">
                <div class="lp-foot-title">Produto</div>
                <ul class="list-unstyled small">
                    <li><a href="{{ route('home') }}#recursos">Recursos</a></li>
                    <li><a href="{{ route('pricing') }}">Planos</a></li>
                    <li><a href="{{ route('home') }}#faq">Dúvidas</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-4">
                <div class="lp-foot-title">Contato e legal</div>
                <ul class="list-unstyled small">
                    @if ($supportWa)<li><a href="https://wa.me/{{ $supportWa }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a></li>@endif
                    @if ($supportEmail)<li><a href="mailto:{{ $supportEmail }}"><i class="bi bi-envelope"></i> {{ $supportEmail }}</a></li>@endif
                    <li><a href="{{ route('terms') }}">Termos de uso</a></li>
                    <li><a href="{{ route('privacy') }}">Privacidade</a></li>
                </ul>
            </div>
        </div>
        <div class="lp-copy">© {{ date('Y') }} {{ Brand::name() }}</div>
    </div>
</footer>

@if ($supportWa)
    <a href="https://wa.me/{{ $supportWa }}?text={{ rawurlencode('Olá! Quero saber mais sobre o ' . Brand::name()) }}" class="wa-float" target="_blank" rel="noopener" aria-label="Falar no WhatsApp"><i class="bi bi-whatsapp"></i></a>
@endif
@endsection

@push('scripts')
    <script src="{{ asset('js/landing.js') }}?v=1" defer></script>
@endpush
