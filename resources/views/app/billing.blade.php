@extends('layouts.app')
@section('title', 'Assinatura')

@section('content')
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header">Sua assinatura</div>
            <div class="card-body">
                @if ($subscription)
                    <div class="d-flex align-items-baseline gap-2">
                        <span class="fs-4 fw-bold">{{ $subscription->plan->name }}</span>
                        <span class="status {{ $subscription->isUsable() && $subscription->status !== 'past_due' ? 'ok' : 'bad' }}">{{ $subscription->statusLabel() }}</span>
                    </div>
                    @if ($subscription->is_lifetime)
                        <p class="text-muted mb-0 mt-2">Acesso vitalício, sem cobranças.</p>
                    @else
                        <div class="mt-2">
                            <div class="fs-5">R$ {{ number_format($subscription->nextAmount(), 2, ',', '.') }}<small class="text-muted">/mês</small></div>
                            @if ($subscription->coupon)
                                <div class="small text-success">Cupom {{ $subscription->coupon->code }} ({{ $subscription->coupon->label() }}){{ $subscription->coupon_months_left !== null ? " — mais {$subscription->coupon_months_left} mês(es)" : '' }}</div>
                            @endif
                            <div class="small text-muted mt-1">
                                @if ($subscription->status === 'trial') Teste grátis até {{ $subscription->trial_ends_at?->format('d/m/Y') }}
                                @elseif ($subscription->status === 'canceled') Acesso até {{ $subscription->ends_at?->format('d/m/Y') }}
                                @elseif ($subscription->current_period_end) Próximo vencimento: {{ $subscription->current_period_end->format('d/m/Y') }}
                                @endif
                                @if ($subscription->payment_method) · {{ ['card' => 'Cartão recorrente', 'pix' => 'Pix mensal', 'manual' => 'Manual'][$subscription->payment_method] ?? '' }}@endif
                            </div>
                        </div>

                        <hr>
                        <div class="fw-semibold mb-2">{{ $subscription->status === 'active' && $subscription->payment_method === 'card' ? 'Trocar forma de pagamento' : 'Pagar' }}</div>
                        <form method="POST" action="{{ route('app.billing.checkout') }}" class="d-grid gap-2">
                            @csrf
                            <button name="method" value="card" class="btn btn-primary"><i class="bi bi-credit-card"></i> Cartão de crédito (recorrente)</button>
                            <button name="method" value="pix" class="btn btn-light border"><i class="bi bi-qr-code"></i> Pix (pagar este mês)</button>
                        </form>
                        <div class="small text-muted mt-2">Pagamento processado pelo Mercado Pago. No cartão, a cobrança renova sozinha todo mês. No Pix, geramos a fatura alguns dias antes de vencer e avisamos você.</div>

                        @if (!in_array($subscription->status, ['canceled']))
                            <form method="POST" action="{{ route('app.billing.cancel') }}" class="mt-3" data-confirm="Cancelar a assinatura? Você continua com acesso até o fim do período pago.">
                                @csrf<button class="btn btn-link text-danger p-0 small">Cancelar assinatura</button>
                            </form>
                        @endif
                    @endif
                @else
                    <p class="text-muted">Sem assinatura.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">Faturas</div>
            @if ($invoices->isEmpty())
                <div class="empty py-4">Nenhuma fatura ainda.</div>
            @else
                <table class="table">
                    <tbody>
                    @foreach ($invoices as $inv)
                        <tr>
                            <td class="small">#{{ $inv->id }}<br><span class="text-muted">{{ $inv->due_date->format('d/m/Y') }}</span></td>
                            <td>R$ {{ number_format((float) $inv->amount, 2, ',', '.') }}</td>
                            <td><span class="status {{ $inv->status === 'paid' ? 'ok' : (in_array($inv->status, ['overdue']) ? 'bad' : ($inv->status === 'pending' ? 'warn' : 'idle')) }}">{{ $inv->statusLabel() }}</span></td>
                            <td class="text-end">@if (in_array($inv->status, ['pending', 'overdue']))<a href="{{ route('app.billing.invoice', $inv) }}" class="btn btn-sm btn-primary">Pagar</a>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="col-lg-7">
        @unless ($subscription?->is_lifetime)
            <div class="card">
                <div class="card-header">Trocar de plano</div>
                <div class="card-body">
                    <div class="row g-3">
                        @foreach ($plans as $plan)
                            @php $current = $subscription && $subscription->plan_id === $plan->id; @endphp
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100 {{ $current ? 'border-2' : '' }}" style="{{ $current ? 'border-color:var(--accent)!important' : '' }}">
                                    <div class="fw-bold">{{ $plan->name }}</div>
                                    <div class="fs-5 fw-bold">R$ {{ number_format((float) $plan->price_monthly, 2, ',', '.') }}<small class="text-muted fw-normal fs-6">/mês</small></div>
                                    <ul class="small text-muted ps-3 my-2">
                                        @foreach (['groups', 'sends_per_day', 'whatsapp_instances'] as $k)
                                            <li>{{ \App\Models\Plan::LIMITS[$k] }}: {{ $plan->limit($k) ?? 'ilimitado' }}</li>
                                        @endforeach
                                        <li>{{ $plan->feature('auto_approve') ? 'Com' : 'Sem' }} envio automático</li>
                                    </ul>
                                    @if ($current)
                                        <span class="badge badge-soft">Plano atual</span>
                                    @else
                                        <form method="POST" action="{{ route('app.billing.plan') }}" data-confirm="Mudar para o plano {{ $plan->name }}?">@csrf<input type="hidden" name="plan" value="{{ $plan->id }}"><button class="btn btn-sm btn-outline-primary">Mudar para este</button></form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="small text-muted mt-3">A troca vale na hora. Se o plano novo tiver menos grupos, os grupos excedentes ficam pausados.</div>
                </div>
            </div>
        @endunless
    </div>
</div>
@endsection
