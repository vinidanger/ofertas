<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    /** Limites numéricos conhecidos. null/vazio = ilimitado. */
    public const LIMITS = [
        'stores' => 'Lojas conectadas',
        'whatsapp_instances' => 'Números de WhatsApp',
        'groups' => 'Grupos',
        'sends_per_day' => 'Envios por dia',
        'templates' => 'Templates personalizados',
        'watchlist' => 'Produtos na watchlist',
        'members' => 'Membros na conta',
    ];

    /** Recursos liga/desliga. */
    public const FEATURES = [
        'auto_approve' => 'Envio automático (sem aprovação)',
        'reports' => 'Relatórios de conversão',
        'manual_offers' => 'Ofertas manuais por link',
    ];

    protected $fillable = ['name', 'slug', 'description', 'price_monthly', 'limits', 'is_public', 'is_active', 'trial_days', 'sort'];

    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'price_monthly' => 'decimal:2',
        ];
    }

    public function limit(string $key): ?int
    {
        $value = ($this->limits ?? [])[$key] ?? null;
        return ($value === null || $value === '') ? null : (int) $value;
    }

    public function feature(string $key): bool
    {
        return (bool) (($this->limits ?? [])['features'][$key] ?? false);
    }

    public function isFree(): bool
    {
        return (float) $this->price_monthly <= 0;
    }
}
