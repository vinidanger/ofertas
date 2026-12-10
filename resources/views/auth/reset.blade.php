@extends('layouts.base')
@section('title', 'Nova senha')

@section('body')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="d-block text-center mb-4 text-decoration-none fs-3 fw-bold text-dark">@include('partials.brand-logo', ['big' => true])</a>
        <div class="card p-4">
            <h1 class="h5 fw-bold mb-3">Criar nova senha</h1>
            @include('partials.flash')
            <form method="POST" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="mb-3">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" value="{{ old('email', $email) }}" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nova senha</label>
                    <input type="password" name="password" class="form-control" minlength="8" required autocomplete="new-password">
                </div>
                <div class="mb-3">
                    <label class="form-label">Repita a nova senha</label>
                    <input type="password" name="password_confirmation" class="form-control" minlength="8" required autocomplete="new-password">
                </div>
                <button class="btn btn-primary w-100">Salvar nova senha</button>
            </form>
        </div>
    </div>
</div>
@endsection
