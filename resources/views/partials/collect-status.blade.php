@php
    $skip = app(\App\Services\Catalog\CatalogCollector::class)->skipReason($store->key);
    [$tone, $label] = $skip ? ['idle', 'desligada'] : match ($store->last_collect_status) {
        'ok' => ['ok', 'ok'],
        'partial' => ['warn', 'parcial'],
        'error' => ['bad', 'erro'],
        'running' => ['idle', 'rodando'],
        default => ['idle', 'nunca rodou'],
    };
@endphp
<span class="status {{ $tone }}" @if ($skip) title="{{ $skip }}" @endif>{{ $label }}</span>
