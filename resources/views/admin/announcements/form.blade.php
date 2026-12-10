@extends('layouts.admin')
@section('title', $announcement->exists ? 'Editar aviso' : 'Novo aviso')

@section('content')
<form method="POST" action="{{ $announcement->exists ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}" class="card" style="max-width:720px">
    @csrf
    @if ($announcement->exists) @method('PUT') @endif
    <div class="card-body">
        <div class="mb-3"><label class="form-label">Título</label><input name="title" class="form-control" value="{{ old('title', $announcement->title) }}" required></div>
        <div class="mb-3"><label class="form-label">Texto</label><textarea name="body" rows="4" class="form-control" required>{{ old('body', $announcement->body) }}</textarea></div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Nível</label><select name="level" class="form-select">@foreach (['info' => 'Informativo', 'warning' => 'Atenção', 'danger' => 'Urgente'] as $k => $l)<option value="{{ $k }}" @selected(old('level', $announcement->level) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Início</label><input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $announcement->starts_at?->format('Y-m-d\TH:i')) }}"></div>
            <div class="col-md-4"><label class="form-label">Fim</label><input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $announcement->ends_at?->format('Y-m-d\TH:i')) }}"></div>
        </div>
        <button class="btn btn-primary mt-3">Salvar</button>
    </div>
</form>
@endsection
