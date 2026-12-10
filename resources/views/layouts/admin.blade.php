@extends('layouts.base')

@section('body')
@php
    $nav = [
        ['admin.dashboard', 'bi-speedometer2', 'Visão geral'],
        ['admin.accounts.index', 'bi-people', 'Clientes'],
        ['admin.invoices.index', 'bi-receipt', 'Faturas'],
        ['admin.plans.index', 'bi-box', 'Planos'],
        ['admin.coupons.index', 'bi-ticket-perforated', 'Cupons'],
        ['admin.reports.index', 'bi-bar-chart', 'Relatórios'],
        ['admin.health.index', 'bi-heart-pulse', 'Saúde e coletas'],
        ['admin.logs.index', 'bi-plug', 'Logs de integração'],
        ['admin.system.index', 'bi-cpu', 'Sistema'],
        ['admin.announcements.index', 'bi-megaphone', 'Avisos'],
        ['admin.whatsapp-api.edit', 'bi-whatsapp', 'API do WhatsApp'],
        ['admin.brand.edit', 'bi-palette', 'Marca e landing'],
        ['admin.settings.edit', 'bi-sliders', 'Configurações'],
        ['admin.audit.index', 'bi-clock-history', 'Auditoria'],
    ];
@endphp
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('admin.dashboard') }}" class="brand">@include('partials.brand-logo', ['dark' => true]) <small class="badge bg-secondary fw-semibold" style="font-size:10px;vertical-align:middle">ADM</small></a>
        <div class="account-name"><i class="bi bi-shield-lock"></i> {{ auth()->user()->name }}</div>
        <nav>
            @foreach ($nav as [$route, $icon, $label])
                @php $base = preg_replace('/\.(index|edit|dashboard)$/', '', $route); @endphp
                <a href="{{ route($route) }}" class="nav-item {{ request()->routeIs($route) || ($base !== 'admin' && request()->routeIs($base . '.*')) ? 'active' : '' }}"><i class="bi {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
            @if (auth()->user()->accounts()->exists())
                <div class="nav-label">Minha conta</div>
                <a href="{{ route('app.dashboard') }}" class="nav-item"><i class="bi bi-box-arrow-up-right"></i> Usar como cliente</a>
            @endif
        </nav>
        <div class="side-footer">
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm btn-outline-light w-100"><i class="bi bi-box-arrow-right"></i> Sair</button></form>
        </div>
    </aside>
    <div class="main">
        <div class="topbar">
            <button class="btn btn-sm btn-light menu-toggle"><i class="bi bi-list"></i></button>
            <h1>@yield('title')</h1>
            <div class="ms-auto d-flex gap-2">@yield('actions')</div>
        </div>
        <div class="content">
            @include('partials.flash')
            @yield('content')
        </div>
    </div>
</div>
@endsection
