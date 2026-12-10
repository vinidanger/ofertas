<?php

namespace App\Services\Distribution;

use App\Billing\PlanLimits;
use App\Jobs\SendOfferJob;
use App\Models\AccountOffer;
use App\Models\Dispatch;
use App\Models\Group;
use App\Services\Logging\OfferTimeline;

/**
 * A cada minuto: para cada grupo pronto, enfileira a melhor oferta aprovada.
 * Respeita janela de horário, intervalo, máximo por dia do grupo e do plano.
 */
class DispatchScheduler
{
    public function __construct(protected OfferMatcher $matcher, protected PlanLimits $limits, protected \App\Whatsapp\AntibanPolicy $antiban, protected \App\Whatsapp\SenderPicker $picker)
    {
    }

    public function run(): int
    {
        $queued = 0;
        $jitter = (int) config('ofertas.dispatch.jitter_seconds', 120);

        foreach ($this->matcher->eligibleGroups() as $group) {
            /** @var Group $group */
            $account = $group->account;
            $now = now($account->timezone);

            if ($group->next_send_at && $group->next_send_at->isFuture()) {
                continue;
            }
            if (!$this->insideWindow($group, $now)) {
                continue;
            }
            if (!$this->limits->canSendNow($account)) {
                continue;
            }
            $sentToday = Dispatch::withoutGlobalScopes()->where('group_id', $group->id)->where('status', 'sent')->where('sent_at', '>=', now()->startOfDay())->count();
            if ($sentToday >= $group->max_per_day) {
                continue;
            }
            // melhor oferta aprovada + um número do grupo que possa enviá-la agora
            $offer = null;
            $instance = null;
            $reasons = [];
            $candidates = AccountOffer::withoutGlobalScopes()
                ->where('account_id', $account->id)->where('group_id', $group->id)->where('status', 'approved')
                ->orderByDesc('score')->orderBy('id')->limit(10)->get();
            foreach ($candidates as $candidate) {
                $pick = $this->picker->pick($group, $candidate->product_id);
                if ($pick['instance']) {
                    $offer = $candidate;
                    $instance = $pick['instance'];
                    $reasons = $pick['reasons'];
                    break;
                }
                // se nenhum número pode por motivo que não depende do produto, não adianta tentar as outras ofertas
                $productOnly = collect($pick['reasons'])->every(fn ($r) => str_starts_with($r, 'Mesmo produto'));
                if (!$productOnly) {
                    break;
                }
            }
            if (!$offer) {
                continue;
            }

            $offer->update(['status' => 'queued', 'whatsapp_instance_id' => $instance->id]);
            $gap = $this->antiban->reserve($instance);
            $delay = $this->antiban->enabled() ? random_int(0, min(50, max(0, $gap))) : ($jitter > 0 ? random_int(0, $jitter) : 0);
            OfferTimeline::add($offer, 'queued', 'Horário livre no grupo ' . $group->name . ' · vai pelo número ' . $instance->name
                . ($delay ? " (sai em ~{$delay}s)" : '')
                . ($reasons ? ' · pulados: ' . \App\Whatsapp\SenderPicker::explain($reasons) : ''));
            SendOfferJob::dispatch($offer->id)->delay(now()->addSeconds($delay));
            // intervalo do grupo + variação sorteada: nunca a mesma minutagem entre ofertas
            $group->update(['next_send_at' => now()->addSeconds($this->antiban->groupInterval((int) $group->min_interval_minutes) + $delay)]);
            $queued++;
        }
        return $queued;
    }

    /**
     * Situação do próximo envio do grupo, com as MESMAS regras do run(), para o painel.
     * @return array{state: string, label: string, detail: ?string, at: ?\Carbon\CarbonInterface}
     *  state: ready (sai no próximo minuto) | waiting (tem horário) | blocked (depende de ação) | idle (sem oferta)
     */
    public function status(Group $group): array
    {
        $r = fn (string $state, string $label, ?string $detail = null, $at = null) => compact('state', 'label', 'detail', 'at');
        $account = $group->account;
        $now = now($account->timezone);

        if ($group->paused_by_plan) {
            return $r('blocked', 'Pausado pelo limite do plano');
        }
        if (!$group->active) {
            return $r('blocked', 'Grupo inativo');
        }
        $heartbeat = \Illuminate\Support\Facades\Cache::get('scheduler:heartbeat');
        if (!$heartbeat || \Carbon\Carbon::parse($heartbeat)->lt(now()->subMinutes(3))) {
            return $r('blocked', 'Agendador parado', 'O sistema não está processando envios no momento. Avise o suporte.');
        }
        $approved = AccountOffer::withoutGlobalScopes()->where('group_id', $group->id)->where('status', 'approved')->count();
        $queued = AccountOffer::withoutGlobalScopes()->where('group_id', $group->id)->where('status', 'queued')->exists();
        if ($queued) {
            return $r('ready', 'Enviando agora');
        }
        if ($approved === 0) {
            return $r('idle', 'Sem ofertas na fila', $group->auto_approve ? 'Aguardando novas ofertas que combinem com o grupo.' : 'Aprove ofertas para elas entrarem na fila.');
        }
        $fila = $approved . ' ' . ($approved === 1 ? 'oferta' : 'ofertas') . ' na fila';
        if ($group->next_send_at && $group->next_send_at->isFuture()) {
            [$imin, $imax] = $this->antiban->groupIntervalRange((int) $group->min_interval_minutes);
            $faixa = $imax > $imin ? 'Entre ' . round($imin / 60) . ' e ' . round($imax / 60) . ' min (sorteado)' : "A cada {$group->min_interval_minutes} min";
            return $r('waiting', 'Intervalo do grupo', "{$faixa} · {$fila}", $group->next_send_at);
        }
        if (!$this->insideWindow($group, $now)) {
            $start = substr((string) $group->window_start, 0, 5);
            $at = $now->copy()->setTimeFromTimeString($start);
            if ($at->lte($now)) {
                $at->addDay();
            }
            return $r('waiting', 'Fora do horário do grupo', "Envia das {$start} às " . substr((string) $group->window_end, 0, 5) . " · {$fila}", $at);
        }
        if (!$this->limits->canSendNow($account)) {
            return $r('blocked', 'Limite de envios do plano atingido hoje', null, now()->addDay()->startOfDay());
        }
        $sentToday = Dispatch::withoutGlobalScopes()->where('group_id', $group->id)->where('status', 'sent')->where('sent_at', '>=', now()->startOfDay())->count();
        if ($sentToday >= $group->max_per_day) {
            return $r('waiting', 'Máximo do dia atingido', "{$sentToday}/{$group->max_per_day} enviadas hoje", now()->addDay()->startOfDay());
        }
        $pick = $this->picker->pick($group);
        if (!$pick['instance']) {
            // quando o número volta: o menor horário entre os números do grupo
            $retry = null;
            foreach ($this->picker->candidates($group) as $instance) {
                $at = $this->antiban->check($instance, $group)['retry_at'] ?? null;
                if ($at && (!$retry || $at->lt($retry))) {
                    $retry = $at;
                }
            }
            if (!$pick['reasons']) {
                return $r('blocked', 'Nenhum número de WhatsApp no grupo');
            }
            return $r($retry ? 'waiting' : 'blocked', 'Número aguardando o antiban', \App\Whatsapp\SenderPicker::explain($pick['reasons']), $retry);
        }
        return $r('ready', 'Liberado', "Sai no próximo minuto pelo número {$pick['instance']->name} · {$fila}");
    }

    public function insideWindow(Group $group, $now): bool
    {
        $start = substr((string) $group->window_start, 0, 5);
        $end = substr((string) $group->window_end, 0, 5);
        $current = $now->format('H:i');
        if ($start <= $end) {
            return $current >= $start && $current <= $end;
        }
        // janela que vira a noite (ex.: 18:00 → 02:00)
        return $current >= $start || $current <= $end;
    }
}
