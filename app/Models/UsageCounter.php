<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageCounter extends Model
{
    public $timestamps = false;

    protected $fillable = ['account_id', 'metric', 'period', 'value'];

    protected function casts(): array
    {
        return ['period' => 'date'];
    }
}
