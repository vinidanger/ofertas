@extends('layouts.admin')
@section('title', 'Avisos')
@section('actions')
    <a href="{{ route('admin.announcements.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo aviso</a>
@endsection

@section('content')
<p class="text-muted">Avisos aparecem no topo do painel de todos os clientes (ex.: "o Mercado Livre está instável, os links podem demorar").</p>
<div class="card">
    <table class="table">
        <tbody>
        @forelse ($announcements as $a)
            <tr>
                <td><span class="badge text-bg-{{ $a->level }}">{{ $a->level }}</span></td>
                <td><strong>{{ $a->title }}</strong><br><small class="text-muted">{{ \Illuminate\Support\Str::limit($a->body, 120) }}</small></td>
                <td class="small text-muted text-nowrap">{{ $a->starts_at?->format('d/m H:i') ?? 'já' }} → {{ $a->ends_at?->format('d/m H:i') ?? 'sem fim' }}</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('admin.announcements.edit', $a) }}" class="btn btn-sm btn-light border"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" class="d-inline" data-confirm="Remover aviso?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
                </td>
            </tr>
        @empty
            <tr><td class="text-center text-muted">Nenhum aviso.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
