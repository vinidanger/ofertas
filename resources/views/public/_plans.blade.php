<div class="row g-4 justify-content-center">
    @forelse ($plans as $i => $plan)
        <div class="col-md-6 col-lg-4">
            <div class="plan-card {{ $i === 1 ? 'featured' : '' }}">
                @if ($i === 1)<span class="badge badge-soft align-self-start mb-2">Mais escolhido</span>@endif
                <h3 class="h5 fw-bold mb-1">{{ $plan->name }}</h3>
                <div class="text-muted small mb-3">{{ $plan->description }}</div>
                <div class="price">R$ {{ number_format((float) $plan->price_monthly, 2, ',', '.') }}<small class="fs-6 text-muted fw-normal">/mês</small></div>
                <ul>
                    @foreach (\App\Models\Plan::LIMITS as $key => $label)
                        @php $v = $plan->limit($key); @endphp
                        @if ($key !== 'templates')
                            <li><i class="bi bi-check2"></i>{{ $label }}: <strong>{{ $v === null ? 'ilimitado' : $v }}</strong></li>
                        @endif
                    @endforeach
                    @foreach (\App\Models\Plan::FEATURES as $key => $label)
                        <li class="{{ $plan->feature($key) ? '' : 'text-muted text-decoration-line-through' }}"><i class="bi {{ $plan->feature($key) ? 'bi-check2' : 'bi-x' }}"></i>{{ $label }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('register', ['plano' => $plan->slug]) }}" class="btn {{ $i === 1 ? 'btn-primary' : 'btn-outline-primary' }} w-100">
                    {{ $plan->trial_days ? "Testar {$plan->trial_days} dias grátis" : 'Começar' }}
                </a>
            </div>
        </div>
    @empty
        <p class="text-center text-muted">Planos em breve.</p>
    @endforelse
</div>
