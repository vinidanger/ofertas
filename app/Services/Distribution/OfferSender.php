<?php

namespace App\Services\Distribution;

use App\Contracts\WhatsappGateway;
use App\Exceptions\IntegrationException;
use App\Models\AccountLog;
use App\Models\AccountOffer;
use App\Models\Dispatch;
use App\Models\Group;
use App\Services\AffiliateLinkService;
use App\Services\Catalog\CatalogCollector;
use App\Services\ClickTracker;
use App\Services\Logging\IntegrationLogger;
use App\Services\Logging\OfferTimeline;
use App\Services\MessageFormatter;
use App\Stores\StoreRegistry;
use App\Tenancy\CurrentAccount;

/**
 * Envia UMA oferta para o grupo: revalida preço, gera link do cliente, formata e manda.
 * Cada etapa fica registrada na linha do tempo da oferta e nos logs de integração.
 */
class OfferSender
{
    public function __construct(
        protected StoreRegistry $stores,
        protected AffiliateLinkService $links,
        protected MessageFormatter $formatter,
        protected WhatsappGateway $whatsapp,
        protected CatalogCollector $collector,
        protected ClickTracker $tracker,
        protected \App\Whatsapp\AntibanPolicy $antiban,
        protected \App\Whatsapp\SenderPicker $picker,
    ) {
    }

    public function send(AccountOffer $offer, bool $skipRevalidation = false): Dispatch|false
    {
        $offer->loadMissing('product.store', 'account');
        $group = Group::withoutGlobalScopes()->with('template')->find($offer->group_id);
        if (!$group) {
            $offer->update(['status' => 'failed', 'error' => 'Grupo removido']);
            OfferTimeline::add($offer, 'failed', 'O grupo foi removido.');
            return false;
        }
        $account = $offer->account;

        return CurrentAccount::run($account, fn () => IntegrationLogger::withContext(
            ['account_id' => $account->id, 'account_offer_id' => $offer->id, 'group_id' => $group->id],
            fn () => $this->doSend($offer, $group, $account, $skipRevalidation)
        ));
    }

    protected function doSend(AccountOffer $offer, Group $group, $account, bool $skipRevalidation): Dispatch|false
    {
        $product = $offer->product;

        // 1) revalida preço/estoque
        if (!$skipRevalidation && config('ofertas.dispatch.revalidate_price') && $offer->origin !== 'manual') {
            try {
                $fresh = $this->stores->get($product->store->key)->refresh($product);
                if ($fresh) {
                    $this->collector->upsertProduct($product->store, $fresh);
                    $tolerance = 1 + ((float) config('ofertas.dispatch.price_tolerance_pct', 3) / 100);
                    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
                    if (!$fresh->inStock || $fresh->price > (float) $offer->price * $tolerance) {
                        $reason = !$fresh->inStock ? 'Produto esgotado' : 'Preço subiu de ' . $money($offer->price) . ' para ' . $money($fresh->price);
                        $offer->update(['status' => 'expired', 'error' => $reason]);
                        OfferTimeline::add($offer, 'expired', $reason . '. Não foi enviada.');
                        return false;
                    }
                    OfferTimeline::add($offer, 'revalidated', 'Preço atual na loja: ' . $money($fresh->price));
                    if ($fresh->price < (float) $offer->price) {
                        $offer->price = $fresh->price;
                    }
                }
            } catch (\Throwable $e) {
                // não impede o envio se só a revalidação falhou
                OfferTimeline::add($offer, 'revalidated', 'Não foi possível conferir o preço agora (' . mb_substr($e->getMessage(), 0, 120) . '). Seguiu com o preço da captura.');
            }
        }

        // 2) link de afiliado do cliente
        try {
            $link = $this->links->linkFor($account, $product, 'g' . $group->id);
        } catch (IntegrationException $e) {
            $offer->update(['status' => $e->sessionExpired ? 'approved' : 'failed', 'error' => $e->getMessage()]);
            AccountLog::write($account->id, 'error', 'link', $product->store->name . ': ' . $e->getMessage());
            OfferTimeline::add($offer, 'failed', 'Link de afiliado: ' . $e->getMessage() . ($e->sessionExpired ? ' A oferta volta para a fila quando a loja for reconectada.' : ''));
            return false;
        }
        OfferTimeline::add($offer, 'link', $link);

        // link rastreável (conta cliques) se o grupo usa
        $sendLink = $group->track_clicks ? $this->tracker->wrap($offer, $group, $link) : $link;

        // 3) mensagem + envio
        $caption = $this->formatter->forOffer($offer, $group, $sendLink);
        // número escolhido pelo agendador; no "enviar agora" (sem escolha) o seletor decide aqui
        $instance = $offer->whatsapp_instance_id ? \App\Models\WhatsappInstance::withoutGlobalScopes()->find($offer->whatsapp_instance_id) : null;
        if (!$instance || $instance->status !== 'connected') {
            $pick = $this->picker->pick($group, $product->id, false);
            $instance = $pick['instance'];
            if (!$instance) {
                $why = $pick['reasons'] ? \App\Whatsapp\SenderPicker::explain($pick['reasons']) : 'o grupo não tem número conectado';
                $offer->update(['status' => 'approved', 'whatsapp_instance_id' => null, 'error' => 'Nenhum número pode enviar agora']);
                OfferTimeline::add($offer, 'queued', "Nenhum número do grupo pode enviar agora ({$why}). A oferta continua na fila.");
                return false;
            }
            $offer->whatsapp_instance_id = $instance->id;
        }
        if (!$instance->external_instance_id) {
            $offer->update(['status' => 'approved', 'error' => 'WhatsApp do grupo não conectado']);
            OfferTimeline::add($offer, 'failed', 'O número de WhatsApp do grupo não está conectado. A oferta continua na fila.');
            return false;
        }
        // antiban: número pausado (falhas, limite da API, pausa programada) -> volta para a fila
        if ($instance->isPaused() && $this->antiban->enabled()) {
            $offer->update(['status' => 'approved', 'error' => null, 'whatsapp_instance_id' => null]);
            OfferTimeline::add($offer, 'queued', 'Número pausado pelo antiban (' . $instance->pause_reason . '). Volta a sair depois de ' . $instance->paused_until->format('H:i') . '.');
            return false;
        }

        // "digitando…" proporcional ao texto (ritmo humano)
        if ($typing = $this->antiban->typingSeconds($caption)) {
            try {
                $this->whatsapp->sendTyping($instance->external_instance_id, $group->external_group_id, $typing * 1000);
            } catch (\Throwable) {
                // "digitando" é opcional; falha aqui não impede o envio
            }
            if (!app()->runningUnitTests()) {
                sleep($typing);
            }
        }

        $tried = [];
        while (true) {
            try {
                $messageId = $product->image_url
                    ? $this->whatsapp->sendImage($instance->external_instance_id, $group->external_group_id, $product->image_url, $caption)
                    : $this->whatsapp->sendText($instance->external_instance_id, $group->external_group_id, $caption);
                break;
            } catch (IntegrationException $e) {
                $tried[] = $instance->id;
                if ($e->retryAfter) {
                    $this->antiban->recordFailure($instance, $e, 429);
                    $offer->update(['status' => 'approved', 'error' => null, 'affiliate_url' => $link, 'whatsapp_instance_id' => null]);
                    OfferTimeline::add($offer, 'queued', "O número {$instance->name}: a API pediu para esperar {$e->retryAfter}s (antiban). A oferta volta para a fila e pode sair por outro número.");
                    return false;
                }
                $this->antiban->recordFailure($instance, $e, preg_match('/HTTP (\d{3})/', $e->getMessage(), $m) ? (int) $m[1] : null);
                // outro admin do grupo pode enviar? tenta uma vez por número
                $next = $this->picker->pick($group, $product->id, false, null, $tried)['instance'];
                if ($next && $next->external_instance_id) {
                    OfferTimeline::add($offer, 'failed', "Número {$instance->name} falhou ({$e->getMessage()}). Tentando pelo número {$next->name}.");
                    AccountLog::write($account->id, 'warning', 'whatsapp', "Número {$instance->name} falhou no grupo {$group->name}; a oferta saiu por outro número. Erro: " . $e->getMessage());
                    $instance = $next;
                    continue;
                }
                $failure = $e;
                break;
            }
        }
        if (isset($failure)) {
            $e = $failure;
            $offer->update(['status' => 'failed', 'error' => $e->getMessage(), 'affiliate_url' => $link]);
            Dispatch::updateOrCreate(['account_offer_id' => $offer->id, 'group_id' => $group->id], ['product_id' => $product->id, 'whatsapp_instance_id' => $instance->id, 'status' => 'failed', 'error' => $e->getMessage(), 'sent_at' => now()]);
            AccountLog::write($account->id, 'error', 'whatsapp', "Falha ao enviar para {$group->name}: " . $e->getMessage());
            OfferTimeline::add($offer, 'failed', "WhatsApp ({$group->name}): " . $e->getMessage());
            return false;
        }

        $dispatch = Dispatch::updateOrCreate(['account_offer_id' => $offer->id, 'group_id' => $group->id], [
            'product_id' => $product->id,
            'whatsapp_instance_id' => $instance->id,
            'error' => null,
            'status' => 'sent',
            'provider_message_id' => $messageId ?: null,
            'sent_at' => now(),
        ]);
        $offer->update(['status' => 'sent', 'whatsapp_instance_id' => $instance->id, 'affiliate_url' => $link, 'caption_sent' => $caption, 'error' => null, 'price' => $offer->price]);
        $group->update(['last_sent_at' => now()]);
        $instance->update(['last_sent_at' => now()]);
        $this->antiban->recordSuccess($instance);
        OfferTimeline::add($offer, 'sent', "Grupo {$group->name} pelo número {$instance->name}" . ($messageId ? " (mensagem {$messageId})" : ''));

        return $dispatch;
    }
}
