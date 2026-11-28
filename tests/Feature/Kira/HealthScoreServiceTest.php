<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Budget;
use App\Services\HealthScoreService;

class HealthScoreServiceTest extends KiraTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 12:00:00');
    }

    /**
     * @return array<string, mixed>
     */
    private function pillar(string $key): array
    {
        return collect(app(HealthScoreService::class)->compute()['pillars'])->firstWhere('key', $key);
    }

    private function income(int $amountSen, string $date = '2026-11-01'): void
    {
        $this->record([
            'type' => 'income', 'category_id' => $this->category('Salary')->id,
            'amount_sen' => $amountSen, 'transacted_on' => $date,
        ]);
    }

    public function test_an_empty_ledger_gets_neutral_cashflow_and_budget_points(): void
    {
        $result = app(HealthScoreService::class)->compute();

        $this->assertFalse($result['has_history']);
        $this->assertSame([0, 13, 10, 15, 15], array_column($result['pillars'], 'points'));
        $this->assertSame(53, $result['score']);
        $this->assertSame('Steady', $result['rating']);
    }

    public function test_a_healthy_ledger_scores_full_marks(): void
    {
        Account::create([
            'name' => 'ASB', 'type' => 'bank', 'account_group' => 'savings',
            'count_in_available_funds' => false, 'balance_sen' => 300000,
        ]);
        $this->record(['amount_sen' => 100000, 'transacted_on' => '2026-10-10']);
        $this->income(500000);
        $this->record(['amount_sen' => 100000, 'transacted_on' => '2026-11-02']);
        Budget::create(['category_id' => null, 'month' => '2026-11', 'limit_sen' => 150000]);

        $result = app(HealthScoreService::class)->compute();

        $this->assertSame(100, $result['score']);
        $this->assertSame('Strong', $result['rating']);
    }

    public function test_cushion_is_proportional_to_three_months_of_past_spending(): void
    {
        Account::create(['name' => 'ASB', 'type' => 'bank', 'account_group' => 'savings', 'balance_sen' => 150000]);
        $this->record(['amount_sen' => 80000, 'transacted_on' => '2026-09-10']);
        $this->record(['amount_sen' => 120000, 'transacted_on' => '2026-10-10']);
        $this->record(['amount_sen' => 999000, 'transacted_on' => '2026-11-10']);

        $pillar = $this->pillar('cushion');

        $this->assertSame(100000, $pillar['figures']['average_expense_sen']);
        $this->assertSame(13, $pillar['points']);
    }

    public function test_cashflow_uses_the_last_month_with_income_before_this_months_arrives(): void
    {
        $this->income(100000, '2026-10-01');
        $this->record(['amount_sen' => 90000, 'transacted_on' => '2026-10-10']);

        $pillar = $this->pillar('cashflow');

        $this->assertSame('previous', $pillar['figures']['basis']);
        $this->assertSame(13, $pillar['points']);
    }

    public function test_budget_points_follow_the_share_within_limits(): void
    {
        $this->record(['amount_sen' => 5000]);
        Budget::create(['category_id' => $this->category()->id, 'month' => '2026-11', 'limit_sen' => 4999]);
        Budget::create(['category_id' => $this->category('Transport')->id, 'month' => '2026-11', 'limit_sen' => 100]);

        $this->assertSame(10, $this->pillar('budgets')['points']);
    }

    public function test_heavy_instalments_against_income_earn_nothing(): void
    {
        $this->income(100000);
        $this->commitment(['amount_sen' => 50000]);

        $pillar = $this->pillar('debt');

        $this->assertSame(50, $pillar['figures']['load_percent']);
        $this->assertSame(0, $pillar['points']);
    }

    public function test_punctuality_counts_paid_and_overdue_but_not_upcoming_items(): void
    {
        $this->commitment(['title' => 'Paid', 'due_day' => 5, 'last_paid_date' => '2026-11-04']);
        $this->commitment(['title' => 'Late', 'due_day' => 10, 'last_paid_date' => '2026-10-10']);
        $this->commitment(['title' => 'Due today', 'due_day' => 20]);
        $this->commitment(['title' => 'Paused', 'due_day' => 1, 'status' => 'paused']);

        $pillar = $this->pillar('punctuality');

        $this->assertSame(['Late'], $pillar['figures']['overdue_titles']);
        $this->assertSame(8, $pillar['points']);
    }

    public function test_dashboard_includes_the_score(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->where('healthScore.score', 53));
    }
}
