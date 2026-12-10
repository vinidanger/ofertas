@extends('layouts.base')
@section('title', 'Esqueci minha senha')

@section('body')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="d-block text-center mb-4 text-decoration-none fs-3 fw-bold text-dark">@include('partials.brand-logo', ['big' => true])</a>
        <div class="card p-4">
            <h1 class="h5 fw-bold mb-1">Esqueci minha senha</h1>
            <p class="text-muted small mb-3">Informe o e-mail da sua conta e enviamos um link para criar uma nova senha.</p>
            @include('partials.flash')
            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus>
                </div>
                <button class="btn btn-primary w-100">Enviar link</button>
            </form>
        </div>
        <p class="text-center mt-3 text-muted"><a href="{{ route('login') }}">Voltar para o login</a></p>
    </div>
</div>
@endsection
