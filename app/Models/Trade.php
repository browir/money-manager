<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu catatan jurnal. side null = penyesuaian saldo (tidak dihitung sebagai hasil trading). */
class Trade extends Model
{
    public const SIDES = ['buy', 'sell'];

    /** Batas nominal (sen USD). */
    public const MAX = 99999999999;

    protected $fillable = ['trading_account_id', 'side', 'pnl', 'pair', 'reason', 'evaluation', 'traded_on'];

    protected function casts(): array
    {
        return [
            'pnl' => 'integer',
            'trading_account_id' => 'integer',
            'traded_on' => 'immutable_date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->trading_account_id,
            'side' => $this->side,
            'pnl' => $this->pnl,
            'pair' => $this->pair,
            'reason' => $this->reason,
            'evaluation' => $this->evaluation,
            'traded_on' => $this->traded_on->toDateString(),
        ];
    }
}
