<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    protected $fillable = ['key', 'name', 'active', 'platform_credentials', 'last_collect_at', 'last_collect_status', 'last_collect_error'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'platform_credentials' => 'encrypted:array', 'last_collect_at' => 'datetime'];
    }

    public const SHOPEE = 'shopee';
    public const ML = 'ml';

    protected $hidden = ['platform_credentials'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public static function byKey(string $key): ?self
    {
        return static::where('key', $key)->first();
    }
}
