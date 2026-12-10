@extends('layouts.admin')
@section('title', $plan->exists ? 'Editar plano' : 'Novo plano')

@section('content')
<form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" style="max-width:860px">
    @csrf
    @if ($plan->exists) @method('PUT') @endif
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label">Nome</label><input name="name" class="form-control" value="{{ old('name', $plan->name) }}" required></div>
                <div class="col-md-6"><label class="form-label">Slug</label><input name="slug" class="form-control" value="{{ old('slug', $plan->slug) }}" placeholder="gerado do nome"></div>
                <div class="col-12"><label class="form-label">Descrição curta</label><input name="description" class="form-control" value="{{ old('description', $plan->description) }}"></div>
                <div class="col-md-4"><label class="form-label">Preço mensal (R$)</label><input type="number" step="0.01" name="price_monthly" class="form-control" value="{{ old('price_monthly', $plan->price_monthly) }}" required></div>
                <div class="col-md-4"><label class="form-label">Dias de teste grátis</label><input type="number" name="trial_days" class="form-control" value="{{ old('trial_days', $plan->trial_days) }}" required></div>
                <div class="col-md-4"><label class="form-label">Ordem</label><input type="number" name="sort" class="form-control" value="{{ old('sort', $plan->sort) }}"></div>
            </div>
            <div class="d-flex gap-4 mt-3">
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_public" value="1" id="pub" @checked(old('is_public', $plan->is_public))><label class="form-check-label" for="pub">Aparece na página de preços</label></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $plan->is_active))><label class="form-check-label" for="act">Ativo</label></div>
            </div>
        </div>
    </div>
    <div class="card mb-4">
        <div class="card-header">Limites <span class="fw-normal text-muted">— vazio = ilimitado</span></div>
        <div class="card-body">
            <div class="row g-3">
                @foreach (\App\Models\Plan::LIMITS as $key => $label)
                    <div class="col-md-4"><label class="form-label">{{ $label }}</label><input type="number" min="0" name="limits[{{ $key }}]" class="form-control" value="{{ old("limits.$key", $plan->limit($key)) }}" placeholder="ilimitado"></div>
                @endforeach
            </div>
            <hr>
            @foreach (\App\Models\Plan::FEATURES as $key => $label)
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="features[{{ $key }}]" value="1" id="f{{ $key }}" @checked(old("features.$key", $plan->feature($key)))><label class="form-check-label" for="f{{ $key }}">{{ $label }}</label></div>
            @endforeach
        </div>
    </div>
    <button class="btn btn-primary">Salvar plano</button>
    <a href="{{ route('admin.plans.index') }}" class="btn btn-light border">Cancelar</a>
</form>
@if ($plan->exists)
    <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" class="mt-3" data-confirm="Remover/desativar este plano?">@csrf @method('DELETE')<button class="btn btn-link text-danger p-0">Remover plano</button></form>
@endif
@endsection
