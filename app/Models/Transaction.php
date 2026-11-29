<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    public const IOU_IN = 'in';

    public const IOU_OUT = 'out';

    public const PAYMENT_METHODS = ['qr', 'transfer', 'card', 'cash', 'ewallet', 'auto_debit'];

    public const DEFAULT_NOTE = 'Untitled entry';

    public const NOTE_LIMIT = 255;

    protected $guarded = [];

    /**
     * A description that is always present and fits the column, so every saved row can
     * be backed up and restored.
     */
    public static function normaliseNote(mixed $value): string
    {
        $text = is_scalar($value) ? mb_scrub((string) $value) : '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $text = rtrim(mb_substr($text, 0, self::NOTE_LIMIT));

        return $text === '' ? self::DEFAULT_NOTE : $text;
    }

    protected function merchantOrNote(): Attribute
    {
        return Attribute::set(fn (mixed $value) => self::normaliseNote($value));
    }

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'transacted_on' => 'date:Y-m-d',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function recurringCommitment(): BelongsTo
    {
        return $this->belongsTo(RecurringCommitment::class);
    }

    public function savingsGoal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class);
    }

    public function iou(): BelongsTo
    {
        return $this->belongsTo(Iou::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }
}
