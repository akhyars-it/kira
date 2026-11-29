<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\NotificationLog;
use App\Models\Transaction;

class NotificationIngestService
{
    /** Android can post the same notification again moments later. */
    private const REPOST_WINDOW_MS = 15_000;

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

        $transaction = $this->record($parsed, $account->id);
        $log['matched_account'] = $account->name;

        return [
            ...$this->finish($log, NotificationLog::RECORDED, 'recorded', 'Notification recorded.'),
            'transaction_id' => $transaction->id,
        ];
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

    private function isRepost(string $text, ?string $package, int $postTimeMs): bool
    {
        return NotificationLog::query()
            ->whereIn('status', [NotificationLog::RECORDED, NotificationLog::NEEDS_AMOUNT])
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
     * The category last used for exactly this merchant, otherwise "Uncategorised".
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

        return $previous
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
