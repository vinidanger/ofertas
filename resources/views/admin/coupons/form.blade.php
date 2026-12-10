@extends('layouts.admin')
@section('title', $coupon->exists ? 'Editar cupom' : 'Novo cupom')

@section('content')
<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="card" style="max-width:640px">
    @csrf
    @if ($coupon->exists) @method('PUT') @endif
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Código</label><input name="code" class="form-control text-uppercase" value="{{ old('code', $coupon->code) }}" required></div>
            <div class="col-md-3"><label class="form-label">Tipo</label><select name="type" class="form-select"><option value="percent" @selected(old('type', $coupon->type) === 'percent')>%</option><option value="fixed" @selected(old('type', $coupon->type) === 'fixed')>R$</option></select></div>
            <div class="col-md-3"><label class="form-label">Valor</label><input type="number" step="0.01" name="value" class="form-control" value="{{ old('value', $coupon->value) }}" required></div>
            <div class="col-md-4"><label class="form-label">Vale por (meses)</label><input type="number" name="duration_months" class="form-control" value="{{ old('duration_months', $coupon->duration_months) }}" placeholder="sempre"></div>
            <div class="col-md-4"><label class="form-label">Máximo de usos</label><input type="number" name="max_uses" class="form-control" value="{{ old('max_uses', $coupon->max_uses) }}" placeholder="ilimitado"></div>
            <div class="col-md-4"><label class="form-label">Expira em</label><input type="date" name="expires_at" class="form-control" value="{{ old('expires_at', $coupon->expires_at?->format('Y-m-d')) }}"></div>
        </div>
        <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="active" value="1" id="act" @checked(old('active', $coupon->active))><label class="form-check-label" for="act">Ativo</label></div>
        <button class="btn btn-primary mt-3">Salvar</button>
        <a href="{{ route('admin.coupons.index') }}" class="btn btn-light border mt-3">Cancelar</a>
    </div>
</form>
@endsection
