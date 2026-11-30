<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One captured alert, kept on the device so a missed payment can be diagnosed.
 */
class NotificationLog extends Model
{
    public const UPDATED_AT = null;

    public const RECORDED = 'recorded';

    public const DUPLICATE = 'duplicate';

    public const UNMATCHED = 'unmatched';

    public const PROMO_IGNORED = 'promo_ignored';

    /** A payment whose alert did not say how much; the owner types it in. */
    public const NEEDS_AMOUNT = 'needs_amount';

    /** Only the newest rows are kept. */
    public const KEEP = 30;

    /** Accounted for by a transfer between the owner's accounts. */
    public const PAIRED_TRANSFER = 'paired_transfer';

    /** A card hold that was corrected to the settled amount. */
    public const REPLACED_PREAUTH = 'replaced_preauth';

    /** A payment waiting for approval in the bank's app. */
    public const APPROVAL_PROMPT = 'approval_prompt';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'posted_at_ms' => 'integer',
            'transaction_id' => 'integer',
            'self_transfer' => 'boolean',
        ];
    }
}
