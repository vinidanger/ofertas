<?php

namespace App\Whatsapp;

use App\Models\AccountOffer;
use App\Models\Group;
use App\Models\WhatsappInstance;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Escolhe QUAL número (admin do grupo) envia a próxima oferta.
 *
 * Só considera números que podem enviar agora (conectado, sem pausa, fora do intervalo,
 * dentro dos limites de hora/dia/aquecimento, sem ter mandado o mesmo produto há pouco).
 * Estratégias:
 *  - rotate:   o número que está há mais tempo sem enviar (divide o volume);
 *  - priority: o primeiro da lista que puder (os outros são reserva).
 */
class SenderPicker
{
    public function __construct(protected AntibanPolicy $antiban)
    {
    }

    /** Números ativos do grupo, na ordem da estratégia. @return Collection<int, WhatsappInstance> */
    public function candidates(Group $group): Collection
    {
        $senders = $group->senders()->withoutGlobalScopes()->wherePivot('active', true)->get();
        // grupos antigos sem lista: usa o número principal
        if ($senders->isEmpty() && $group->whatsapp_instance_id) {
            $main = WhatsappInstance::withoutGlobalScopes()->find($group->whatsapp_instance_id);
            $senders = $main ? collect([$main]) : collect();
        }
        if (($group->sender_strategy ?? 'rotate') === 'rotate') {
            // mais tempo sem enviar primeiro; quem nunca enviou vai na frente
            $senders = $senders->sortBy(fn ($i) => [$i->last_sent_at?->timestamp ?? 0, $i->pivot->priority ?? 1])->values();
        }
        return $senders;
    }

    /**
     * @return array{instance: ?WhatsappInstance, reasons: array<string, string>}
     *   reasons = por que cada número foi pulado (para a linha do tempo e a tela do grupo)
     */
    public function pick(Group $group, ?int $productId = null, bool $skipBusy = true, ?CarbonInterface $now = null, array $exclude = []): array
    {
        $reasons = [];
        foreach ($this->candidates($group) as $instance) {
            if (in_array($instance->id, $exclude, true)) {
                continue;
            }
            if ($skipBusy && $this->isBusy($instance)) {
                $reasons[$instance->name] = 'enviando outra oferta agora';
                continue;
            }
            $check = $this->antiban->check($instance, $group, $productId, $now);
            if ($check['ok']) {
                return ['instance' => $instance, 'reasons' => $reasons];
            }
            $reasons[$instance->name] = $check['reason'];
        }
        return ['instance' => null, 'reasons' => $reasons];
    }

    /** O número já tem uma oferta na fila sendo enviada (nunca 2 envios simultâneos no mesmo número). */
    public function isBusy(WhatsappInstance $instance): bool
    {
        return AccountOffer::withoutGlobalScopes()->where('status', 'queued')
            ->where('whatsapp_instance_id', $instance->id)
            ->where('updated_at', '>=', now()->subMinutes(10))->exists();
    }

    /** Resumo legível dos motivos (ex.: "Número 1: limite diário; Número 2: desconectado"). */
    public static function explain(array $reasons): string
    {
        return collect($reasons)->map(fn ($r, $name) => "{$name}: {$r}")->implode('; ');
    }
}
