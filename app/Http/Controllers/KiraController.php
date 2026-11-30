<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Iou;
use App\Models\NotificationLog;
use App\Models\RecurringCommitment;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Services\HealthScoreService;
use App\Services\LedgerBackupService;
use App\Services\MalaysianNotificationParserService;
use App\Services\NotificationIngestService;
use App\Services\SelfTransferKeywords;
use App\Services\StatementCsvImportService;
use App\Services\TransactionLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KiraController extends Controller
{
    private const LEDGER_LIMIT = 400;

    public function index(HealthScoreService $health): Response
    {
        $currentMonth = now()->format('Y-m');

        $monthAgg = Transaction::query()
            ->whereYear('transacted_on', now()->year)
            ->whereMonth('transacted_on', now()->month)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount_sen ELSE 0 END), 0) as income_sen,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_sen ELSE 0 END), 0) as expense_sen
            ")
            ->first();

        $categorySpendSen = Transaction::query()
            ->where('type', 'expense')
            ->whereYear('transacted_on', now()->year)
            ->whereMonth('transacted_on', now()->month)
            ->whereNotNull('category_id')
            ->selectRaw('category_id, COALESCE(SUM(amount_sen), 0) as total_sen')
            ->groupBy('category_id')
            ->pluck('total_sen', 'category_id')
            ->map(fn ($total) => (int) $total);

        return Inertia::render('Kira/Index', [
            'accounts' => Account::query()
                ->where('is_archived', false)
                ->withCount(['transactions', 'incomingTransfers'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'accountMonthStats' => $this->accountStats(onlyThisMonth: true),
            'accountAllTimeStats' => $this->accountStats(onlyThisMonth: false),
            'categories' => Category::query()
                ->orderBy('kind')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'kind', 'bucket', 'icon', 'sort_order']),
            'availableFundsSen' => (int) Account::query()
                ->where('is_archived', false)
                ->where('account_group', 'spending')
                ->where('count_in_available_funds', true)
                ->sum('balance_sen'),
            'savingsTotalSen' => (int) Account::query()
                ->where('is_archived', false)
                ->where('account_group', 'savings')
                ->sum('balance_sen'),
            'healthScore' => $health->compute(),
            'commitments' => RecurringCommitment::query()
                ->orderBy('due_day')
                ->orderBy('id')
                ->get(),
            'goals' => SavingsGoal::query()
                ->orderBy('status')
                ->orderBy('id')
                ->get(),
            'ious' => Iou::query()
                ->with(['account:id,name,is_archived', 'settlementAccount:id,name'])
                ->withCount('transactions')
                ->orderBy('is_settled')
                ->orderByDesc('occurred_on')
                ->orderByDesc('id')
                ->get(),
            'transactions' => Transaction::query()
                ->with([
                    'account:id,name',
                    'toAccount:id,name',
                    'category:id,name,icon',
                ])
                ->orderByDesc('transacted_on')
                ->orderByDesc('id')
                ->limit(self::LEDGER_LIMIT)
                ->get([
                    'id',
                    'type',
                    'account_id',
                    'to_account_id',
                    'category_id',
                    'recurring_commitment_id',
                    'savings_goal_id',
                    'iou_id',
                    'iou_flow',
                    'adjustment_flow',
                    'amount_sen',
                    'merchant_or_note',
                    'transacted_on',
                    'source',
                    'payment_method',
                ]),
            'ledgerLimit' => self::LEDGER_LIMIT,
            'monthSummary' => [
                'income_sen' => (int) ($monthAgg->income_sen ?? 0),
                'expense_sen' => (int) ($monthAgg->expense_sen ?? 0),
            ],
            'currentMonth' => $currentMonth,
            'budgets' => Budget::query()
                ->where('month', $currentMonth)
                ->get(['id', 'category_id', 'month', 'limit_sen']),
            'categorySpendSen' => (object) $categorySpendSen->all(),
            'notificationLogs' => NotificationLog::query()
                ->orderByDesc('id')
                ->limit(NotificationLog::KEEP)
                ->get([
                    'id', 'package_name', 'raw_text', 'status', 'matched_account', 'amount_sen',
                    'transaction_id', 'self_transfer', 'created_at',
                ]),
            'selfTransferKeywords' => app(SelfTransferKeywords::class)->all(),
            'importBatches' => ImportBatch::query()
                ->orderByDesc('id')
                ->limit(5)
                ->get([
                    'id',
                    'filename',
                    'source_type',
                    'imported_count',
                    'skipped_duplicates',
                    'created_at',
                ]),
        ]);
    }

    public function storeTransaction(Request $request, TransactionLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:expense,income,transfer'],
            'account_id' => ['required', $this->openAccount()],
            'to_account_id' => ['nullable', 'required_if:type,transfer', 'exclude_unless:type,transfer', 'different:account_id', $this->openAccount()],
            'category_id' => ['nullable', 'required_unless:type,transfer', 'exists:categories,id'],
            'recurring_commitment_id' => ['nullable', 'exists:recurring_commitments,id'],
            'amount_sen' => ['required', 'integer', 'min:1'],
            'merchant_or_note' => ['required', 'string', 'max:255'],
            'transacted_on' => ['required', 'date'],
            'payment_method' => ['sometimes', 'required', Rule::in(Transaction::PAYMENT_METHODS)],
            // The captured alert this entry answers, so it is not offered again.
            'notification_log_id' => ['nullable', 'integer'],
            // Charges or interest taken from the source account on top of a transfer.
            'fee_sen' => ['exclude_unless:type,transfer', 'nullable', 'integer', 'min:0'],
            'fee_category_id' => [
                'exclude_unless:type,transfer',
                'nullable',
                Rule::exists('categories', 'id')->where('kind', 'expense'),
            ],
        ], [
            'fee_sen.integer' => 'Enter the charges as an amount such as 1.50.',
        ], [
            'account_id' => 'account',
            'to_account_id' => 'destination account',
            'category_id' => 'category',
            'amount_sen' => 'amount',
            'merchant_or_note' => 'merchant or note',
            'transacted_on' => 'date',
            'fee_sen' => 'charges',
            'fee_category_id' => 'charges category',
        ]);

        $feeSen = (int) ($data['fee_sen'] ?? 0);
        $feeCategoryId = $data['fee_category_id'] ?? null;
        $logId = $data['notification_log_id'] ?? null;
        unset($data['fee_sen'], $data['fee_category_id'], $data['notification_log_id']);

        $merged = DB::transaction(function () use ($data, $ledger, $feeSen, $feeCategoryId, $logId) {
            $transaction = $ledger->record([
                ...$data,
                'source' => 'manual',
                'to_account_id' => $data['type'] === 'transfer' ? $data['to_account_id'] : null,
                'category_id' => $data['type'] === 'transfer' ? null : ($data['category_id'] ?? null),
                'recurring_commitment_id' => $data['recurring_commitment_id'] ?? null,
            ]);

            if ($feeSen > 0) {
                $ledger->record([
                    'type' => 'expense',
                    'account_id' => $data['account_id'],
                    'category_id' => $feeCategoryId ?? $this->defaultFeeCategoryId(),
                    'amount_sen' => $feeSen,
                    'merchant_or_note' => Str::substr('Charges: '.$data['merchant_or_note'], 0, 255),
                    'transacted_on' => $data['transacted_on'],
                    'source' => 'manual',
                    'payment_method' => 'transfer',
                ]);
            }

            if ($logId !== null) {
                NotificationLog::whereKey($logId)
                    // Wallet alerts captured by older versions are still "unmatched".
                    ->whereIn('status', [
                        NotificationLog::NEEDS_AMOUNT, NotificationLog::UNMATCHED, NotificationLog::APPROVAL_PROMPT,
                    ])
                    ->update([
                        'status' => $data['type'] === 'transfer' ? NotificationLog::PAIRED_TRANSFER : NotificationLog::RECORDED,
                        'amount_sen' => $data['amount_sen'],
                        'transaction_id' => $transaction->id,
                    ]);
            }

            return $transaction->replacedBankAlert;
        });

        return back()->with('status', match (true) {
            $merged => 'Merged with recent bank alert',
            $feeSen > 0 => 'Transfer and charges recorded.',
            default => 'Transaction recorded.',
        });
    }

    public function updateTransaction(
        Request $request,
        Transaction $transaction,
        TransactionLedgerService $ledger,
    ): RedirectResponse {
        $isIou = $transaction->iou_flow !== null;
        // Entries tied to an IOU, bill or goal, and adjustments, keep their type.
        $convertible = ! $isIou
            && $transaction->recurring_commitment_id === null
            && $transaction->savings_goal_id === null
            && $transaction->type !== 'adjustment';
        $type = $request->validate([
            'type' => ['sometimes', 'required', Rule::in($convertible ? ['expense', 'income', 'transfer'] : [$transaction->type])],
        ])['type'] ?? $transaction->type;
        $isConverting = $type !== $transaction->type;
        $isTransfer = $type === 'transfer' && ! $isIou;
        $needsCategory = in_array($type, ['income', 'expense'], true);
        // An entry may stay on an account that has since been archived.
        $account = fn (?int $current) => Rule::exists('accounts', 'id')->where(
            fn ($query) => $query->where('is_archived', false)->orWhere('id', $current),
        );

        $data = $request->validate([
            'account_id' => ['required', 'integer', $account($transaction->account_id)],
            'category_id' => [
                Rule::excludeIf(! $needsCategory),
                // Some bill payments were saved without one.
                Rule::requiredIf($isConverting || $transaction->category_id !== null),
                'nullable',
                Rule::exists('categories', 'id')->where('kind', $type),
            ],
            'amount_sen' => ['required', 'integer', 'min:1'],
            'merchant_or_note' => ['required', 'string', 'max:255'],
            'transacted_on' => ['required', 'date'],
            'payment_method' => ['sometimes', 'required', Rule::in(Transaction::PAYMENT_METHODS)],
        ], [], [
            'account_id' => 'account',
            'to_account_id' => 'destination account',
            'category_id' => 'category',
            'amount_sen' => 'amount',
            'merchant_or_note' => 'merchant or note',
            'transacted_on' => 'date',
        ]);

        if ($isTransfer && ($isConverting || $transaction->to_account_id !== null)) {
            $destination = $request->validate([
                'to_account_id' => ['required', 'integer', 'different:account_id', $account($transaction->to_account_id)],
            ], [], ['to_account_id' => 'destination account']);
            $data['to_account_id'] = (int) $destination['to_account_id'];
        }

        if ($isIou && ((int) $data['amount_sen'] !== $transaction->amount_sen
            || (int) $data['account_id'] !== $transaction->account_id)) {
            throw ValidationException::withMessages([
                'amount_sen' => 'To change the amount or account of an IOU entry, delete the IOU and add it again.',
            ]);
        }

        if ($isConverting) {
            $data['type'] = $type;
            $data[$isTransfer ? 'category_id' : 'to_account_id'] = null;
        }

        $ledger->update($transaction, $data);

        return back()->with('status', 'Transaction updated.');
    }

    public function destroyTransaction(Transaction $transaction, TransactionLedgerService $ledger): RedirectResponse
    {
        $ledger->reverseAndDelete($transaction);

        return back()->with('status', 'Transaction deleted and balance reversed.');
    }

    public function storeAccount(Request $request, TransactionLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            ...$this->accountRules(),
            'funding_mode' => ['sometimes', 'required', 'in:new_money,split_transfer'],
            'opening_balance_sen' => ['required', 'integer', Rule::when(
                $request->input('funding_mode') === 'split_transfer',
                ['min:1'],
            )],
            'source_account_id' => ['required_if:funding_mode,split_transfer', 'nullable', $this->openAccount()],
        ], [], [
            'opening_balance_sen' => 'opening balance',
            'source_account_id' => 'source account',
        ]);

        $isSplit = ($data['funding_mode'] ?? 'new_money') === 'split_transfer';

        DB::transaction(function () use ($data, $isSplit, $ledger) {
            $account = Account::create([
                ...collect($this->withAccountGroup($data))->except(['funding_mode', 'opening_balance_sen', 'source_account_id'])->all(),
                'balance_sen' => $isSplit ? 0 : $data['opening_balance_sen'],
                'sort_order' => $data['sort_order'] ?? ((int) Account::max('sort_order')) + 1,
            ]);

            if ($isSplit) {
                $ledger->record([
                    'type' => 'transfer',
                    'account_id' => $data['source_account_id'],
                    'to_account_id' => $account->id,
                    'category_id' => null,
                    'amount_sen' => $data['opening_balance_sen'],
                    'merchant_or_note' => 'Opening transfer to '.$account->name,
                    'merge_alerts' => false,
                    'transacted_on' => now()->toDateString(),
                    'source' => 'manual',
                ]);
            }
        });

        return back()->with('status', 'Account added.');
    }

    public function reorderAccounts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', $this->openAccount()],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $position => $id) {
                Account::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return back();
    }

    public function updateAccount(Request $request, Account $account): RedirectResponse
    {
        $account->update($this->withAccountGroup($request->validate($this->accountRules()), $account));

        return back()->with('status', 'Account updated.');
    }

    public function destroyAccount(Request $request, Account $account): RedirectResponse
    {
        $request->validate(['confirm' => ['sometimes', 'boolean']]);

        $hasHistory = $account->transactions()->exists() || $account->incomingTransfers()->exists();

        if ($hasHistory && ! $request->boolean('confirm')) {
            throw ValidationException::withMessages([
                'account' => 'This account has transactions. Confirm to archive it and keep its history.',
            ]);
        }

        DB::transaction(function () use ($account, $hasHistory) {
            $account->recurringCommitments()->update(['account_id' => null]);

            // Deleting the row would cascade away ledger history and strand transfer balances.
            $hasHistory ? $account->update(['is_archived' => true]) : $account->delete();
        });

        return back()->with('status', $hasHistory ? 'Account archived. Its history is kept.' : 'Account deleted.');
    }

    public function adjustAccount(Request $request, Account $account, TransactionLedgerService $ledger): RedirectResponse
    {
        abort_if($account->is_archived, 404);

        $data = $request->validate([
            'balance_sen' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['balance_sen' => 'balance']);

        $transaction = $ledger->adjustBalance($account, (int) $data['balance_sen'], $data['note'] ?? null);

        return back()->with('status', $transaction ? 'Balance adjusted.' : 'Balance already matches.');
    }

    public function parseNotification(
        Request $request,
        MalaysianNotificationParserService $parser,
        NotificationIngestService $ingest,
    ): RedirectResponse {
        $data = $request->validate([
            'raw_text' => ['required', 'string', 'max:5000'],
            'account_id' => ['required', $this->openAccount()],
            'category_id' => ['nullable', 'exists:categories,id'],
            'package' => ['nullable', 'string', 'max:255'],
        ]);

        if ($parser->isPromo($data['raw_text'], $data['package'] ?? null)) {
            return back()->withErrors([
                'raw_text' => 'This looks like a promotion, so nothing was recorded.',
            ]);
        }

        $parsed = $parser->parse($data['raw_text'], $data['package'] ?? null);

        if ($parsed === null) {
            return back()->withErrors([
                'raw_text' => 'Could not find a payment in this text. Add it as a transaction instead.',
            ]);
        }

        if ($ingest->isDuplicate($parsed, $parser->clean($data['raw_text']))) {
            return back()->withErrors([
                'raw_text' => 'This notification looks like a duplicate and was skipped.',
            ]);
        }

        // A category chosen for the wrong direction is replaced by the automatic one.
        $categoryId = Category::query()
            ->where('kind', $parsed['type'])
            ->whereKey($data['category_id'] ?? null)
            ->value('id');

        $outcome = $ingest->capture($parsed, (int) $data['account_id'], $categoryId)['outcome'];

        return back()->with('status', match (true) {
            $outcome === NotificationLog::PAIRED_TRANSFER => 'Merged into a transfer.',
            $outcome === NotificationLog::REPLACED_PREAUTH => 'Card hold updated to the new amount.',
            $parsed['is_self_transfer'] => 'Recorded. This looks like your own transfer: edit it to make it a Transfer.',
            default => 'Notification parsed and recorded.',
        });
    }

    public function importCsv(Request $request, StatementCsvImportService $importer): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required_without:csv_text', 'nullable', 'file', 'mimes:csv,txt'],
            'csv_text' => ['required_without:file', 'nullable', 'string'],
            'account_id' => ['required', $this->openAccount()],
            'category_id' => ['required', 'exists:categories,id'],
        ]);

        $file = $request->file('file');
        $pastedPath = null;

        // Android WebView has no file picker, so statements can also be pasted as text.
        if ($file === null) {
            $pastedPath = tempnam(sys_get_temp_dir(), 'kira-csv-');
            file_put_contents($pastedPath, $data['csv_text']);
        }

        try {
            $batch = $importer->import(
                $file?->getRealPath() ?? $pastedPath,
                $file?->getClientOriginalName() ?? 'Pasted statement '.now()->format('Y-m-d H:i'),
                (int) $data['account_id'],
                (int) $data['category_id'],
            );
        } finally {
            if ($pastedPath !== null) {
                @unlink($pastedPath);
            }
        }

        return back()->with(
            'status',
            "Imported {$batch->imported_count} rows ({$batch->skipped_duplicates} duplicates skipped).",
        );
    }

    public function saveSelfTransferKeywords(Request $request, SelfTransferKeywords $keywords): RedirectResponse
    {
        $data = $request->validate(['keywords' => ['present', 'nullable', 'string', 'max:500']]);

        $keywords->save((string) $data['keywords']);

        return back()->with('status', 'Self-transfer keywords saved.');
    }

    public function storeCommitment(Request $request): RedirectResponse
    {
        $commitment = new RecurringCommitment([
            'paid_installments' => 0,
            'status' => 'active',
            ...$request->validate($this->commitmentRules()),
        ]);

        $this->saveCommitment($commitment);

        return back()->with('status', 'Commitment added.');
    }

    public function updateCommitment(Request $request, RecurringCommitment $commitment): RedirectResponse
    {
        $commitment->fill($request->validate($this->commitmentRules()));

        $this->saveCommitment($commitment);

        return back()->with('status', 'Commitment updated.');
    }

    public function payCommitment(
        Request $request,
        RecurringCommitment $commitment,
        TransactionLedgerService $ledger,
    ): RedirectResponse {
        $data = $request->validate([
            'account_id' => ['nullable', $this->openAccount()],
        ]);

        if ($commitment->status !== 'active') {
            throw ValidationException::withMessages([
                'commitment' => "This commitment is {$commitment->status}.",
            ]);
        }

        $account = null;

        if ($commitment->auto_record) {
            $account = Account::query()
                ->where('is_archived', false)
                ->find($data['account_id'] ?? $commitment->account_id)
                ?? Account::query()->where('is_archived', false)->orderBy('sort_order')->orderBy('id')->first();

            if ($account === null) {
                throw ValidationException::withMessages(['account_id' => 'Add an account first.']);
            }
        }

        $transaction = $ledger->payCommitment($commitment, $account, now()->toDateString());

        return back()->with('status', $transaction ? 'Payment recorded.' : 'Marked as paid. Nothing was added to the ledger.');
    }

    public function destroyCommitment(RecurringCommitment $commitment): RedirectResponse
    {
        $commitment->delete();

        return back()->with('status', 'Commitment deleted. Past payments stay in the ledger.');
    }

    public function toggleCommitment(RecurringCommitment $commitment): RedirectResponse
    {
        if ($commitment->status === 'completed') {
            return back();
        }

        $commitment->update([
            'status' => $commitment->status === 'active' ? 'paused' : 'active',
        ]);

        $label = $commitment->status === 'paused' ? 'paused' : 'resumed';

        return back()->with('status', "Commitment {$label}.");
    }

    public function storeBudget(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // A null category is the overall "All spending" cap.
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('kind', 'expense')],
            'limit_sen' => ['required', 'integer', 'min:0'],
        ], [], ['limit_sen' => 'limit']);

        Budget::updateOrCreate(
            [
                'category_id' => $validated['category_id'] ?? null,
                'month' => now()->format('Y-m'),
            ],
            [
                'limit_sen' => $validated['limit_sen'],
            ],
        );

        return back()->with('status', 'Budget updated.');
    }

    public function destroyBudget(Budget $budget): RedirectResponse
    {
        $budget->delete();

        return back()->with('status', 'Budget cleared.');
    }

    public function storeGoal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['required', Rule::in(SavingsGoal::ICONS)],
            'target_sen' => ['required', 'integer', 'min:1'],
            'saved_sen' => ['nullable', 'integer', 'min:0'],
            'monthly_target_sen' => ['nullable', 'integer', 'min:1'],
            'deadline' => ['nullable', 'date'],
        ], [], [
            'target_sen' => 'target',
            'saved_sen' => 'saved amount',
            'monthly_target_sen' => 'monthly target',
        ]);

        $savedSen = (int) ($data['saved_sen'] ?? 0);

        SavingsGoal::create([
            ...$data,
            'saved_sen' => $savedSen,
            'status' => $savedSen >= $data['target_sen'] ? 'completed' : 'active',
        ]);

        return back()->with('status', 'Goal added.');
    }

    public function contributeGoal(
        Request $request,
        SavingsGoal $goal,
        TransactionLedgerService $ledger,
    ): RedirectResponse {
        $data = $request->validate([
            'amount_sen' => ['required', 'integer', 'min:1'],
            'from_account_id' => ['nullable', 'required_with:to_account_id', $this->openAccount()],
            'to_account_id' => ['nullable', 'required_with:from_account_id', 'different:from_account_id', $this->openAccount()],
        ], [], [
            'amount_sen' => 'amount',
            'from_account_id' => 'source account',
            'to_account_id' => 'destination account',
        ]);

        $ledger->contributeToGoal(
            $goal,
            (int) $data['amount_sen'],
            isset($data['from_account_id']) ? (int) $data['from_account_id'] : null,
            isset($data['to_account_id']) ? (int) $data['to_account_id'] : null,
        );

        return back()->with('status', 'Added to goal.');
    }

    public function destroyGoal(SavingsGoal $goal): RedirectResponse
    {
        $goal->delete();

        return back()->with('status', 'Goal deleted. Transfers stay in the ledger.');
    }

    public function storeIou(Request $request, TransactionLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(Iou::DIRECTIONS)],
            'person_name' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'amount_sen' => ['required', 'integer', 'min:1'],
            'account_id' => ['nullable', $this->openAccount()],
            'occurred_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:occurred_on'],
        ], [], [
            'person_name' => 'name',
            'amount_sen' => 'amount',
            'occurred_on' => 'date',
            'due_on' => 'due date',
        ]);

        DB::transaction(function () use ($data, $ledger) {
            $iou = Iou::create($data);

            if ($iou->account_id !== null) {
                $this->recordIouEntry(
                    $ledger,
                    $iou,
                    $iou->account_id,
                    ($iou->direction === 'owed_to_me' ? 'Lent to ' : 'Borrowed from ').$iou->person_name,
                    $data['occurred_on'],
                    isSettlement: false,
                );
            }
        });

        return back()->with('status', 'IOU saved.');
    }

    public function settleIou(Request $request, Iou $iou, TransactionLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate(
            ['account_id' => ['nullable', $this->openAccount()]],
            [],
            ['account_id' => 'account'],
        );

        DB::transaction(function () use ($request, $data, $iou, $ledger) {
            $locked = Iou::lockForUpdate()->findOrFail($iou->id);

            if ($locked->is_settled) {
                throw ValidationException::withMessages(['iou' => 'This IOU is already settled.']);
            }

            // Sending a null account means "No account"; omitting it uses the original one.
            $accountId = $request->has('account_id') ? ($data['account_id'] ?? null) : $locked->linkedAccountId();

            if ($accountId !== null && ! Account::whereKey($accountId)->where('is_archived', false)->exists()) {
                throw ValidationException::withMessages([
                    'account_id' => 'That account is archived. Pick another account or No account.',
                ]);
            }

            $locked->update([
                'is_settled' => true,
                'settled_on' => now()->toDateString(),
                'settlement_account_id' => $accountId,
            ]);

            if ($accountId !== null) {
                $this->recordIouEntry(
                    $ledger,
                    $locked,
                    (int) $accountId,
                    ($locked->direction === 'owed_to_me' ? 'Repaid by ' : 'Repaid to ').$locked->person_name,
                    now()->toDateString(),
                    isSettlement: true,
                );
            }
        });

        return back()->with('status', 'Marked as settled.');
    }

    public function destroyIou(Iou $iou, TransactionLedgerService $ledger): RedirectResponse
    {
        DB::transaction(function () use ($iou, $ledger) {
            $iou->transactions()->get()->each(fn (Transaction $entry) => $ledger->reverseAndDelete($entry));

            $iou->delete();
        });

        return back()->with('status', 'IOU deleted and balances restored.');
    }

    public function captureNotification(Request $request, NotificationIngestService $ingest): JsonResponse
    {
        $data = $request->validate([
            'raw_text' => ['required', 'string'],
            'package' => ['nullable', 'string', 'max:255'],
            'post_time' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $ingest->ingest(
            $data['raw_text'],
            $data['package'] ?? null,
            isset($data['post_time']) ? (int) $data['post_time'] : null,
        );

        $status = match ($result['status']) {
            'recorded' => 201,
            'duplicate', 'unparsed', 'promo_ignored', 'no_account', 'needs_amount', 'paired_transfer',
            'replaced_preauth', 'approval_prompt' => 200,
            default => 422,
        };

        return response()->json($result, $status);
    }

    public function downloadBackup(): BinaryFileResponse
    {
        DB::statement('PRAGMA wal_checkpoint(FULL);');

        return response()->download(
            database_path('database.sqlite'),
            'kira-backup-'.now()->format('Y-m-d').'.sqlite',
        );
    }

    public function downloadJsonBackup(LedgerBackupService $backup): JsonResponse
    {
        return response()->json(
            $backup->snapshot(),
            200,
            ['Content-Disposition' => 'attachment; filename="kira-backup-'.now()->format('Y-m-d').'.json"'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    public function restoreJsonBackup(Request $request, LedgerBackupService $backup): RedirectResponse
    {
        $data = $request->validate(['snapshot' => ['required', 'string']]);

        $counts = $backup->restore($data['snapshot']);

        return back()->with(
            'status',
            "Restored {$counts['accounts']} accounts and {$counts['transactions']} transactions.",
        );
    }

    private function recordIouEntry(
        TransactionLedgerService $ledger,
        Iou $iou,
        int $accountId,
        string $label,
        string $date,
        bool $isSettlement,
    ): void {
        $ledger->record([
            'type' => 'transfer',
            'account_id' => $accountId,
            'to_account_id' => null,
            'category_id' => null,
            'iou_id' => $iou->id,
            'iou_direction' => $iou->direction,
            'iou_settlement' => $isSettlement,
            'amount_sen' => $iou->amount_sen,
            'merchant_or_note' => Str::substr($label, 0, 255),
            'transacted_on' => $date,
            'source' => 'manual',
        ]);
    }

    /**
     * "Bills & Utilities", or "Other" when that is missing.
     */
    private function defaultFeeCategoryId(): ?int
    {
        $expense = fn (string $name) => Category::where('kind', 'expense')->where('name', $name)->value('id');

        return $expense('Bills & Utilities') ?? $expense('Other');
    }

    private function openAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('is_archived', false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function accountRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Account::TYPES)],
            'institution' => ['nullable', Rule::in(Account::INSTITUTIONS)],
            'card_theme' => ['sometimes', 'required', Rule::in(Account::CARD_THEMES)],
            'account_group' => ['sometimes', 'required', Rule::in(Account::GROUPS)],
            'color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'credit_limit_sen' => ['nullable', 'integer', 'min:0'],
            'count_in_available_funds' => ['sometimes', 'required', 'boolean'],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0'],
        ];
    }

    /**
     * Settle an account's group, and never let savings count towards available funds.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withAccountGroup(array $data, ?Account $account = null): array
    {
        $group = $data['account_group']
            ?? $account?->account_group
            ?? Account::groupFor($data['institution'] ?? null, (bool) ($data['count_in_available_funds'] ?? true));

        $counts = $data['count_in_available_funds']
            // Moving into spending counts again unless told otherwise.
            ?? ($account === null || $account->account_group !== $group ? true : $account->count_in_available_funds);

        return [
            ...$data,
            'account_group' => $group,
            'count_in_available_funds' => $group === 'spending' && $counts,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function commitmentRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(RecurringCommitment::KINDS)],
            'provider' => ['nullable', Rule::in(RecurringCommitment::PROVIDERS)],
            'billing_cycle' => ['sometimes', 'required', Rule::in(RecurringCommitment::BILLING_CYCLES)],
            'account_id' => ['nullable', $this->openAccount()],
            'category_id' => ['nullable', 'exists:categories,id'],
            'amount_sen' => ['required', 'integer', 'min:1'],
            'due_day' => ['required', 'integer', 'min:1', 'max:31'],
            'total_installments' => ['nullable', 'integer', 'min:1', 'max:600'],
            'paid_installments' => [
                'sometimes', 'required', 'integer', 'min:0', 'max:600',
                Rule::when(request()->filled('total_installments'), ['lte:total_installments']),
            ],
            'principal_total_sen' => ['nullable', 'integer', 'min:0'],
            'remaining_balance_sen' => ['nullable', 'integer', 'min:0'],
            'credit_limit_sen' => ['nullable', 'integer', 'min:0'],
            'first_payment_sen' => ['nullable', 'integer', 'min:1'],
            'auto_record' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * Derive the figures that depend on the others before saving.
     */
    private function saveCommitment(RecurringCommitment $commitment): void
    {
        if ($commitment->principal_total_sen !== null && $commitment->remaining_balance_sen === null) {
            $paidSen = $commitment->paid_installments * $commitment->amount_sen;
            $commitment->remaining_balance_sen = max(0, $commitment->principal_total_sen - $paidSen);
        }

        $isPaidOff = $commitment->total_installments !== null
            && $commitment->paid_installments >= $commitment->total_installments;

        if ($isPaidOff) {
            $commitment->status = 'completed';
        } elseif ($commitment->status === 'completed') {
            $commitment->status = 'active';
        }

        $commitment->save();
    }

    /**
     * Income and expense totals keyed by account id. Transfers are not counted.
     */
    private function accountStats(bool $onlyThisMonth): object
    {
        return (object) Transaction::query()
            ->whereIn('type', ['income', 'expense'])
            ->when($onlyThisMonth, fn ($query) => $query
                ->whereYear('transacted_on', now()->year)
                ->whereMonth('transacted_on', now()->month))
            ->selectRaw("
                account_id,
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount_sen ELSE 0 END), 0) as income_sen,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_sen ELSE 0 END), 0) as expense_sen
            ")
            ->groupBy('account_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->account_id => [
                'income_sen' => (int) $row->income_sen,
                'expense_sen' => (int) $row->expense_sen,
            ]])
            ->all();
    }
}
