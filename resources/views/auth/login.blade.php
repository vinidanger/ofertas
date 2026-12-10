@extends('layouts.base')
@section('title', 'Entrar')

@section('body')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="d-block text-center mb-4 text-decoration-none fs-3 fw-bold text-dark">@include('partials.brand-logo', ['big' => true])</a>
        <div class="card p-4">
            <h1 class="h5 fw-bold mb-3">Entrar</h1>
            @include('partials.flash')
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label">Senha</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="d-flex align-items-center mb-3">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember">
                        <label class="form-check-label" for="remember">Manter conectado</label>
                    </div>
                    <a href="{{ route('password.request') }}" class="ms-auto small">Esqueci minha senha</a>
                </div>
                <button class="btn btn-primary w-100">Entrar</button>
            </form>
        </div>
        <p class="text-center mt-3 text-muted">Ainda não tem conta? <a href="{{ route('register') }}">Teste grátis</a></p>
    </div>
</div>
@endsection
