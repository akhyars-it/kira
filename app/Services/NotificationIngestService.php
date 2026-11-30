<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\NotificationLog;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NotificationIngestService
{
    /** Android can post the same notification again moments later. */
    private const REPOST_WINDOW_MS = 15_000;

    /** How far apart the two banks' alerts for one transfer can be. */
    private const PAIR_MINUTES = 15;

    /** How far an alert can be from the transfer already entered for it. */
    private const CONFIRM_MINUTES = 30;

    /** How long after a card hold the settled amount still replaces it. */
    private const PREAUTH_MINUTES = 15;

    private const PETROL_MERCHANTS = '/\b(?:Shell|Petronas|Petron|Caltex|BHP(?:etrol)?)\b/i';

    public function __construct(
        private MalaysianNotificationParserService $parser,
        private TransactionLedgerService $ledger,
    ) {}

    /**
     * Parse a captured alert, record it when it is a new payment, and log the outcome.
     *
     * @return array{status: string, message: string, transaction_id?: int}
     */
    public function ingest(string $rawText, ?string $package = null, ?int $postTimeMs = null): array
    {
        $text = $this->parser->clean($rawText);
        $log = ['package_name' => $package ?: null, 'raw_text' => $text, 'posted_at_ms' => $postTimeMs];

        if ($this->parser->isPromo($text, $package)) {
            return $this->finish($log, NotificationLog::PROMO_IGNORED, 'promo_ignored', 'Promotion ignored.');
        }

        $parsed = $this->parser->parse($text, $package, $postTimeMs);

        if ($parsed === null) {
            return $this->ingestWithoutAmount($log, $text, $package, $postTimeMs);
        }

        $log['amount_sen'] = $parsed['amount_sen'];

        if ($this->isDuplicate($parsed, $text, $package, $postTimeMs)) {
            return $this->finish($log, NotificationLog::DUPLICATE, 'duplicate', 'Duplicate notification skipped.');
        }

        $account = $this->resolveAccount($parsed, $package);

        if ($account === null) {
            return Account::where('is_archived', false)->exists()
                ? $this->finish($log, NotificationLog::UNMATCHED, 'no_account', "No open account for {$parsed['suggested_account']}.")
                : $this->finish($log, NotificationLog::UNMATCHED, 'error', 'No account available to record the transaction.');
        }

        ['transaction' => $transaction, 'outcome' => $outcome] = $this->capture($parsed, $account->id, null, $postTimeMs);
        $log['matched_account'] = $account->name;
        $log['transaction_id'] = $transaction->id;
        $log['self_transfer'] = $outcome === NotificationLog::RECORDED && $parsed['is_self_transfer'];

        return [
            ...$this->finish($log, $outcome, $outcome, match ($outcome) {
                NotificationLog::PAIRED_TRANSFER => 'Merged into a transfer.',
                NotificationLog::REPLACED_PREAUTH => 'Card hold updated to the new amount.',
                default => 'Notification recorded.',
            }),
            'transaction_id' => $transaction->id,
        ];
    }

    /**
     * Account for a parsed alert: as the settled amount of a card hold, as the other
     * end of a transfer already known, as the second half that turns two entries into
     * one transfer, or as a new entry. The outcome is a notification log status.
     *
     * @param  array<string, mixed>  $parsed
     * @return array{transaction: Transaction, outcome: string}
     */
    public function capture(array $parsed, int $accountId, ?int $categoryId = null, ?int $postTimeMs = null): array
    {
        return DB::transaction(function () use ($parsed, $accountId, $categoryId, $postTimeMs) {
            $side = match (true) {
                $parsed['type'] === 'expense' => 'out',
                $parsed['type'] === 'income' || $parsed['adjustment_flow'] === Transaction::IOU_IN => 'in',
                default => null,
            };
            // When the alert happened, as closely as it is known.
            $at = match (true) {
                $postTimeMs !== null => Carbon::createFromTimestampMs($postTimeMs)->setTimezone(config('app.timezone')),
                $parsed['occurred_at'] !== null => Carbon::parse($parsed['occurred_at'], config('app.timezone')),
                default => null,
            };

            $settled = $this->settlePreauth($parsed, $accountId, $at);

            if ($settled !== null) {
                return ['transaction' => $settled, 'outcome' => NotificationLog::REPLACED_PREAUTH];
            }

            $transfer = $side === null ? null : ($this->confirmTransfer($side, $parsed, $accountId, $at)
                ?? $this->pairWithOtherAlert($side, $parsed, $accountId, $at));

            return $transfer !== null
                ? ['transaction' => $transfer, 'outcome' => NotificationLog::PAIRED_TRANSFER]
                : ['transaction' => $this->record($parsed, $accountId, $categoryId), 'outcome' => NotificationLog::RECORDED];
        });
    }

    /**
     * A card hold, such as a petrol pump's, is followed by the real amount. The held
     * entry takes the new figure, once. Alerts without a merchant name are never
     * treated this way, as they cannot be told apart.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function settlePreauth(array $parsed, int $accountId, ?Carbon $at): ?Transaction
    {
        if ($parsed['type'] !== 'expense' || $parsed['payment_method'] !== 'card'
            || in_array($parsed['merchant_or_note'], ['Card payment', 'Samsung Wallet payment', 'Payment'], true)) {
            return null;
        }

        $at ??= now();

        $hold = Transaction::query()
            ->unpairedAlert('out')
            ->where('payment_method', 'card')
            ->where('account_id', $accountId)
            ->whereRaw('lower(merchant_or_note) = ?', [mb_strtolower($parsed['merchant_or_note'])])
            ->whereDate('transacted_on', $parsed['transacted_on'])
            ->whereBetween('created_at', [
                $at->copy()->subMinutes(self::PREAUTH_MINUTES),
                $at->copy()->addMinutes(self::PREAUTH_MINUTES),
            ])
            ->latest('id')
            ->first();

        // A third alert after a settlement is a purchase of its own.
        if ($hold === null || NotificationLog::query()
            ->where('transaction_id', $hold->id)
            ->where('status', NotificationLog::REPLACED_PREAUTH)
            ->exists()) {
            return null;
        }

        return $this->ledger->update($hold, [
            'amount_sen' => $parsed['amount_sen'],
            'reference_hash' => $parsed['reference_hash'],
        ]);
    }

    /**
     * A transfer already in the ledger that has not yet had an alert for this end.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function confirmTransfer(string $side, array $parsed, int $accountId, ?Carbon $at): ?Transaction
    {
        [$accountColumn, $alertColumn] = $side === 'out'
            ? ['account_id', 'from_alerted_at']
            : ['to_account_id', 'to_alerted_at'];

        $transfer = Transaction::query()
            ->where('type', 'transfer')
            ->whereNull('iou_flow')
            ->whereNotNull('to_account_id')
            ->where($accountColumn, $accountId)
            ->whereNull($alertColumn)
            ->where('amount_sen', $parsed['amount_sen'])
            ->whereDate('transacted_on', $parsed['transacted_on'])
            ->when($at, fn ($query) => $query->whereBetween('created_at', [
                $at->copy()->subMinutes(self::CONFIRM_MINUTES),
                $at->copy()->addMinutes(self::CONFIRM_MINUTES),
            ]))
            ->latest('id')
            ->first();

        $transfer?->update([$alertColumn => now()]);

        return $transfer;
    }

    /**
     * The opposite movement of the same amount on another account, close in time, means
     * the owner moved money: the earlier entry becomes the transfer.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function pairWithOtherAlert(string $side, array $parsed, int $accountId, ?Carbon $at): ?Transaction
    {
        $other = Transaction::query()
            ->unpairedAlert($side === 'out' ? 'in' : 'out')
            ->where('account_id', '!=', $accountId)
            ->whereHas('account', fn ($query) => $query->where('is_archived', false))
            ->where('amount_sen', $parsed['amount_sen'])
            ->when(
                $at,
                // The two can fall either side of midnight.
                fn ($query) => $query->whereBetween('created_at', [
                    $at->copy()->subMinutes(self::PAIR_MINUTES),
                    $at->copy()->addMinutes(self::PAIR_MINUTES),
                ]),
                fn ($query) => $query->whereDate('transacted_on', $parsed['transacted_on']),
            )
            ->latest('id')
            ->first();

        if ($other === null) {
            return null;
        }

        [$fromId, $toId] = $side === 'out' ? [$accountId, $other->account_id] : [$other->account_id, $accountId];

        $transfer = $this->ledger->update($other, [
            'type' => 'transfer',
            'account_id' => $fromId,
            'to_account_id' => $toId,
            'category_id' => null,
            'payment_method' => 'transfer',
            'merchant_or_note' => 'Transfer to '.Account::findOrFail($toId)->name,
        ]);
        $transfer->update(['from_alerted_at' => now(), 'to_alerted_at' => now()]);

        // The first alert is now part of the transfer too.
        NotificationLog::where('transaction_id', $transfer->id)->update([
            'status' => NotificationLog::PAIRED_TRANSFER,
            'self_transfer' => false,
        ]);

        return $transfer;
    }

    /**
     * Nothing can be recorded without an amount. A recognised payment is flagged with
     * its account so the owner can enter it in one step.
     *
     * @param  array<string, mixed>  $log
     * @return array{status: string, message: string}
     */
    private function ingestWithoutAmount(array $log, string $text, ?string $package, ?int $postTimeMs): array
    {
        if ($this->parser->isApprovalPrompt($text)) {
            return $this->ingestApprovalPrompt($log, $text, $package, $postTimeMs);
        }

        $payment = $this->parser->paymentWithoutAmount($text, $package);

        if ($payment !== null && $postTimeMs !== null && $this->isRepost($text, $package, $postTimeMs)) {
            return $this->finish($log, NotificationLog::DUPLICATE, 'duplicate', 'Duplicate notification skipped.');
        }

        $account = $payment === null ? null : $this->resolveAccount($payment, $package);

        if ($account === null) {
            return $this->finish($log, NotificationLog::UNMATCHED, 'unparsed', 'Could not parse notification text.');
        }

        $log['matched_account'] = $account->name;

        return $this->finish($log, NotificationLog::NEEDS_AMOUNT, 'needs_amount', 'Payment seen. Enter its amount.');
    }

    /**
     * @param  array<string, mixed>  $log
     * @return array{status: string, message: string}
     */
    private function ingestApprovalPrompt(array $log, string $text, ?string $package, ?int $postTimeMs): array
    {
        if ($postTimeMs !== null && $this->isRepost($text, $package, $postTimeMs)) {
            return $this->finish($log, NotificationLog::DUPLICATE, 'duplicate', 'Duplicate notification skipped.');
        }

        $account = Account::query()
            ->where('is_archived', false)
            ->whereIn('institution', ['mae', 'maybank'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($account === null) {
            return $this->finish($log, NotificationLog::UNMATCHED, 'unparsed', 'Could not parse notification text.');
        }

        $log['matched_account'] = $account->name;

        return $this->finish($log, NotificationLog::APPROVAL_PROMPT, 'approval_prompt', 'Approval prompt. Log it once approved.');
    }

    private function isRepost(string $text, ?string $package, int $postTimeMs): bool
    {
        return NotificationLog::query()
            ->whereIn('status', [
                NotificationLog::RECORDED, NotificationLog::NEEDS_AMOUNT, NotificationLog::PAIRED_TRANSFER,
                NotificationLog::REPLACED_PREAUTH, NotificationLog::APPROVAL_PROMPT,
            ])
            ->where('package_name', $package)
            ->where('raw_text', $text)
            ->whereBetween('posted_at_ms', [$postTimeMs - self::REPOST_WINDOW_MS, $postTimeMs + self::REPOST_WINDOW_MS])
            ->exists();
    }

    /**
     * Save a parsed alert against an account. A category left empty is filled from the
     * merchant's history.
     *
     * @param  array<string, mixed>  $parsed
     */
    public function record(array $parsed, int $accountId, ?int $categoryId = null): Transaction
    {
        $isAdjustment = $parsed['type'] === 'adjustment';

        return $this->ledger->record([
            'type' => $parsed['type'],
            'adjustment_flow' => $parsed['adjustment_flow'],
            'account_id' => $accountId,
            'category_id' => $isAdjustment ? null : ($categoryId ?? $this->categoryFor($parsed['type'], $parsed['merchant_or_note'])),
            'amount_sen' => $parsed['amount_sen'],
            'merchant_or_note' => $parsed['merchant_or_note'],
            'transacted_on' => $parsed['transacted_on'],
            'source' => 'notification_parser',
            'payment_method' => $parsed['payment_method'],
            'reference_hash' => $parsed['reference_hash'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    public function isDuplicate(array $parsed, string $text, ?string $package = null, ?int $postTimeMs = null): bool
    {
        if (Transaction::where('reference_hash', $parsed['reference_hash'])->exists()) {
            return true;
        }

        // The same card alert shown again would otherwise put a hold's amount back.
        if ($parsed['type'] === 'expense' && $parsed['payment_method'] === 'card' && NotificationLog::query()
            ->whereIn('status', [NotificationLog::RECORDED, NotificationLog::REPLACED_PREAUTH])
            ->where('package_name', $package)
            ->where('raw_text', $text)
            ->where('created_at', '>=', now()->subMinutes(self::PREAUTH_MINUTES))
            ->exists()) {
            return true;
        }

        // An alert merged into a transfer leaves no hash of its own. One that prints
        // its time is the same payment whenever the same words come again.
        if ($parsed['has_alert_time'] && NotificationLog::query()
            ->where('status', NotificationLog::PAIRED_TRANSFER)
            ->where('raw_text', $text)
            ->exists()) {
            return true;
        }

        if ($postTimeMs !== null) {
            return $this->isRepost($text, $package, $postTimeMs);
        }

        // Pasted text with no time of its own cannot be told apart from an alert that
        // was already captured that day.
        return ! $parsed['has_alert_time'] && Transaction::query()
            ->where('source', 'notification_parser')
            ->where('type', $parsed['type'])
            ->where('amount_sen', $parsed['amount_sen'])
            ->whereDate('transacted_on', $parsed['transacted_on'])
            ->whereRaw('lower(merchant_or_note) = ?', [mb_strtolower($parsed['merchant_or_note'])])
            ->exists();
    }

    /**
     * The category last used for exactly this merchant. A new petrol station is
     * "Transport" and anything else new is "Uncategorised".
     */
    private function categoryFor(string $type, string $merchant): ?int
    {
        $uncategorised = Category::where('kind', $type)
            ->where('name', CategoryCatalogService::UNCATEGORISED)
            ->value('id');

        $previous = Transaction::query()
            ->where('type', $type)
            ->whereNotNull('category_id')
            ->when($uncategorised, fn ($query) => $query->where('category_id', '!=', $uncategorised))
            ->whereRaw('lower(merchant_or_note) = ?', [mb_strtolower($merchant)])
            ->orderByDesc('transacted_on')
            ->orderByDesc('id')
            ->value('category_id');

        $petrol = $type === 'expense' && preg_match(self::PETROL_MERCHANTS, $merchant)
            ? Category::where('kind', 'expense')->where('name', 'Transport')->value('id')
            : null;

        return $previous
            ?? $petrol
            ?? $uncategorised
            ?? Category::where('kind', $type)->orderBy('sort_order')->orderBy('id')->value('id');
    }

    /**
     * The sending app decides first, then names found in the alert.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function resolveAccount(array $parsed, ?string $package): ?Account
    {
        $source = $this->parser->sourceForPackage($package);
        $fromPackage = $this->parser->describeSource($source);

        // Each is [column, values] matched exactly; "alias" matches part of a name.
        $candidates = [
            ['institution', $fromPackage['institutions'] ?? []],
            ['alias', $fromPackage['aliases'] ?? []],
            ['name', array_filter([$fromPackage['name'] ?? null, $parsed['suggested_account']])],
            ['institution', $parsed['suggested_institutions']],
            // CIMB alerts fall back to Maybank when no CIMB account exists.
            ['institution', $source === 'cimb' ? ['mae', 'maybank'] : []],
        ];

        foreach ($candidates as [$column, $values]) {
            if ($values === []) {
                continue;
            }

            $match = Account::query()
                ->where('is_archived', false)
                ->when(
                    $column === 'alias',
                    fn ($query) => $query->where(function ($query) use ($values) {
                        foreach ($values as $alias) {
                            $query->orWhereRaw('lower(name) like ?', ["%{$alias}%"]);
                        }
                    }),
                    fn ($query) => $query->whereIn($column, $values),
                )
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($match) {
                return $match;
            }
        }

        // A known bank with no account must not be charged to some other account.
        return $source !== null ? null : Account::query()
            ->where('is_archived', false)
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $log
     * @return array{status: string, message: string}
     */
    private function finish(array $log, string $logStatus, string $status, string $message): array
    {
        // One-time codes are of no diagnostic use and should not be kept.
        if (preg_match('/\b(?:TAC|OTP|verification code)\b/i', $log['raw_text'])) {
            $log['raw_text'] = preg_replace('/(?<![\d.,])\d{4,8}(?![\d.,]\d)/', '••••', $log['raw_text']);
        }

        NotificationLog::create([...$log, 'status' => $logStatus]);

        NotificationLog::whereNotIn('id', NotificationLog::orderByDesc('id')->limit(NotificationLog::KEEP)->select('id'))
            ->delete();

        return ['status' => $status, 'message' => $message];
    }
}
