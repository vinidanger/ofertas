@extends('layouts.app')
@section('title', 'Mensagens')
@section('actions')
    <a href="{{ route('app.templates.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo modelo</a>
@endsection

@section('content')
@php
    // formatação do WhatsApp na prévia: *negrito*, _itálico_, ~riscado~ (texto já escapado antes)
    $wa = fn (string $text) => preg_replace(['/\*([^*\n]+)\*/', '/(?<![\w])_([^_\n]+)_(?![\w])/', '/~([^~\n]+)~/'], ['<strong>$1</strong>', '<em>$1</em>', '<s>$1</s>'], e($text));
@endphp
<div class="alert alert-light border d-flex gap-2 align-items-start">
    <i class="bi bi-shuffle" style="color:var(--accent)"></i>
    <div class="small">
        @if ($rotating)
            <strong>Rodízio automático ligado:</strong> nos grupos sem modelo fixo, cada oferta sai com um destes modelos, sorteado, e nunca o mesmo duas vezes seguidas. Mensagens menos repetitivas ajudam o grupo a não parecer robô.
        @else
            Rodízio automático desligado pela plataforma: grupos sem modelo fixo usam o modelo padrão.
        @endif
        Para escolher só alguns, marque o <strong>Rodízio de modelos</strong> na tela do grupo.
    </div>
</div>

<div class="row g-4">
    @foreach ($templates as $t)
        <div class="col-md-6 col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center">
                    {{ $t->name }}
                    @if ($t->isGlobal())<span class="badge bg-secondary ms-2">Da plataforma</span>@else<span class="badge badge-soft ms-2">Seu</span>@endif
                    @unless ($t->isGlobal())
                        <a href="{{ route('app.templates.edit', $t) }}" class="ms-auto btn btn-sm btn-light border"><i class="bi bi-pencil"></i></a>
                    @endunless
                </div>
                <div class="card-body wa-preview"><div class="wa-bubble small">{!! $wa($previews[$t->id]) !!}</div></div>
            </div>
        </div>
    @endforeach
</div>
<p class="small text-muted mt-3">Prévia com um produto de exemplo. Modelos próprios: {{ $templates->whereNotNull('account_id')->count() }} / {{ $limit ?? '∞' }}</p>
@endsection
