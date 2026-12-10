@extends('layouts.app')
@section('title', 'Meus dados')

@section('content')
<form method="POST" action="{{ route('app.profile.update') }}" class="card" style="max-width:720px">
    @csrf @method('PUT')
    <div class="card-body">
        <h2 class="h6 fw-bold">Você</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-6"><label class="form-label">Nome</label><input name="name" class="form-control" value="{{ old('name', $user->name) }}" required></div>
            <div class="col-md-6"><label class="form-label">Celular (recebe avisos)</label><input name="phone" class="form-control" value="{{ old('phone', $user->phone) }}" required></div>
            <div class="col-md-12"><label class="form-label">E-mail</label><input type="email" name="email" class="form-control" value="{{ old('email', $user->email) }}" required></div>
        </div>
        <h2 class="h6 fw-bold">Conta</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-6"><label class="form-label">Nome da conta</label><input name="account_name" class="form-control" value="{{ old('account_name', $account->name) }}" required></div>
            <div class="col-md-6"><label class="form-label">CPF/CNPJ <span class="text-muted">(opcional)</span></label><input name="document" class="form-control" value="{{ old('document', $account->document) }}"></div>
        </div>
        <h2 class="h6 fw-bold">Trocar senha</h2>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><label class="form-label">Senha atual</label><input type="password" name="current_password" class="form-control" autocomplete="current-password"></div>
            <div class="col-md-4"><label class="form-label">Nova senha</label><input type="password" name="password" class="form-control" autocomplete="new-password"></div>
            <div class="col-md-4"><label class="form-label">Repita</label><input type="password" name="password_confirmation" class="form-control" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary">Salvar</button>
    </div>
</form>
@endsection
