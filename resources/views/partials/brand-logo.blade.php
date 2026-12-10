{{-- Logo + nome da marca (ADM → Marca e landing). Params: dark (fundo escuro), big, swap (landing: troca a logo conforme o tema) --}}
@php
    $logo = \App\Support\Brand::logoUrl();
    $logoDark = \App\Support\Brand::logoDarkUrl();
    $dark = $dark ?? false;
    $swap = $swap ?? false;
@endphp
<span class="brand-mark {{ ($big ?? false) ? 'big' : '' }}">
    @if ($logo)
        @if ($swap && $logoDark !== $logo)
            <img src="{{ $logo }}" alt="{{ \App\Support\Brand::name() }}" class="logo-light">
            <img src="{{ $logoDark }}" alt="{{ \App\Support\Brand::name() }}" class="logo-dark">
        @else
            <img src="{{ $dark ? $logoDark : $logo }}" alt="{{ \App\Support\Brand::name() }}">
        @endif
    @endif
    @if (\App\Support\Brand::showName())
        <span class="brand-name">{{ \App\Support\Brand::name() }}@unless ($logo)<span class="dot">.</span>@endunless</span>
    @endif
</span>
