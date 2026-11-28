<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Iou;
use App\Models\SavingsGoal;
use App\Models\Transaction;

class BackupEndpointsTest extends KiraTestCase
{
    public function test_restoring_a_snapshot_brings_back_the_exported_ledger(): void
    {
        $commitment = $this->commitment();
        $transaction = $this->record(['recurring_commitment_id' => $commitment->id, 'amount_sen' => 4990]);
        Budget::create(['category_id' => $this->category()->id, 'month' => '2026-11', 'limit_sen' => 5000]);
        $snapshot = $this->getJson('/backup/json')->assertOk()->getContent();
        $this->delete("/transactions/{$transaction->id}");
        Account::create(['name' => 'Later', 'type' => 'bank']);

        $response = $this->post('/restore/json', ['snapshot' => $snapshot]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('accounts', 3);
        $this->assertDatabaseCount('budgets', 1);
        $this->assertSame(245010, $this->account('Maybank MAE')->balance_sen);
        $this->assertSame($commitment->id, Transaction::sole()->recurring_commitment_id);
    }

    public function test_rejects_text_that_is_not_a_kira_backup(): void
    {
        $response = $this->post('/restore/json', ['snapshot' => '{"accounts": []}']);

        $response->assertSessionHasErrors(['snapshot' => 'This is not a Kira JSON backup.']);
        $this->assertDatabaseCount('accounts', 3);
    }

    public function test_a_snapshot_with_a_dangling_account_reference_changes_nothing(): void
    {
        $this->record();
        $snapshot = $this->getJson('/backup/json')->json();
        $snapshot['transactions'][0]['account_id'] = 999;

        $response = $this->post('/restore/json', ['snapshot' => json_encode($snapshot)]);

        $response->assertSessionHasErrors('snapshot');
        $this->assertDatabaseCount('accounts', 3);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_a_snapshot_with_duplicate_ids_changes_nothing(): void
    {
        $snapshot = $this->getJson('/backup/json')->json();
        $snapshot['accounts'][1]['id'] = $snapshot['accounts'][0]['id'];

        $response = $this->post('/restore/json', ['snapshot' => json_encode($snapshot)]);

        $response->assertSessionHasErrors('snapshot');
        $this->assertDatabaseCount('accounts', 3);
    }

    public function test_a_version_one_backup_is_upgraded_while_restoring(): void
    {
        $this->commitment(['kind' => 'utility_bill']);
        $snapshot = $this->getJson('/backup/json')->json();
        $snapshot['version'] = 1;
        unset($snapshot['savings_goals'], $snapshot['ious']);
        $snapshot['commitments'][0] = [
            ...array_diff_key($snapshot['commitments'][0], array_flip(['billing_cycle', 'auto_record', 'provider'])),
            'kind' => 'bill',
        ];

        $response = $this->post('/restore/json', ['snapshot' => json_encode($snapshot)]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('recurring_commitments', [
            'kind' => 'utility_bill',
            'billing_cycle' => 'monthly',
            'auto_record' => true,
        ]);
    }

    public function test_goals_ious_and_the_overall_budget_survive_a_round_trip(): void
    {
        $goal = SavingsGoal::factory()->create(['saved_sen' => 500]);
        $iou = Iou::factory()->create();
        Budget::create(['category_id' => null, 'month' => '2026-11', 'limit_sen' => 90000]);
        $snapshot = $this->getJson('/backup/json')->getContent();
        $goal->delete();
        $iou->delete();
        Budget::query()->delete();

        $this->post('/restore/json', ['snapshot' => $snapshot])->assertSessionHasNoErrors();

        $this->assertSame(500, SavingsGoal::sole()->saved_sen);
        $this->assertSame($iou->person_name, Iou::sole()->person_name);
        $this->assertNull(Budget::sole()->category_id);
    }

    public function test_iou_links_survive_a_round_trip(): void
    {
        $this->post('/ious', [
            'direction' => 'owed_to_me',
            'person_name' => 'Ali',
            'amount_sen' => 5000,
            'account_id' => $this->account('Cash')->id,
            'occurred_on' => now()->toDateString(),
        ]);
        $snapshot = $this->getJson('/backup/json')->getContent();
        $this->delete('/ious/'.Iou::sole()->id);

        $this->post('/restore/json', ['snapshot' => $snapshot])->assertSessionHasNoErrors();

        $this->assertSame(Iou::sole()->id, Transaction::sole()->iou_id);
        $this->delete('/ious/'.Iou::sole()->id);
        $this->assertSame(20000, $this->account('Cash')->balance_sen);
    }
}
