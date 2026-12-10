@extends('layouts.base')

@section('body')
@php
    $sub = $currentAccount?->subscription;
    $pendingCount = \App\Models\AccountOffer::where('status', 'pending')->count();
    $nav = [
        ['app.dashboard', 'bi-grid', 'Início', null],
        ['app.offers.index', 'bi-lightning-charge', 'Ofertas', $pendingCount ?: null],
        ['app.groups.index', 'bi-people', 'Grupos', null],
        ['app.whatsapp.index', 'bi-whatsapp', 'WhatsApp', null],
        ['app.connections.index', 'bi-plug', 'Lojas', null],
        ['app.watchlist.index', 'bi-eye', 'Watchlist', null],
        ['app.templates.index', 'bi-chat-square-text', 'Mensagens', null],
        ['app.reports.index', 'bi-bar-chart', 'Relatórios', null],
    ];
@endphp
@if (session('impersonate_account_id'))
    <div class="impersonate-bar">
        <i class="bi bi-incognito"></i> Você está dentro da conta <strong>{{ $currentAccount?->name }}</strong> como administrador.
        <form method="POST" action="{{ route('admin.impersonate.stop') }}" class="ms-auto">@csrf<button class="btn btn-sm btn-dark">Voltar ao ADM</button></form>
    </div>
@endif
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('app.dashboard') }}" class="brand">@include('partials.brand-logo', ['dark' => true])</a>
        <div class="account-name"><i class="bi bi-building"></i> {{ $currentAccount?->name }}</div>
        <nav>
            @foreach ($nav as [$route, $icon, $label, $count])
                <a href="{{ route($route) }}" class="nav-item {{ request()->routeIs(str_replace('.index', '.*', $route)) || request()->routeIs($route) ? 'active' : '' }}">
                    <i class="bi {{ $icon }}"></i> {{ $label }}
                    @if ($count)<span class="count">{{ $count }}</span>@endif
                </a>
            @endforeach
            <div class="nav-label">Conta</div>
            <a href="{{ route('app.billing.index') }}" class="nav-item {{ request()->routeIs('app.billing.*') ? 'active' : '' }}"><i class="bi bi-credit-card"></i> Assinatura</a>
            <a href="{{ route('app.history.index') }}" class="nav-item {{ request()->routeIs('app.history.*') ? 'active' : '' }}"><i class="bi bi-clock-history"></i> Histórico</a>
            <a href="{{ route('app.profile.edit') }}" class="nav-item {{ request()->routeIs('app.profile.*') ? 'active' : '' }}"><i class="bi bi-person-gear"></i> Meus dados</a>
            @if (auth()->user()->is_super_admin)
                <div class="nav-label">Plataforma</div>
                <a href="{{ route('admin.dashboard') }}" class="nav-item"><i class="bi bi-shield-lock"></i> Painel ADM</a>
            @endif
        </nav>
        <div class="side-footer">
            @if ($sub)
                <div class="mb-2"><span class="badge badge-soft">{{ $sub->plan->name }}</span> <small class="text-muted">{{ $sub->statusLabel() }}</small></div>
            @endif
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
            @foreach ($announcements ?? [] as $a)
                <div class="alert alert-{{ $a->level }}"><strong>{{ $a->title }}</strong> — {{ $a->body }}</div>
            @endforeach
            @if ($sub && !$sub->is_lifetime)
                @if ($sub->status === 'trial' && $sub->trial_ends_at)
                    <div class="alert alert-light border d-flex align-items-center gap-2">
                        <i class="bi bi-hourglass-split text-warning"></i>
                        Teste grátis até <strong>{{ $sub->trial_ends_at->format('d/m') }}</strong> ({{ max(0, (int) now()->diffInDays($sub->trial_ends_at, false)) }} dias).
                        <a href="{{ route('app.billing.index') }}" class="ms-auto btn btn-sm btn-primary">Assinar agora</a>
                    </div>
                @elseif (in_array($sub->status, ['past_due', 'suspended']))
                    <div class="alert alert-{{ $sub->status === 'suspended' ? 'danger' : 'warning' }} d-flex align-items-center gap-2">
                        <i class="bi bi-exclamation-octagon"></i>
                        {{ $sub->status === 'suspended' ? 'Conta suspensa: coletas e envios estão pausados.' : 'Pagamento pendente. Regularize para não ter os envios pausados.' }}
                        <a href="{{ route('app.billing.index') }}" class="ms-auto btn btn-sm btn-dark">Pagar</a>
                    </div>
                @endif
            @endif
            @include('partials.flash')
            @yield('content')
        </div>
    </div>
</div>
@endsection
