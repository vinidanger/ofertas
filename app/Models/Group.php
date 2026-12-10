<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    use BelongsToAccount;

    /** Lojas conectadas da conta (preenchido pelo OfferMatcher, não é coluna). */
    public array $connectedStores = [];

    protected $fillable = ['account_id', 'whatsapp_instance_id', 'sender_strategy', 'template_id', 'template_ids', 'name', 'external_group_id', 'active', 'paused_by_plan', 'window_start', 'window_end', 'min_interval_minutes', 'max_per_day', 'auto_approve', 'track_clicks', 'stores', 'categories', 'niches', 'blacklist', 'min_discount', 'min_rating', 'min_sales', 'min_price', 'max_price', 'min_commission', 'dedup_days', 'last_sent_at', 'next_send_at'];

    protected static function booted(): void
    {
        // mudou o intervalo: o próximo envio já marcado passa a usar o intervalo novo (para mais ou para menos)
        static::saving(function (Group $group) {
            if (!$group->exists || !$group->isDirty('min_interval_minutes') || !$group->next_send_at?->isFuture()) {
                return;
            }
            $floor = (int) (app(\App\Whatsapp\AntibanPolicy::class)->config()['group_interval_floor'] ?? 0);
            $old = max(1, $floor, (int) $group->getOriginal('min_interval_minutes'));
            $new = max(1, $floor, (int) $group->min_interval_minutes);
            $group->next_send_at = $group->next_send_at->copy()->subMinutes($old)->addMinutes($new);
        });
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'paused_by_plan' => 'boolean', 'auto_approve' => 'boolean', 'track_clicks' => 'boolean', 'stores' => 'array', 'template_ids' => 'array', 'categories' => 'array', 'niches' => 'array', 'min_price' => 'decimal:2', 'min_commission' => 'decimal:2', 'blacklist' => 'array', 'min_discount' => 'decimal:2', 'min_rating' => 'decimal:2', 'max_price' => 'decimal:2', 'last_sent_at' => 'datetime', 'next_send_at' => 'datetime'];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class, 'whatsapp_instance_id');
    }

    /** Números (admins do grupo) que podem enviar as ofertas. */
    public function senders(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(WhatsappInstance::class, 'group_senders')
            ->withPivot(['priority', 'active', 'in_group', 'checked_at'])
            ->withTimestamps()
            ->orderBy('group_senders.priority');
    }

    public const STRATEGIES = [
        'rotate' => 'Rodízio: divide entre os números (o que está há mais tempo sem enviar)',
        'priority' => 'Prioridade: usa o 1º e só passa ao próximo quando ele não puder',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    public function acceptsStore(string $storeKey): bool
    {
        return empty($this->stores) || in_array($storeKey, $this->stores, true);
    }
}
