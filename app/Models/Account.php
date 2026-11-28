<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    public const TYPES = ['bank', 'ewallet', 'cash', 'credit'];

    public const INSTITUTIONS = [
        'mae', 'maybank', 'tng', 'bank_islam', 'cimb', 'public_bank', 'rhb', 'hlb', 'gxbank',
        'boost', 'grabpay', 'kwsp', 'asb', 'tabung_haji', 'cash', 'credit', 'other',
    ];

    public const CARD_THEMES = ['obsidian', 'rose_gold', 'glacier', 'midnight', 'emerald'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'balance_sen' => 'integer',
            'credit_limit_sen' => 'integer',
            'is_archived' => 'boolean',
            'count_in_available_funds' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(Transaction::class, 'to_account_id');
    }

    public function recurringCommitments(): HasMany
    {
        return $this->hasMany(RecurringCommitment::class);
    }

    public function ious(): HasMany
    {
        return $this->hasMany(Iou::class);
    }
}
