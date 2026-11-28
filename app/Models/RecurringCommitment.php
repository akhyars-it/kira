<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringCommitment extends Model
{
    public const KINDS = [
        'utility_bill', 'rent_housing', 'insurance_takaful', 'subscription',
        'bnpl_instalment', 'bnpl_postpaid', 'loan_financing',
    ];

    public const PROVIDERS = [
        'TNB', 'Unifi', 'TikTok PayLater', 'SPayLater', 'Atome', 'Grab PayLater',
        'Boost PayFlex', 'PTPTN', 'Maybank', 'Other',
    ];

    public const BILLING_CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'yearly'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'due_day' => 'integer',
            'total_installments' => 'integer',
            'paid_installments' => 'integer',
            'principal_total_sen' => 'integer',
            'remaining_balance_sen' => 'integer',
            'credit_limit_sen' => 'integer',
            'first_payment_sen' => 'integer',
            'auto_record' => 'boolean',
            'last_paid_date' => 'date:Y-m-d',
        ];
    }

    /**
     * The first instalment of a plan can differ from the rest.
     */
    public function nextPaymentSen(): int
    {
        return $this->paid_installments === 0 && $this->first_payment_sen !== null
            ? $this->first_payment_sen
            : $this->amount_sen;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
