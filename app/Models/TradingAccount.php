<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Akun trading. Semua nominal dalam sen USD. */
class TradingAccount extends Model
{
    protected $fillable = ['name', 'start_balance', 'opening_balance', 'target_percent', 'max_drawdown_percent'];

    protected function casts(): array
    {
        return [
            'start_balance' => 'integer',
            'opening_balance' => 'integer',
            'target_percent' => 'float',
            'max_drawdown_percent' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    public function balance(): int
    {
        return $this->opening_balance + (int) $this->trades()->sum('pnl');
    }
}
