<?php

namespace App\Whatsapp;

use App\Exceptions\IntegrationException;
use App\Models\Account;
use App\Models\AccountLog;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\WhatsappInstance;
use App\Services\AccountNotifier;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * "Porteiro" de todos os disparos: decide se um NÚMERO pode enviar agora,
 * com regras configuráveis no painel ADM (ADM → API do WhatsApp → Antiban).
 *
 * Regras: silêncio global, espaçamento entre mensagens do número, limite por hora/dia,
 * aquecimento de número novo, pausa programada após rajada, mesmo produto espaçado
 * entre grupos, pausa automática após falhas/limite da API, "digitando…".
 */
class AntibanPolicy
{
    public function config(): array
    {
        // padrão do config + só o que o ADM salvou (não o cache já mesclado)
        return array_merge((array) config('ofertas.whatsapp.antiban', []), WhatsappApiConfig::savedAntiban());
    }

    public function enabled(): bool
    {
        return (bool) ($this->config()['enabled'] ?? true);
    }

    /** Limite do dia para o número (aquecimento ou limite cheio). */
    public function dailyLimit(WhatsappInstance $instance, ?CarbonInterface $now = null): int
    {
        $c = $this->config();
        if ($instance->daily_limit_override) {
            return (int) $instance->daily_limit_override;
        }
        $max = (int) $c['max_per_day'];
        if (!$c['warmup_enabled'] || $instance->warmup_enabled === false) {
            return $max;
        }
        $day = $this->warmupDay($instance, $now);
        $days = max(1, (int) $c['warmup_days']);
        if ($day >= $days) {
            return $max;
        }
        $start = min($max, (int) $c['warmup_start_per_day']);
        return (int) round($start + ($max - $start) * ($day - 1) / max(1, $days - 1));
    }

    /** Dia do aquecimento (1 = primeiro dia conectado). */
    public function warmupDay(WhatsappInstance $instance, ?CarbonInterface $now = null): int
    {
        $since = $instance->connected_at ?? $instance->created_at ?? now();
        return (int) floor($since->copy()->startOfDay()->diffInDays(($now ?? now())->copy()->startOfDay(), true)) + 1;
    }

    public function sentSince(WhatsappInstance $instance, CarbonInterface $since): int
    {
        return Dispatch::withoutGlobalScopes()->where('whatsapp_instance_id', $instance->id)
            ->where('status', 'sent')->where('sent_at', '>=', $since)->count();
    }

    public function inQuietHours(?CarbonInterface $now = null): bool
    {
        $c = $this->config();
        $start = substr((string) ($c['quiet_start'] ?? ''), 0, 5);
        $end = substr((string) ($c['quiet_end'] ?? ''), 0, 5);
        if ($start === '' || $end === '' || $start === $end) {
            return false;
        }
        $t = ($now ?? now())->format('H:i');
        return $start < $end ? ($t >= $start && $t < $end) : ($t >= $start || $t < $end);
    }

    /**
     * O número pode enviar esta oferta para este grupo agora?
     * @return array{ok: bool, reason: ?string, retry_at: ?CarbonInterface}
     */
    public function check(WhatsappInstance $instance, ?Group $group = null, ?int $productId = null, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $no = fn (string $reason, ?CarbonInterface $retry = null) => ['ok' => false, 'reason' => $reason, 'retry_at' => $retry];

        if ($instance->status !== 'connected') {
            return $no('Número desconectado');
        }
        if (!$this->enabled()) {
            return ['ok' => true, 'reason' => null, 'retry_at' => null];
        }
        $c = $this->config();

        if ($instance->paused_until && $instance->paused_until->gt($now)) {
            return $no('Pausado: ' . ($instance->pause_reason ?: 'proteção antiban'), $instance->paused_until);
        }
        if ($this->inQuietHours($now)) {
            return $no('Horário de silêncio da plataforma (' . $c['quiet_start'] . '–' . $c['quiet_end'] . ')');
        }
        if ($instance->next_send_at && $instance->next_send_at->gt($now)) {
            return $no('Aguardando intervalo entre mensagens do número', $instance->next_send_at);
        }
        if ((int) $c['max_per_hour'] > 0 && $this->sentSince($instance, $now->copy()->subHour()) >= (int) $c['max_per_hour']) {
            return $no('Limite por hora do número atingido (' . $c['max_per_hour'] . ')', $now->copy()->addMinutes(10));
        }
        $limit = $this->dailyLimit($instance, $now);
        if ($this->sentSince($instance, $now->copy()->startOfDay()) >= $limit) {
            $reason = !$instance->daily_limit_override && $limit < (int) $c['max_per_day'] ? "Limite do aquecimento de hoje atingido ({$limit})" : "Limite diário do número atingido ({$limit})";
            return $no($reason, $now->copy()->addDay()->startOfDay());
        }
        if ($productId && $group && (int) $c['same_product_gap_minutes'] > 0) {
            $recent = Dispatch::withoutGlobalScopes()->where('whatsapp_instance_id', $instance->id)
                ->where('product_id', $productId)->where('group_id', '!=', $group->id)->where('status', 'sent')
                ->where('sent_at', '>=', $now->copy()->subMinutes((int) $c['same_product_gap_minutes']))->exists();
            if ($recent) {
                return $no('Mesmo produto enviado há pouco por este número em outro grupo');
            }
        }
        return ['ok' => true, 'reason' => null, 'retry_at' => null];
    }

    /** Reserva o próximo horário do número (espaçamento sorteado). Devolve os segundos até o envio. */
    public function reserve(WhatsappInstance $instance): int
    {
        $c = $this->config();
        $min = max(0, (int) $c['gap_min_seconds']);
        $max = max($min, (int) $c['gap_max_seconds']);
        $gap = $this->enabled() ? random_int($min, $max) : 0;
        $instance->update(['next_send_at' => now()->addSeconds($gap)]);
        return $gap;
    }

    /** Faixa do intervalo do grupo em segundos: [mínimo, máximo] (mínimo + variação sorteada). */
    public function groupIntervalRange(int $groupMinutes): array
    {
        $c = $this->config();
        $base = max(1, (int) ($c['group_interval_floor'] ?? 0), $groupMinutes) * 60;
        $pct = $this->enabled() ? max(0, (int) ($c['group_interval_jitter_pct'] ?? 0)) : 0;
        return [$base, $base + (int) round($base * $pct / 100)];
    }

    /** Intervalo sorteado até o próximo envio do grupo (segundos). */
    public function groupInterval(int $groupMinutes): int
    {
        [$min, $max] = $this->groupIntervalRange($groupMinutes);
        return random_int($min, $max);
    }

    /** Segundos de "digitando…" proporcionais ao tamanho do texto. */
    public function typingSeconds(string $text): int
    {
        $c = $this->config();
        if (!$this->enabled() || empty($c['typing_enabled'])) {
            return 0;
        }
        $cps = max(5, (int) $c['typing_chars_per_second']);
        return (int) min((int) $c['typing_max_seconds'], max(1, ceil(mb_strlen($text) / $cps)));
    }

    public function recordSuccess(WhatsappInstance $instance): void
    {
        $instance->update(['consecutive_failures' => 0]);
        if (!$this->enabled()) {
            return;
        }
        $c = $this->config();
        $size = (int) $c['burst_size'];
        if ($size <= 0) {
            return;
        }
        $key = "antiban:burst:{$instance->id}";
        // uma pausa natural longa zera a contagem da rajada
        $count = (int) Cache::get($key, 0) + 1;
        if ($count >= $size) {
            $minutes = random_int((int) $c['burst_pause_min_minutes'], max((int) $c['burst_pause_min_minutes'], (int) $c['burst_pause_max_minutes']));
            $this->pause($instance, $minutes, "Pausa programada após {$size} mensagens seguidas (antirrobô)", false);
            Cache::forget($key);
            return;
        }
        Cache::put($key, $count, now()->addMinutes(max(1, (int) $c['burst_pause_min_minutes'])));
    }

    public function recordFailure(WhatsappInstance $instance, IntegrationException $e, ?int $httpStatus = null): void
    {
        $c = $this->config();
        $failures = $instance->consecutive_failures + 1;
        $instance->update(['consecutive_failures' => $failures]);
        if (!$this->enabled()) {
            return;
        }
        if ($httpStatus === 429 || $e->httpStatus === 429 || str_contains($e->getMessage(), 'HTTP 429')) {
            if ($e->retryAfter) {
                // a API disse quanto esperar (antiban do wZax): segura o número só esse tempo, sem alarmar o cliente
                $instance->update(['next_send_at' => now()->addSeconds($e->retryAfter + random_int(5, 30)), 'consecutive_failures' => 0]);
                AccountLog::write($instance->account_id, 'info', 'antiban', "Número \"{$instance->name}\": a API pediu para esperar {$e->retryAfter}s ({$e->getMessage()}).");
                return;
            }
            $this->pause($instance, (int) $c['rate_limit_pause_minutes'], 'A API de WhatsApp pediu para diminuir o ritmo (HTTP 429)', true);
            return;
        }
        if ((int) $c['failure_pause_after'] > 0 && $failures >= (int) $c['failure_pause_after']) {
            $this->pause($instance, (int) $c['failure_pause_minutes'], "{$failures} falhas seguidas no envio: " . mb_substr($e->getMessage(), 0, 120), true);
        }
    }

    public function pause(WhatsappInstance $instance, int $minutes, string $reason, bool $notify): void
    {
        $instance->update(['paused_until' => now()->addMinutes(max(1, $minutes)), 'pause_reason' => mb_substr($reason, 0, 255)]);
        AccountLog::write($instance->account_id, $notify ? 'warning' : 'info', 'antiban', "Número \"{$instance->name}\" pausado por {$minutes} min: {$reason}");
        if ($notify && ($account = Account::find($instance->account_id))) {
            app(AccountNotifier::class)->notify($account, 'Envios pausados', "O número \"{$instance->name}\" foi pausado por {$minutes} minutos. Motivo: {$reason}", 'warning', 'antiban-' . $instance->id);
        }
    }

    public function resume(WhatsappInstance $instance): void
    {
        $instance->update(['paused_until' => null, 'pause_reason' => null, 'consecutive_failures' => 0]);
        Cache::forget("antiban:burst:{$instance->id}");
    }

    /** Resumo para o painel do cliente. */
    public function summary(WhatsappInstance $instance): array
    {
        $c = $this->config();
        $limit = $this->dailyLimit($instance);
        return [
            'enabled' => $this->enabled(),
            'warmup' => $c['warmup_enabled'] && $instance->warmup_enabled !== false && $limit < (int) $c['max_per_day'] && !$instance->daily_limit_override,
            'warmup_day' => $this->warmupDay($instance),
            'warmup_days' => (int) $c['warmup_days'],
            'limit_today' => $limit,
            'sent_today' => $this->sentSince($instance, now()->startOfDay()),
            'sent_hour' => $this->sentSince($instance, now()->subHour()),
            'max_per_hour' => (int) $c['max_per_hour'],
            'paused' => $instance->isPaused(),
            'next_send_at' => $instance->next_send_at && $instance->next_send_at->isFuture() ? $instance->next_send_at : null,
            'quiet' => $this->inQuietHours(),
            'quiet_window' => $c['quiet_start'] . '–' . $c['quiet_end'],
        ];
    }

    /** Presets para o painel ADM. */
    public static function presets(): array
    {
        return [
            'conservador' => ['gap_min_seconds' => 90, 'gap_max_seconds' => 240, 'group_interval_floor' => 10, 'group_interval_jitter_pct' => 80, 'same_product_gap_minutes' => 30, 'max_per_hour' => 15, 'max_per_day' => 150, 'burst_size' => 8, 'burst_pause_min_minutes' => 20, 'burst_pause_max_minutes' => 40, 'warmup_days' => 21, 'warmup_start_per_day' => 10],
            'equilibrado' => ['gap_min_seconds' => 45, 'gap_max_seconds' => 150, 'group_interval_floor' => 5, 'group_interval_jitter_pct' => 60, 'same_product_gap_minutes' => 15, 'max_per_hour' => 30, 'max_per_day' => 300, 'burst_size' => 12, 'burst_pause_min_minutes' => 10, 'burst_pause_max_minutes' => 25, 'warmup_days' => 14, 'warmup_start_per_day' => 20],
            'agressivo' => ['gap_min_seconds' => 20, 'gap_max_seconds' => 60, 'group_interval_floor' => 3, 'group_interval_jitter_pct' => 35, 'same_product_gap_minutes' => 5, 'max_per_hour' => 60, 'max_per_day' => 600, 'burst_size' => 25, 'burst_pause_min_minutes' => 5, 'burst_pause_max_minutes' => 12, 'warmup_days' => 7, 'warmup_start_per_day' => 40],
        ];
    }
}
