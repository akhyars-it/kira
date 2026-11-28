<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;

class NotificationIngestService
{
    public function __construct(
        private MalaysianNotificationParserService $parser,
        private TransactionLedgerService $ledger,
    ) {}

    /**
     * Parse notification text and persist a transaction when it matches and is not a duplicate.
     *
     * @return array{status: string, message: string, transaction_id?: int}
     */
    public function ingest(string $rawText, ?string $package = null): array
    {
        $parsed = $this->parser->parse($rawText);

        if ($parsed === null) {
            return [
                'status' => 'unparsed',
                'message' => 'Could not parse notification text.',
            ];
        }

        if (Transaction::where('reference_hash', $parsed['reference_hash'])->exists()) {
            return [
                'status' => 'duplicate',
                'message' => 'Duplicate notification skipped.',
            ];
        }

        $account = $this->resolveAccount($parsed['suggested_account'] ?? null, $package);
        $category = Category::query()
            ->where('kind', $parsed['type'] === 'income' ? 'income' : 'expense')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first()
            ?? Category::query()->orderBy('id')->first();

        if ($account === null || $category === null) {
            return [
                'status' => 'error',
                'message' => 'No account or category available to record the transaction.',
            ];
        }

        $transaction = $this->ledger->record([
            'type' => $parsed['type'],
            'account_id' => $account->id,
            'category_id' => $category->id,
            'amount_sen' => $parsed['amount_sen'],
            'merchant_or_note' => $parsed['merchant_or_note'],
            'transacted_on' => now()->toDateString(),
            'source' => 'notification_parser',
            'payment_method' => $this->parser->paymentMethod($rawText),
            'reference_hash' => $parsed['reference_hash'],
        ]);

        return [
            'status' => 'recorded',
            'message' => 'Notification recorded.',
            'transaction_id' => $transaction->id,
        ];
    }

    /**
     * Match by the sending app's institution first so renamed accounts keep working.
     */
    private function resolveAccount(?string $suggestedName, ?string $package): ?Account
    {
        $packageInstitutions = [
            'my.com.tngdigital.ewallet' => ['tng'],
            'com.maybank2u.life' => ['mae', 'maybank'],
            'com.cimbmalaysia' => ['cimb'],
        ];

        $suggestedInstitutions = [
            'TNG eWallet' => ['tng'],
            'Maybank MAE' => ['mae', 'maybank'],
        ];

        $candidates = [
            ['institution', $packageInstitutions[$package] ?? []],
            ['name', array_filter([$suggestedName])],
            ['institution', $suggestedInstitutions[$suggestedName] ?? []],
            // CIMB alerts fall back to Maybank when no CIMB account exists.
            ['institution', $package === 'com.cimbmalaysia' ? ['mae', 'maybank'] : []],
        ];

        foreach ($candidates as [$column, $values]) {
            if ($values === []) {
                continue;
            }

            $match = Account::query()
                ->where('is_archived', false)
                ->whereIn($column, $values)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($match) {
                return $match;
            }
        }

        return Account::query()
            ->where('is_archived', false)
            ->orderBy('id')
            ->first();
    }
}
