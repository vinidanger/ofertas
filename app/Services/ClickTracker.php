<?php

namespace App\Services;

use App\Models\AccountOffer;
use App\Models\Group;
use App\Models\LinkClick;
use App\Models\TrackedLink;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Link rastreável: /r/{código} → registra o clique → redireciona para o link de afiliado.
 * Ignora robôs (a prévia de link do WhatsApp "clica" sozinha) e conta 1 clique por pessoa a cada 24h.
 */
class ClickTracker
{
    protected const BOT_PATTERNS = ['whatsapp', 'facebookexternalhit', 'facebot', 'telegrambot', 'twitterbot', 'slackbot', 'discordbot', 'bot', 'crawler', 'spider', 'preview', 'curl', 'wget', 'python-requests', 'headless'];

    public function wrap(AccountOffer $offer, Group $group, string $targetUrl): string
    {
        $link = TrackedLink::withoutGlobalScopes()->create([
            'account_id' => $offer->account_id,
            'account_offer_id' => $offer->id,
            'group_id' => $group->id,
            'product_id' => $offer->product_id,
            'code' => $this->newCode(),
            'target_url' => $targetUrl,
            'created_at' => now(),
        ]);
        return $link->publicUrl();
    }

    public function isBot(?string $userAgent): bool
    {
        $ua = strtolower((string) $userAgent);
        if ($ua === '') {
            return true;
        }
        foreach (self::BOT_PATTERNS as $pattern) {
            if (str_contains($ua, $pattern)) {
                return true;
            }
        }
        return false;
    }

    /** Registra o clique e devolve o destino (ou null se o código não existe). */
    public function hit(string $code, Request $request): ?string
    {
        $link = TrackedLink::withoutGlobalScopes()->where('code', $code)->first();
        if (!$link) {
            return null;
        }
        $ua = mb_substr((string) $request->userAgent(), 0, 255);
        $bot = $this->isBot($ua);
        $ipHash = hash('sha256', $request->ip() . '|' . config('app.key'));

        $repeated = !$bot && LinkClick::withoutGlobalScopes()
            ->where('tracked_link_id', $link->id)->where('ip_hash', $ipHash)->where('is_bot', false)
            ->where('clicked_at', '>=', now()->subDay())->exists();

        try {
            LinkClick::withoutGlobalScopes()->create([
                'tracked_link_id' => $link->id,
                'account_id' => $link->account_id,
                'group_id' => $link->group_id,
                'ip_hash' => $ipHash,
                'user_agent' => $ua,
                'is_bot' => $bot,
                'clicked_at' => now(),
            ]);
            if (!$bot && !$repeated) {
                $link->increment('clicks');
            }
        } catch (\Throwable $e) {
            report($e); // nunca impede o redirecionamento
        }

        return $link->target_url;
    }

    protected function newCode(): string
    {
        do {
            $code = Str::random(7);
        } while (TrackedLink::withoutGlobalScopes()->where('code', $code)->exists());
        return $code;
    }
}
