<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Category;
use App\Models\NotificationLog;
use App\Models\Transaction;
use App\Services\LedgerBackupService;
use App\Services\MalaysianNotificationParserService;
use App\Services\NotificationIngestService;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class TransferPairingTest extends KiraTestCase
{
    private const MAYBANK = 'com.maybank2u.life';

    private const TNG = 'my.com.tngdigital.ewallet';

    private const BIMB = 'com.bankislam.bimbmobile';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-30 14:00:00', 'Asia/Kuala_Lumpur'));
        Account::create(['name' => 'BIMB', 'type' => 'bank', 'institution' => 'bank_islam', 'balance_sen' => 10000]);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_two_alerts_for_one_movement_become_one_transfer(bool $outgoingFirst): void
    {
        [$mae, $tng] = [$this->balance('Maybank MAE'), $this->balance('TNG eWallet')];
        $out = ['You\'ve transferred RM 15.00 to ALI BIN ABU.', self::MAYBANK];
        $in = ['You\'ve received money! ALI BIN ABU has transferred RM 15.00 to you.', self::TNG];
        [$first, $second] = $outgoingFirst ? [$out, $in] : [$in, $out];

        $this->assertSame('recorded', $this->capture(...$first)['status']);
        $this->travel(1)->minutes();
        $this->assertSame('paired_transfer', $this->capture(...$second)['status']);

        $transfer = Transaction::sole();
        $this->assertSame(
            ['transfer', $this->account('Maybank MAE')->id, $this->account('TNG eWallet')->id, null],
            [$transfer->type, $transfer->account_id, $transfer->to_account_id, $transfer->category_id],
        );
        $this->assertSame($mae - 1500, $this->balance('Maybank MAE'));
        $this->assertSame($tng + 1500, $this->balance('TNG eWallet'));
        $this->assertSame(['paired_transfer', 'paired_transfer'], NotificationLog::orderBy('id')->pluck('status')->all());
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('monthSummary.income_sen', 0)
            ->where('monthSummary.expense_sen', 0));
    }

    public function test_a_wallet_reload_pairs_with_the_bank_payment(): void
    {
        $this->capture('You\'ve transferred RM 20.00 to TNG Digital.', self::MAYBANK);
        $this->capture('Reload of RM20.00 was successful', self::TNG);

        $this->assertSame('transfer', Transaction::sole()->type);
    }

    public function test_alerts_far_apart_or_on_one_account_are_kept_separate(): void
    {
        $this->capture('You\'ve transferred RM 15.00 to ALI.', self::MAYBANK);
        $this->capture('You\'ve received RM 15.00 from SITI.', self::MAYBANK);
        $this->travel(16)->minutes();
        $this->capture('You have received RM 15.00 from ALI.', self::TNG);

        $this->assertSame(['expense', 'income', 'income'], Transaction::orderBy('id')->pluck('type')->all());
    }

    public function test_an_entered_transfer_absorbs_the_receiving_alert(): void
    {
        $this->transfer(100);
        $balance = $this->balance('BIMB');
        $this->travel(2)->minutes();

        $result = $this->capture('BIMB: RM1.00 received from *Maybank Berhad via DuitNow QR to account **1234 on 30Nov26 14:01:00.', self::BIMB);

        $this->assertSame('paired_transfer', $result['status']);
        $this->assertSame('transfer', Transaction::sole()->type);
        $this->assertSame($balance, $this->balance('BIMB'));
        $this->assertSame('paired_transfer', NotificationLog::sole()->status);
    }

    public function test_a_merged_alert_posted_again_later_is_not_recorded(): void
    {
        $this->transfer(100);
        $text = 'BIMB: RM1.00 received from *Maybank Berhad via DuitNow QR to account **1234 on 30Nov26 14:00:00.';
        $this->capture($text, self::BIMB);
        $this->travel(5)->minutes();

        $this->assertSame('duplicate', $this->capture($text, self::BIMB)['status']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_a_transfer_absorbs_only_one_alert_from_each_side(): void
    {
        $this->transfer(100);

        $this->capture('You have received RM1.00 from ALI.', self::BIMB);
        $second = $this->capture('You have received RM1.00 from SITI.', self::BIMB);
        $sending = $this->capture('You\'ve transferred RM1.00 to ALI.', self::MAYBANK);

        $this->assertSame('recorded', $second['status']);
        // The other side of the transfer is still open to its own alert.
        $this->assertSame('paired_transfer', $sending['status']);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_entering_a_transfer_replaces_the_income_captured_just_before(): void
    {
        [$mae, $bimb] = [$this->balance('Maybank MAE'), $this->balance('BIMB')];
        $this->capture('BIMB: RM1.00 received from *Maybank Berhad via DuitNow QR to account **1234.', self::BIMB);
        $this->travel(2)->minutes();

        $this->transfer(100)->assertSessionHas('status', 'Merged with recent bank alert');

        $transfer = Transaction::sole();
        $this->assertSame('transfer', $transfer->type);
        $this->assertSame($mae - 100, $this->balance('Maybank MAE'));
        $this->assertSame($bimb + 100, $this->balance('BIMB'));
        $this->assertDatabaseHas('notification_logs', ['status' => 'paired_transfer', 'transaction_id' => $transfer->id]);
    }

    public function test_an_old_alert_is_not_replaced_by_a_later_transfer(): void
    {
        $this->capture('You have received RM1.00 from ALI.', self::BIMB);
        $this->travel(31)->minutes();

        $this->transfer(100);

        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_a_wallet_alert_can_be_logged_as_a_transfer(): void
    {
        $this->capture('Maybank Payment completed. Tap for details.', 'com.samsung.android.spay');

        $this->transfer(100, ['notification_log_id' => NotificationLog::sole()->id]);

        $this->assertDatabaseHas('notification_logs', ['status' => 'paired_transfer', 'amount_sen' => 100]);
    }

    #[TestWith(['You\'ve transferred RM 1.00 to MOHA**** BIN.', true])]
    #[TestWith(['You\'ve transferred RM 1.00 to MOHAMAD AMIRUL.', true])]
    #[TestWith(['Own Account Transfer: Fund Transfer of RM1.00 to 12345.', true])]
    #[TestWith(['Hi AMIRUL, you have paid RM1.00 to KEDAI.', false])]
    #[TestWith(['You\'ve transferred RM 1.00 to MOHAMADI TRADING.', false])]
    public function test_recognises_the_owners_name_as_the_other_party(string $text, bool $expected): void
    {
        $this->assertSame($expected, app(MalaysianNotificationParserService::class)->parse($text)['is_self_transfer']);
    }

    public function test_saved_keywords_flag_a_one_sided_alert(): void
    {
        $this->put('/self-transfer-keywords', ['keywords' => "Zara, my savings\nab"])->assertSessionHasNoErrors();

        $this->capture('You\'ve transferred RM 5.00 to ZARA.', self::MAYBANK);

        $this->assertTrue(NotificationLog::sole()->self_transfer);
        $this->assertSame('expense', Transaction::sole()->type);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selfTransferKeywords', ['Zara', 'my savings'])
            ->where('notificationLogs.0.self_transfer', true));
    }

    #[TestWith(['expense'])]
    #[TestWith(['income'])]
    public function test_a_one_sided_entry_can_be_converted_to_a_transfer(string $type): void
    {
        [$mae, $bimb] = [$this->balance('Maybank MAE'), $this->balance('BIMB')];
        $account = $this->account($type === 'expense' ? 'Maybank MAE' : 'BIMB');
        $entry = $this->record([
            'type' => $type, 'account_id' => $account->id,
            'category_id' => Category::where('kind', $type)->first()->id,
        ]);

        $this->patch("/transactions/{$entry->id}", [
            'type' => 'transfer',
            'account_id' => $this->account('Maybank MAE')->id,
            'to_account_id' => $this->account('BIMB')->id,
            'amount_sen' => 1000,
            'merchant_or_note' => 'Own transfer',
            'transacted_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['transfer', null], [$entry->refresh()->type, $entry->category_id]);
        $this->assertSame($mae - 1000, $this->balance('Maybank MAE'));
        $this->assertSame($bimb + 1000, $this->balance('BIMB'));
    }

    public function test_converting_a_transfer_back_needs_a_category(): void
    {
        $this->transfer(100);
        $entry = Transaction::sole();
        $bimb = $this->balance('BIMB');
        $changes = [
            'type' => 'expense', 'account_id' => $entry->account_id, 'amount_sen' => 100,
            'merchant_or_note' => 'Shop', 'transacted_on' => now()->toDateString(),
        ];

        $this->patch("/transactions/{$entry->id}", $changes)->assertSessionHasErrors('category_id');
        $this->patch("/transactions/{$entry->id}", [...$changes, 'category_id' => $this->category()->id])
            ->assertSessionHasNoErrors();

        $this->assertNull($entry->refresh()->to_account_id);
        $this->assertSame($bimb - 100, $this->balance('BIMB'));
    }

    public function test_a_bill_payment_cannot_change_type(): void
    {
        $payment = $this->record(['recurring_commitment_id' => $this->commitment()->id]);

        $this->patch("/transactions/{$payment->id}", ['type' => 'income'])->assertSessionHasErrors('type');
    }

    public function test_a_paired_transfer_survives_a_backup_round_trip(): void
    {
        $this->transfer(100);
        $this->capture('You have received RM1.00 from ALI.', self::BIMB);
        $backup = app(LedgerBackupService::class);

        $backup->restore(json_encode($backup->snapshot()));

        $this->assertNotNull(Transaction::sole()->to_alerted_at);
    }

    private function balance(string $account): int
    {
        return $this->account($account)->balance_sen;
    }

    private int $posted = 0;

    /**
     * @return array{status: string}
     */
    private function capture(string $text, string $package): array
    {
        // Distinct post times, as Android gives each notification its own.
        return app(NotificationIngestService::class)
            ->ingest($text, $package, now()->getTimestampMs() + $this->posted++);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transfer(int $amountSen, array $extra = [])
    {
        return $this->post('/transactions', [
            'type' => 'transfer',
            'account_id' => $this->account('Maybank MAE')->id,
            'to_account_id' => $this->account('BIMB')->id,
            'amount_sen' => $amountSen,
            'merchant_or_note' => 'Transfer to BIMB',
            'transacted_on' => now()->toDateString(),
            ...$extra,
        ]);
    }
}
