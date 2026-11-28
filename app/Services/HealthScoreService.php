<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Budget;
use App\Models\RecurringCommitment;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A deterministic 0–100 score from five weighted pillars. Only figures are returned;
 * the screen words them, so the privacy toggle can mask the amounts.
 */
class HealthScoreService
{
    private const DEBT_KINDS = ['bnpl_instalment', 'bnpl_postpaid', 'loan_financing'];

    /** Months of expenses that earn full cushion points. */
    private const CUSHION_MONTHS = 3;

    private const FULL_SAVINGS_RATE = 0.20;

    /** Debt payments up to this share of income earn full points. */
    private const COMFORTABLE_DEBT = 0.15;

    /** Debt payments from this share of income earn nothing. */
    private const HEAVY_DEBT = 0.50;

    private const CYCLE_MONTHS = ['monthly' => 1, 'quarterly' => 3, 'biannual' => 6, 'yearly' => 12];

    private const PER_MONTH = [
        'weekly' => 52 / 12,
        'monthly' => 1,
        'quarterly' => 1 / 3,
        'biannual' => 1 / 6,
        'yearly' => 1 / 12,
    ];

    /**
     * @return array{score: int, rating: string, has_history: bool, pillars: list<array<string, mixed>>}
     */
    public function compute(): array
    {
        $today = now()->startOfDay();
        $accounts = Account::where('is_archived', false)->get();
        $commitments = RecurringCommitment::where('status', 'active')->get();
        // The current month and the three before it.
        $months = $this->monthlyTotals($today->copy()->startOfMonth()->subMonthsNoOverflow(self::CUSHION_MONTHS));
        $current = $months->get($today->format('Y-m'), ['income' => 0, 'expense' => 0]);
        $past = $months->except($today->format('Y-m'))->sortKeysDesc();

        $pillars = [
            $this->cushion($accounts, $current, $past),
            $this->cashflow($current, $past),
            $this->budgets($today->format('Y-m'), $current['expense']),
            $this->debt($commitments, $accounts, $current, $past),
            $this->punctuality($commitments, $today),
        ];

        $score = array_sum(array_column($pillars, 'points'));

        return [
            'score' => $score,
            'rating' => match (true) {
                $score >= 75 => 'Strong',
                $score >= 50 => 'Steady',
                default => 'Needs Attention',
            },
            'has_history' => Transaction::whereIn('type', ['income', 'expense'])->exists(),
            'pillars' => $pillars,
        ];
    }

    /**
     * @return Collection<string, array{income: int, expense: int}>
     */
    private function monthlyTotals(Carbon $since): Collection
    {
        return Transaction::query()
            ->whereIn('type', ['income', 'expense'])
            ->whereDate('transacted_on', '>=', $since->toDateString())
            ->whereDate('transacted_on', '<=', now()->endOfMonth()->toDateString())
            ->get(['type', 'amount_sen', 'transacted_on'])
            ->groupBy(fn (Transaction $tx) => $tx->transacted_on->format('Y-m'))
            ->map(fn (Collection $month) => [
                'income' => (int) $month->where('type', 'income')->sum('amount_sen'),
                'expense' => (int) $month->where('type', 'expense')->sum('amount_sen'),
            ]);
    }

    /**
     * Savings balances against average monthly spending over the completed months that
     * have any, or this month's spending so far for a new ledger.
     */
    private function cushion(Collection $accounts, array $current, Collection $past): array
    {
        $savings = max(0, (int) $accounts->where('account_group', 'savings')->sum('balance_sen'));
        $spentMonths = $past->pluck('expense')->filter();
        $average = (int) round($spentMonths->isNotEmpty() ? $spentMonths->avg() : $current['expense']);

        $ratio = $average > 0 ? $savings / ($average * self::CUSHION_MONTHS) : ($savings > 0 ? 1 : 0);

        return $this->pillar('cushion', 'Savings & Investment Cushion', $ratio, 25, [
            'savings_sen' => $savings,
            'average_expense_sen' => $average,
        ]);
    }

    /**
     * This month's savings rate. Before any income arrives, the latest month that had
     * income stands in; with none at all the pillar sits at half.
     */
    private function cashflow(array $current, Collection $past): array
    {
        $basis = $current['income'] > 0 ? $current : $past->first(fn (array $month) => $month['income'] > 0);
        $rate = $basis ? ($basis['income'] - $basis['expense']) / $basis['income'] : null;

        return $this->pillar('cashflow', 'Monthly Cashflow Surplus', $rate === null ? 0.5 : $rate / self::FULL_SAVINGS_RATE, 25, [
            'income_sen' => $basis['income'] ?? 0,
            'expense_sen' => $basis['expense'] ?? $current['expense'],
            'rate_percent' => $rate === null ? null : (int) round($rate * 100),
            'basis' => $current['income'] > 0 ? 'current' : ($basis ? 'previous' : 'none'),
        ]);
    }

    /**
     * Share of this month's budgets still within their limit; half when none are set.
     */
    private function budgets(string $month, int $monthExpense): array
    {
        $budgets = Budget::where('month', $month)->get();
        $spent = Transaction::query()
            ->where('type', 'expense')
            ->whereYear('transacted_on', (int) substr($month, 0, 4))
            ->whereMonth('transacted_on', (int) substr($month, 5))
            ->selectRaw('category_id, SUM(amount_sen) as total_sen')
            ->groupBy('category_id')
            ->pluck('total_sen', 'category_id');

        $within = $budgets->filter(fn (Budget $budget) => ($budget->category_id === null
            ? $monthExpense
            : (int) $spent->get($budget->category_id, 0)) <= $budget->limit_sen)->count();

        return $this->pillar('budgets', 'Budget Discipline', $budgets->isEmpty() ? 0.5 : $within / $budgets->count(), 20, [
            'within' => $within,
            'total' => $budgets->count(),
        ]);
    }

    /**
     * Monthly BNPL and loan payments against income, falling back to last income and
     * then to available funds.
     */
    private function debt(Collection $commitments, Collection $accounts, array $current, Collection $past): array
    {
        $monthly = (int) round($commitments
            ->whereIn('kind', self::DEBT_KINDS)
            ->sum(fn (RecurringCommitment $item) => $item->amount_sen * self::PER_MONTH[$item->billing_cycle]));

        $income = $current['income'] ?: (int) ($past->first(fn (array $month) => $month['income'] > 0)['income'] ?? 0);
        $available = (int) $accounts
            ->where('account_group', 'spending')
            ->where('count_in_available_funds', true)
            ->sum('balance_sen');
        $base = $income > 0 ? $income : max(0, $available);
        $load = $base > 0 ? $monthly / $base : null;

        $ratio = match (true) {
            $monthly === 0 => 1,
            $load === null => 0,
            default => (self::HEAVY_DEBT - $load) / (self::HEAVY_DEBT - self::COMFORTABLE_DEBT),
        };

        return $this->pillar('debt', 'BNPL & Debt Load', $ratio, 15, [
            'monthly_sen' => $monthly,
            'load_percent' => $load === null ? null : (int) round($load * 100),
            'basis' => $income > 0 ? 'income' : 'available',
        ]);
    }

    /**
     * Paid this cycle against past due. Items not yet due are left out.
     */
    private function punctuality(Collection $commitments, Carbon $today): array
    {
        $paid = 0;
        $overdue = [];

        foreach ($commitments as $item) {
            if ($this->isPaidThisCycle($item, $today)) {
                $paid++;
            } elseif (min($item->due_day, $today->daysInMonth) < $today->day) {
                $overdue[] = $item->title;
            }
        }

        $counted = $paid + count($overdue);

        return $this->pillar('punctuality', 'Bill & Commitment Punctuality', $counted ? $paid / $counted : 1, 15, [
            'paid' => $paid,
            'overdue' => count($overdue),
            'overdue_titles' => array_slice($overdue, 0, 3),
        ]);
    }

    private function isPaidThisCycle(RecurringCommitment $item, Carbon $today): bool
    {
        $lastPaid = $item->last_paid_date;

        if ($lastPaid === null) {
            return false;
        }

        if ($item->billing_cycle === 'weekly') {
            return $lastPaid->greaterThanOrEqualTo($today->copy()->subDays(6));
        }

        $cycleStart = $today->copy()
            ->startOfMonth()
            ->subMonthsNoOverflow((self::CYCLE_MONTHS[$item->billing_cycle] ?? 1) - 1);

        return $lastPaid->greaterThanOrEqualTo($cycleStart);
    }

    /**
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function pillar(string $key, string $label, float|int $ratio, int $max, array $figures): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'points' => (int) round(max(0, min(1, $ratio)) * $max),
            'max' => $max,
            'figures' => $figures,
        ];
    }
}
