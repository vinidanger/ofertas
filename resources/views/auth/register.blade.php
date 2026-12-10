@extends('layouts.base')
@section('title', 'Criar conta')

@section('body')
<div class="auth-wrap">
    <div class="auth-card" style="max-width: 520px">
        <a href="{{ route('home') }}" class="d-block text-center mb-4 text-decoration-none fs-3 fw-bold text-dark">@include('partials.brand-logo', ['big' => true])</a>
        <div class="card p-4">
            <h1 class="h5 fw-bold mb-1">Criar conta</h1>
            <p class="text-muted small mb-3">Comece com o teste grátis. Não pedimos cartão agora.</p>
            @include('partials.flash')
            <form method="POST" action="{{ route('register') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Plano</label>
                    <select name="plan" class="form-select" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->slug }}" @selected(old('plan', $selected) === $plan->slug)>
                                {{ $plan->name }} — R$ {{ number_format((float) $plan->price_monthly, 2, ',', '.') }}/mês{{ $plan->trial_days ? " ({$plan->trial_days} dias grátis)" : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Seu nome</label>
                    <input name="name" value="{{ old('name') }}" class="form-control" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label">E-mail</label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Celular (WhatsApp)</label>
                        <input name="phone" value="{{ old('phone') }}" class="form-control" placeholder="(11) 91234-5678" required>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label">Senha</label>
                        <input type="password" name="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">Repita a senha</label>
                        <input type="password" name="password_confirmation" class="form-control" minlength="8" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Cupom <span class="text-muted">(opcional)</span></label>
                    <input name="coupon" value="{{ old('coupon') }}" class="form-control text-uppercase">
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="terms" id="terms" value="1" required>
                    <label class="form-check-label small" for="terms">Li e aceito os <a href="{{ route('terms') }}" target="_blank">termos de uso</a> e a <a href="{{ route('privacy') }}" target="_blank">política de privacidade</a>.</label>
                </div>
                <button class="btn btn-primary w-100">Criar conta e começar</button>
            </form>
        </div>
        <p class="text-center mt-3 text-muted">Já tem conta? <a href="{{ route('login') }}">Entrar</a></p>
    </div>
</div>
@endsection
