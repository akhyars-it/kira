<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Iou;
use App\Models\RecurringCommitment;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class LedgerBackupService
{
    public const FORMAT_VERSION = 2;

    /**
     * Commitment kinds written by version 1 backups.
     */
    private const LEGACY_KINDS = ['bill' => 'utility_bill', 'bnpl_loan' => 'bnpl_instalment'];

    /**
     * Snapshot keys mapped to their tables, ordered so that parents are inserted first.
     */
    private const TABLES = [
        'accounts' => 'accounts',
        'categories' => 'categories',
        'budgets' => 'budgets',
        'savings_goals' => 'savings_goals',
        'commitments' => 'recurring_commitments',
        'import_batches' => 'import_batches',
        'ious' => 'ious',
        'transactions' => 'transactions',
    ];

    public function __construct(
        private CategoryCatalogService $categories,
        private DatabaseSnapshotService $snapshots,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return DB::transaction(function () {
            $snapshot = [
                'app' => 'kira',
                'version' => self::FORMAT_VERSION,
                'exported_at' => now()->toIso8601String(),
            ];

            foreach (self::TABLES as $key => $table) {
                $snapshot[$key] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
            }

            return $snapshot;
        });
    }

    /**
     * Replace the whole ledger with a snapshot. Nothing changes unless every row is valid.
     *
     * @return array<string, int> Restored row counts keyed by snapshot section.
     *
     * @throws ValidationException
     */
    public function restore(string $json): array
    {
        $rows = $this->validatedRows($json);

        try {
            $this->snapshots->create();
        } catch (Throwable $exception) {
            report($exception);
            $this->fail('Could not save a safety copy of your current data, so nothing was restored.');
        }

        return DB::transaction(function () use ($rows) {
            foreach (array_reverse(self::TABLES) as $table) {
                DB::table($table)->delete();
            }

            $counts = [];

            foreach (self::TABLES as $key => $table) {
                foreach (array_chunk($rows[$key], 50) as $chunk) {
                    DB::table($table)->insert($chunk);
                }

                $counts[$key] = count($rows[$key]);
            }

            // Older backups carry an older category list.
            $this->categories->sync();

            return $counts;
        });
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function validatedRows(string $json): array
    {
        $data = json_decode($json, true);

        if (! is_array($data)
            || ($data['app'] ?? null) !== 'kira'
            || ! in_array($data['version'] ?? null, [1, self::FORMAT_VERSION], true)) {
            $this->fail('This is not a Kira JSON backup.');
        }

        if ($data['version'] === 1) {
            $data = $this->upgradeFromVersionOne($data);
        }

        $data = $this->addAccountGroups($data);
        $data = $this->repairText($data);

        $rules = $this->rules($data);
        $rows = [];

        foreach (array_keys(self::TABLES) as $key) {
            $rows[$key] = $this->validatedSection($key, $data[$key] ?? null, $rules[$key]);
        }

        if ($rows['accounts'] === [] || $rows['categories'] === []) {
            $this->fail('Backup rejected: it needs at least one account and one category.');
        }

        $this->assertUnique(
            array_map(fn (array $row) => ($row['category_id'] ?? 'all').'|'.$row['month'], $rows['budgets']),
            'a category has two budgets for the same month',
        );
        $this->assertUnique(
            array_filter(array_column($rows['transactions'], 'reference_hash')),
            'two transactions share a reference hash',
        );

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function upgradeFromVersionOne(array $data): array
    {
        $data['savings_goals'] = [];
        $data['ious'] = [];

        if (is_array($data['commitments'] ?? null)) {
            $data['commitments'] = array_map(function (mixed $row) {
                if (is_array($row) && is_string($row['kind'] ?? null)) {
                    $row['kind'] = self::LEGACY_KINDS[$row['kind']] ?? $row['kind'];
                }

                return $row;
            }, $data['commitments']);
        }

        return $data;
    }

    /**
     * Backups taken before accounts were grouped get the group their settings imply.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addAccountGroups(array $data): array
    {
        if (is_array($data['accounts'] ?? null)) {
            $data['accounts'] = array_map(function (mixed $row) {
                if (! is_array($row) || isset($row['account_group'])) {
                    return $row;
                }

                $group = Account::groupFor(
                    is_string($row['institution'] ?? null) ? $row['institution'] : null,
                    (bool) ($row['count_in_available_funds'] ?? true),
                );

                return [
                    ...$row,
                    'account_group' => $group,
                    'count_in_available_funds' => $group === 'spending',
                ];
            }, $data['accounts']);
        }

        return $data;
    }

    /**
     * Older builds could save descriptions that the rules below refuse. They are tidied
     * rather than allowed to block the whole restore.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function repairText(array $data): array
    {
        $repair = function (string $section, string $column, callable $fix) use (&$data): void {
            if (! is_array($data[$section] ?? null)) {
                return;
            }

            $data[$section] = array_map(
                fn (mixed $row) => is_array($row) ? [...$row, $column => $fix($row[$column] ?? null)] : $row,
                $data[$section],
            );
        };

        $repair('transactions', 'merchant_or_note', Transaction::normaliseNote(...));
        $repair('import_batches', 'filename', fn (mixed $name) => Str::substr(
            is_string($name) && trim($name) !== '' ? $name : 'Imported statement', 0, 255,
        ));

        return $data;
    }

    /**
     * Validate row by row: wildcard rules grow quadratically on a large ledger.
     *
     * @param  array<string, array<int, mixed>>  $rules
     * @return list<array<string, mixed>>
     */
    private function validatedSection(string $key, mixed $section, array $rules): array
    {
        if (! is_array($section)) {
            $this->fail("Backup rejected: the {$key} section is missing.");
        }

        // Applied to snapshots that predate these columns.
        $defaults = [
            'count_in_available_funds' => true,
            'sort_order' => 0,
            'card_theme' => 'obsidian',
            'billing_cycle' => 'monthly',
            'auto_record' => true,
            'payment_method' => 'qr',
        ];

        $rows = [];

        foreach (array_values($section) as $index => $row) {
            $validator = Validator::make(is_array($row) ? $row : [], $rules);

            if ($validator->fails()) {
                $this->fail("Backup rejected: {$key} row ".($index + 1).'. '.$validator->errors()->first());
            }

            $clean = [];

            // Only known columns are inserted, and every row gets the same set.
            foreach (array_keys($rules) as $column) {
                $clean[$column] = $row[$column] ?? $defaults[$column] ?? null;
            }

            $rows[] = $clean;
        }

        $this->assertUnique(array_column($rows, 'id'), "two {$key} rows share an id");

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, array<int, mixed>>>
     */
    private function rules(array $data): array
    {
        $ids = function (string $key) use ($data): array {
            $section = is_array($data[$key] ?? null) ? $data[$key] : [];

            return array_column(array_filter($section, 'is_array'), 'id');
        };

        $accountId = Rule::in($ids('accounts'));
        $categoryId = Rule::in($ids('categories'));
        $id = ['required', 'integer', 'min:1'];
        $timestamps = ['nullable', 'date'];

        $columns = [
            'accounts' => [
                'name' => ['required', 'string', 'max:255'],
                'type' => ['required', Rule::in(Account::TYPES)],
                'balance_sen' => ['required', 'integer'],
                'credit_limit_sen' => ['nullable', 'integer'],
                'color' => ['required', 'string', 'max:16'],
                'is_archived' => ['required', 'boolean'],
                'institution' => ['nullable', Rule::in(Account::INSTITUTIONS)],
                'count_in_available_funds' => ['boolean'],
                'sort_order' => ['integer'],
                'card_theme' => [Rule::in(Account::CARD_THEMES)],
                'account_group' => ['required', Rule::in(Account::GROUPS)],
            ],
            'categories' => [
                'name' => ['required', 'string', 'max:255'],
                'kind' => ['required', 'in:expense,income'],
                'bucket' => ['required', 'in:needs,wants,savings'],
                'icon' => ['required', 'string', 'max:32'],
                'sort_order' => ['integer'],
            ],
            'budgets' => [
                'category_id' => ['nullable', 'integer', $categoryId],
                'month' => ['required', 'date_format:Y-m'],
                'limit_sen' => ['required', 'integer', 'min:0'],
            ],
            'savings_goals' => [
                'title' => ['required', 'string', 'max:255'],
                'icon' => ['required', Rule::in(SavingsGoal::ICONS)],
                'target_sen' => ['required', 'integer', 'min:1'],
                'saved_sen' => ['required', 'integer', 'min:0'],
                'monthly_target_sen' => ['nullable', 'integer', 'min:1'],
                'deadline' => ['nullable', 'date'],
                'status' => ['required', 'in:active,completed'],
            ],
            'commitments' => [
                'title' => ['required', 'string', 'max:255'],
                'kind' => ['required', Rule::in(RecurringCommitment::KINDS)],
                'account_id' => ['nullable', 'integer', $accountId],
                'category_id' => ['nullable', 'integer', $categoryId],
                'amount_sen' => ['required', 'integer', 'min:1'],
                'due_day' => ['required', 'integer', 'between:1,31'],
                'total_installments' => ['nullable', 'integer', 'min:1'],
                'paid_installments' => ['required', 'integer', 'min:0'],
                'status' => ['required', 'in:active,paused,completed'],
                'last_paid_date' => ['nullable', 'date'],
                'provider' => ['nullable', 'string', 'max:64'],
                'billing_cycle' => [Rule::in(RecurringCommitment::BILLING_CYCLES)],
                'principal_total_sen' => ['nullable', 'integer', 'min:0'],
                'remaining_balance_sen' => ['nullable', 'integer'],
                'credit_limit_sen' => ['nullable', 'integer', 'min:0'],
                'first_payment_sen' => ['nullable', 'integer', 'min:1'],
                'auto_record' => ['boolean'],
            ],
            'import_batches' => [
                'filename' => ['required', 'string', 'max:255'],
                'source_type' => ['required', 'in:csv,pdf,notification'],
                'imported_count' => ['required', 'integer', 'min:0'],
                'skipped_duplicates' => ['required', 'integer', 'min:0'],
            ],
            'ious' => [
                'direction' => ['required', Rule::in(Iou::DIRECTIONS)],
                'person_name' => ['required', 'string', 'max:255'],
                'note' => ['nullable', 'string', 'max:255'],
                'amount_sen' => ['required', 'integer', 'min:1'],
                'account_id' => ['nullable', 'integer', $accountId],
                'occurred_on' => ['required', 'date'],
                'due_on' => ['nullable', 'date'],
                'is_settled' => ['required', 'boolean'],
                'settled_on' => ['nullable', 'date'],
                'settlement_account_id' => ['nullable', 'integer', $accountId],
            ],
            'transactions' => [
                'type' => ['required', 'in:expense,income,transfer,adjustment'],
                'adjustment_flow' => ['nullable', 'required_if:type,adjustment', 'in:in,out'],
                'account_id' => ['required', 'integer', $accountId],
                'to_account_id' => ['nullable', 'integer', $accountId],
                'category_id' => ['nullable', 'integer', $categoryId],
                'recurring_commitment_id' => ['nullable', 'integer', Rule::in($ids('commitments'))],
                'import_batch_id' => ['nullable', 'integer', Rule::in($ids('import_batches'))],
                // Zero has no effect on a balance, and old imports could store it.
                'amount_sen' => ['required', 'integer', 'min:0'],
                'merchant_or_note' => ['required', 'string', 'max:255'],
                'transacted_on' => ['required', 'date'],
                'source' => ['required', 'in:manual,csv_import,pdf_import,notification_parser'],
                'reference_hash' => ['nullable', 'string', 'max:64'],
                'payment_method' => [Rule::in(Transaction::PAYMENT_METHODS)],
                'savings_goal_id' => ['nullable', 'integer', Rule::in($ids('savings_goals'))],
                'iou_id' => ['nullable', 'integer', Rule::in($ids('ious'))],
                'iou_flow' => ['nullable', 'in:in,out'],
                'from_alerted_at' => $timestamps,
                'to_alerted_at' => $timestamps,
            ],
        ];

        return array_map(fn (array $fields) => [
            'id' => $id,
            ...$fields,
            'created_at' => $timestamps,
            'updated_at' => $timestamps,
        ], $columns);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function assertUnique(array $values, string $problem): void
    {
        if (count($values) !== count(array_unique($values))) {
            $this->fail("Backup rejected: {$problem}.");
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['snapshot' => $message]);
    }
}
