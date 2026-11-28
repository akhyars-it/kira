<?php

namespace App\Models;

use Database\Factories\IouFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Iou extends Model
{
    /** @use HasFactory<IouFactory> */
    use HasFactory;

    public const DIRECTIONS = ['owed_to_me', 'i_owe'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'occurred_on' => 'date:Y-m-d',
            'due_on' => 'date:Y-m-d',
            'is_settled' => 'boolean',
            'settled_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Which way money moves on the account: lending sends it out and repayment brings
     * it back; borrowing is the reverse.
     */
    public static function flowFor(string $direction, bool $isSettlement): string
    {
        return ($direction === 'i_owe') !== $isSettlement
            ? Transaction::IOU_IN
            : Transaction::IOU_OUT;
    }

    public function flow(bool $isSettlement): string
    {
        return self::flowFor($this->direction, $isSettlement);
    }

    /**
     * The account the money actually moved through, if any. An account noted on an IOU
     * without a ledger entry never had its balance changed.
     */
    public function linkedAccountId(): ?int
    {
        return $this->transactions()->exists() ? $this->account_id : null;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function settlementAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'settlement_account_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
