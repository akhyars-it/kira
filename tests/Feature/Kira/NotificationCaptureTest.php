<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Category;
use App\Models\NotificationLog;
use App\Models\Transaction;
use App\Services\MalaysianNotificationParserService;
use App\Services\NotificationIngestService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class NotificationCaptureTest extends KiraTestCase
{
    private const MAYBANK = 'com.maybank2u.life';

    private const BIMB = 'Your QR transfer of RM1.00 to MOHA**** BIN on 29 Nov 2026 11:14:04 PM is successful.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-29 23:30:00', 'Asia/Kuala_Lumpur'));
    }

    public function test_the_android_command_records_an_expanded_maybank_alert(): void
    {
        // The title plus the expanded text, as the Android listener sends them.
        $text = "Maybank2u You've paid RM 23.50 to 7-Eleven Sdn. Bhd. via DuitNow QR on 29 Nov 2026 at 9:15 PM. "
            .'Ref no. 123456789. Your balance is available in the MAE app.';
        $postTime = now()->getTimestampMs();

        Artisan::call(sprintf(
            'kira:ingest-notification %s --package="%s" --post-time="%d"',
            base64_encode($text),
            self::MAYBANK,
            $postTime,
        ));

        $this->assertStringContainsString('"status":"recorded"', Artisan::output());
        $transaction = Transaction::sole();
        $this->assertSame('7-Eleven Sdn. Bhd.', $transaction->merchant_or_note);
        $this->assertSame(2350, $transaction->amount_sen);
        $this->assertSame('qr', $transaction->payment_method);
        $this->assertSame($this->account('Maybank MAE')->id, $transaction->account_id);
        $this->assertSame($this->uncategorisedExpense(), $transaction->category_id);
        $this->assertDatabaseHas('notification_logs', [
            'package_name' => self::MAYBANK,
            'status' => 'recorded',
            'matched_account' => 'Maybank MAE',
            'amount_sen' => 2350,
            'posted_at_ms' => $postTime,
        ]);
    }

    #[TestWith(["You've paid RM12.00 to Kafe on Fifth via DuitNow QR", 'expense', 1200, 'Kafe on Fifth'])]
    #[TestWith(['You’ve paid RM 12 to KEDAI.', 'expense', 1200, 'KEDAI'])]
    #[TestWith(['You have paid RM1,200.50 to Sewa Rumah on 29/11/2026.', 'expense', 120050, 'Sewa Rumah'])]
    #[TestWith(['DuitNow QR Payment of RM8.00 to WARUNG PAK ALI at 8:30 PM', 'expense', 800, 'WARUNG PAK ALI'])]
    #[TestWith(['Fund Transfer of RM50.00 to AHMAD BIN ALI. Ref 99', 'expense', 5000, 'AHMAD BIN ALI'])]
    #[TestWith(["You've received RM150.00 from ALI.", 'income', 15000, 'From ALI'])]
    #[TestWith(['You have received RM 150 from ALI via DuitNow', 'income', 15000, 'From ALI'])]
    #[TestWith(['SITI has transferred RM30.00 to you.', 'income', 3000, 'From SITI'])]
    #[TestWith(['Maybank2u: Funds Received You’ve just received RM 1.00 in your account ending ***1234. REF: 000000TNGDMY000ORM000000', 'income', 100, 'Money received'])]
    #[TestWith(['You have just paid RM3.00.', 'expense', 300, 'Payment'])]
    #[TestWith(['You have successfully transferred RM 1.00 to ALI BIN ABU.', 'expense', 100, 'ALI BIN ABU'])]
    #[TestWith(['Paid RM 6.50 at TEALIVE', 'expense', 650, 'TEALIVE'])]
    #[TestWith(['Received RM 20 from MEI LING', 'income', 2000, 'From MEI LING'])]
    #[TestWith(['Payment of RM12.50 to ZUS COFFEE was successful', 'expense', 1250, 'ZUS COFFEE'])]
    #[TestWith(['Reload of RM 50 was successful', 'adjustment', 5000, 'Wallet reload'])]
    public function test_reads_common_alert_wording(string $text, string $type, int $amountSen, string $merchant): void
    {
        $parsed = app(MalaysianNotificationParserService::class)->parse($text);

        $this->assertSame(
            [$type, $amountSen, $merchant],
            [$parsed['type'] ?? null, $parsed['amount_sen'] ?? null, $parsed['merchant_or_note'] ?? null],
        );
    }

    #[TestWith(['Get cashback when you have paid RM50.00 to any merchant via QR.'])]
    #[TestWith(['Win up to RM1,000! Payment of RM10 to enter.'])]
    #[TestWith(['Your RM5 voucher is ready. Paid RM20 at TEALIVE'])]
    #[TestWith(['50% off when you paid RM10 to us'])]
    public function test_promotions_are_logged_but_never_recorded(string $text): void
    {
        $result = app(NotificationIngestService::class)->ingest($text, self::MAYBANK, 1);

        $this->assertSame('promo_ignored', $result['status']);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('promo_ignored', NotificationLog::sole()->status);
    }

    #[TestWith(['Payment of RM50.00 to SHOP was unsuccessful.'])]
    #[TestWith(['TAC 482913 for Fund Transfer of RM500.00 to X. Do not share.'])]
    #[TestWith(['Reminder: your payment of RM100.00 to TNB is due on 5 Dec.'])]
    #[TestWith(['Your statement is ready.'])]
    public function test_alerts_where_no_money_moved_are_left_unmatched(string $text): void
    {
        $result = app(NotificationIngestService::class)->ingest($text, self::MAYBANK, 1);

        $this->assertSame('unparsed', $result['status']);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('unmatched', NotificationLog::sole()->status);
        $this->assertStringNotContainsString('482913', NotificationLog::sole()->raw_text);
    }

    public function test_a_maybank_funds_received_alert_is_recorded_as_income(): void
    {
        $result = app(NotificationIngestService::class)->ingest(
            'Maybank2u: Funds Received You’ve just received RM 1.00 in your account ending ***1234.',
            self::MAYBANK,
            now()->getTimestampMs(),
        );

        $this->assertSame('recorded', $result['status']);
        $transaction = Transaction::sole();
        $this->assertSame('income', $transaction->type);
        $this->assertSame($this->account('Maybank MAE')->id, $transaction->account_id);
    }

    #[TestWith(['Bank Islam Transaction Alert BIMB: RM1.00 received from *Maybank Berhad via DuitNow Transfer to account **1234 on 29Nov26 22:54:59.', 'income', 100, 'From Maybank Berhad'])]
    #[TestWith(['Transfer Successful Your transfer of RM4.00 to MOHA**** BIN/********1234 on 29 Nov 2026 10:50:50 PM is successful.', 'expense', 400, 'MOHA**** BIN'])]
    #[TestWith(['Your QR transfer of RM1.00 to MOHA**** BIN on 29 Nov 2026 11:14:04 PM is successful.', 'expense', 100, 'MOHA**** BIN'])]
    #[TestWith(['Fund transfer of RM2.00 to SITI is successful.', 'expense', 200, 'SITI'])]
    #[TestWith(['DuitNow transfer of RM3.00 to SITI is successful.', 'expense', 300, 'SITI'])]
    #[TestWith(['Payment of RM4.50 to TNB was successful.', 'expense', 450, 'TNB'])]
    #[TestWith(['You have received a transfer of RM5.00 from ALI.', 'income', 500, 'From ALI'])]
    #[TestWith(['QR transfer of RM6.00 from ALI.', 'income', 600, 'From ALI'])]
    public function test_bank_islam_app_alerts_go_to_the_bank_islam_account(string $text, string $type, int $amountSen, string $merchant): void
    {
        $bimb = Account::create(['name' => 'Savings', 'type' => 'bank', 'institution' => 'bank_islam', 'balance_sen' => 10000]);

        $result = app(NotificationIngestService::class)->ingest($text, 'com.bankislam.bimbmobile', now()->getTimestampMs());

        $this->assertSame('recorded', $result['status']);
        $transaction = Transaction::sole();
        $this->assertSame(
            [$type, $amountSen, $merchant, $bimb->id],
            [$transaction->type, $transaction->amount_sen, $transaction->merchant_or_note, $transaction->account_id],
        );
    }

    public function test_a_compact_bank_islam_date_is_used_and_a_repost_is_skipped(): void
    {
        Account::create(['name' => 'My BIMB', 'type' => 'bank', 'balance_sen' => 0]);
        $ingest = app(NotificationIngestService::class);
        $text = 'BIMB: RM1.00 received from *Touch n Go eWallet via DuitNow Transfer to account **1234 on 28Nov26 00:44:26.';

        $ingest->ingest($text, 'com.bankislam.bimbmobile', 1);
        $result = $ingest->ingest($text, 'com.bankislam.bimbmobile', 9_000_000);

        $this->assertSame('duplicate', $result['status']);
        $this->assertSame('2026-11-28', Transaction::sole()->transacted_on->toDateString());
        $this->assertSame('My BIMB', Transaction::sole()->account->name);
    }

    #[TestWith(['Maybank Payment of RM12.00 at KEDAI KOPI. Maybank MAE', 'maybank', 'card', 'KEDAI KOPI'])]
    #[TestWith(['RM 12.00 paid at KEDAI KOPI', 'maybank', 'card', 'KEDAI KOPI'])]
    #[TestWith(['Maybank MAE • RM 12.00', 'maybank', 'card', 'Samsung Wallet payment'])]
    #[TestWith(['DuitNow QR Payment of RM 12.00 at KEDAI KOPI', 'maybank', 'qr', 'KEDAI KOPI'])]
    #[TestWith(['Payment of RM12.00 at CIMB TOWER CAFE', 'maybank', 'card', 'CIMB TOWER CAFE'])]
    #[TestWith(['CIMB Visa • RM 12.00', 'cimb', 'card', 'Samsung Wallet payment'])]
    #[TestWith(['Payment of RM12.00 at KFC with Hong Leong Debit', 'hlb', 'card', 'KFC'])]
    #[TestWith(['Public Bank • RM 12.00', 'public_bank', 'card', 'Samsung Wallet payment'])]
    #[TestWith(['RHB • RM 12.00', 'rhb', 'card', 'Samsung Wallet payment'])]
    public function test_samsung_wallet_payments_go_to_the_named_card(string $text, string $institution, string $method, string $merchant): void
    {
        foreach (['cimb', 'hlb', 'public_bank', 'rhb'] as $bank) {
            Account::create(['name' => $bank, 'type' => 'bank', 'institution' => $bank, 'balance_sen' => 0]);
        }

        app(NotificationIngestService::class)->ingest($text, 'com.samsung.android.spay', 1);

        $transaction = Transaction::sole();
        $this->assertSame(
            ['expense', 1200, $method, $merchant],
            [$transaction->type, $transaction->amount_sen, $transaction->payment_method, $transaction->merchant_or_note],
        );
        $this->assertContains($transaction->account->institution, $institution === 'maybank' ? ['mae', 'maybank'] : [$institution]);
    }

    #[TestWith(['Samsung Wallet New coupon: RM5.00 off your next payment'])]
    #[TestWith(['You earned 20 points on your RM12.00 payment'])]
    #[TestWith(['Deals for you: payment from RM1.00'])]
    #[TestWith(['Your boarding pass is ready. Payment RM99.00'])]
    public function test_samsung_wallet_promotions_are_ignored(string $text): void
    {
        $result = app(NotificationIngestService::class)->ingest($text, 'com.samsung.android.spay', 1);

        $this->assertSame('promo_ignored', $result['status']);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_a_samsung_wallet_payment_without_an_amount_is_tagged_with_its_account(): void
    {
        $this->postJson('/native/notification-capture', [
            'raw_text' => 'Payment completed. Tap for details. (Maybank)',
            'package' => 'com.samsung.android.spay',
            'post_time' => 1,
        ])->assertOk()->assertJsonPath('status', 'needs_amount');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseHas('notification_logs', [
            'status' => 'needs_amount',
            'matched_account' => 'Maybank MAE',
            'amount_sen' => null,
        ]);
    }

    public function test_a_reposted_wallet_payment_is_offered_once(): void
    {
        $ingest = app(NotificationIngestService::class);
        $text = 'Maybank Payment completed. Tap for details.';
        $ingest->ingest($text, 'com.samsung.android.spay', 1000);

        $this->assertSame('duplicate', $ingest->ingest($text, 'com.samsung.android.spay', 3000)['status']);
        $this->assertSame('needs_amount', $ingest->ingest($text, 'com.samsung.android.spay', 90_000)['status']);
    }

    #[TestWith(['CIMB Payment completed. Tap for details.'])]
    #[TestWith(['Maybank Add a payment card to get started.'])]
    #[TestWith(['Maybank Payment declined. Tap for details.'])]
    public function test_other_wallet_alerts_without_an_amount_stay_unmatched(string $text): void
    {
        $result = app(NotificationIngestService::class)->ingest($text, 'com.samsung.android.spay', 1);

        $this->assertSame('unparsed', $result['status']);
        $this->assertSame('unmatched', NotificationLog::sole()->status);
    }

    #[TestWith(['needs_amount'])]
    #[TestWith(['unmatched'])]
    #[TestWith(['approval_prompt'])]
    public function test_entering_the_expense_marks_the_alert_as_recorded(string $status): void
    {
        app(NotificationIngestService::class)->ingest('Maybank Payment completed. Tap for details.', 'com.samsung.android.spay', 1);
        // Kept simple: this is about the log, not about merging.
        NotificationLog::query()->update(['status' => $status]);

        $this->post('/transactions', [
            'type' => 'expense',
            'account_id' => $this->account('Maybank MAE')->id,
            'category_id' => $this->category()->id,
            'amount_sen' => 1250,
            'merchant_or_note' => 'Kedai',
            'transacted_on' => now()->toDateString(),
            'payment_method' => 'qr',
            'notification_log_id' => NotificationLog::sole()->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('notification_logs', ['status' => 'recorded', 'amount_sen' => 1250]);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_a_wallet_card_without_an_account_is_not_charged_elsewhere(): void
    {
        $result = app(NotificationIngestService::class)->ingest('CIMB Visa • RM 2.00 payment', 'com.samsung.android.spay', 1);

        $this->assertNotSame('recorded', $result['status']);
    }

    public function test_a_maybank_transfer_to_bank_islam_is_read(): void
    {
        $result = app(NotificationIngestService::class)->ingest(
            "Maybank2u: Transfer You've transferred RM 1.00 to ALI BIN ABU's BANK ISLAM MALAYSIA account ending ****1234. REF: 000",
            self::MAYBANK,
            1,
        );

        $this->assertSame('recorded', $result['status']);
        $this->assertSame($this->account('Maybank MAE')->id, Transaction::sole()->account_id);
    }

    public function test_a_card_hold_is_replaced_by_the_settled_amount(): void
    {
        $ingest = app(NotificationIngestService::class);
        $mae = $this->account('Maybank MAE');
        $balance = $mae->balance_sen;

        $ingest->ingest('MAE Visa Debit Shell MYR 30.00', 'com.samsung.android.spay', now()->getTimestampMs());
        $this->travel(2)->minutes();
        $result = $ingest->ingest('MAE Visa Debit Shell MYR 29.99', 'com.samsung.android.spay', now()->getTimestampMs());

        $this->assertSame('replaced_preauth', $result['status']);
        $transaction = Transaction::sole();
        $this->assertSame(
            [2999, $mae->id, 'card', 'Shell', $this->category('Transport')->id],
            [$transaction->amount_sen, $transaction->account_id, $transaction->payment_method, $transaction->merchant_or_note, $transaction->category_id],
        );
        $this->assertSame($balance - 2999, $mae->refresh()->balance_sen);
        $this->assertSame(['recorded', 'replaced_preauth'], NotificationLog::orderBy('id')->pluck('status')->all());
    }

    public function test_a_repeated_hold_alert_does_not_undo_the_settlement(): void
    {
        $ingest = app(NotificationIngestService::class);
        $ingest->ingest('MAE Visa Debit Shell MYR 30.00', 'com.samsung.android.spay', now()->getTimestampMs());
        $this->travel(2)->minutes();
        $ingest->ingest('MAE Visa Debit Shell MYR 29.99', 'com.samsung.android.spay', now()->getTimestampMs());
        $this->travel(1)->minutes();

        $result = $ingest->ingest('MAE Visa Debit Shell MYR 30.00', 'com.samsung.android.spay', now()->getTimestampMs());

        $this->assertSame('duplicate', $result['status']);
        $this->assertSame(2999, Transaction::sole()->amount_sen);
    }

    #[TestWith(['MAE Visa Debit Petronas MYR 20.00', 16])]
    #[TestWith(['MAE Visa Debit Shell MYR 20.00', 1])]
    public function test_other_merchants_and_later_purchases_are_kept(string $second, int $minutes): void
    {
        $ingest = app(NotificationIngestService::class);
        $ingest->ingest('MAE Visa Debit Shell MYR 30.00', 'com.samsung.android.spay', now()->getTimestampMs());
        $this->travel(16)->minutes();
        $ingest->ingest('MAE Visa Debit Shell MYR 11.00', 'com.samsung.android.spay', now()->getTimestampMs());
        $this->travel($minutes === 1 ? 16 : 1)->minutes();

        $ingest->ingest($second, 'com.samsung.android.spay', now()->getTimestampMs());

        $this->assertDatabaseCount('transactions', 3);
    }

    public function test_a_hold_is_only_replaced_once(): void
    {
        $ingest = app(NotificationIngestService::class);

        foreach (['30.00', '29.99', '12.00'] as $amount) {
            $ingest->ingest("MAE Visa Debit Shell MYR {$amount}", 'com.samsung.android.spay', now()->getTimestampMs());
            $this->travel(1)->minutes();
        }

        $this->assertSame([2999, 1200], Transaction::orderBy('id')->pluck('amount_sen')->all());
    }

    #[TestWith(['MAE Visa Debit Shell MYR 29.99', 'com.samsung.android.spay', 'Shell', 'maybank'])]
    #[TestWith(['Maybank MAE Visa Debit Kedai Kopi Ah Seng RM 29.99', 'com.samsung.android.spay', 'Kedai Kopi Ah Seng', 'maybank'])]
    #[TestWith(['Visa Petron Jalan Ampang MYR29.99. (Maybank)', 'com.samsung.android.spay', 'Petron Jalan Ampang', 'maybank'])]
    #[TestWith(['CIMB Mastercard •• 1234 AEON MYR 29.99', 'com.samsung.android.spay', 'AEON', 'cimb'])]
    #[TestWith(['Mastercard Debit Caltex MYR 29.99', null, 'Caltex', 'maybank'])]
    public function test_reads_wallet_card_alerts(string $text, ?string $package, string $merchant, string $institution): void
    {
        $parsed = app(MalaysianNotificationParserService::class)->parse($text, $package);

        $this->assertSame(
            ['expense', 2999, $merchant, 'card'],
            [$parsed['type'] ?? null, $parsed['amount_sen'] ?? null, $parsed['merchant_or_note'] ?? null, $parsed['payment_method'] ?? null],
        );
        $this->assertContains($institution, $parsed['suggested_institutions']);
    }

    public function test_a_bank_alert_titled_maybank_is_not_read_as_a_card_purchase(): void
    {
        $parsed = app(MalaysianNotificationParserService::class)
            ->parse("Maybank You've received RM5.00 from ALI.", self::MAYBANK);

        $this->assertSame('income', $parsed['type']);
    }

    public function test_a_new_petrol_station_is_filed_under_transport(): void
    {
        app(NotificationIngestService::class)->ingest("You've paid RM9.00 to Petronas Mesra.", self::MAYBANK, 1);

        $this->assertSame($this->category('Transport')->id, Transaction::sole()->category_id);
    }

    public function test_a_secure2u_prompt_is_offered_for_logging(): void
    {
        $result = app(NotificationIngestService::class)
            ->ingest('Maybank You have a Maybank2u transaction to be approved', self::MAYBANK, now()->getTimestampMs());

        $this->assertSame('approval_prompt', $result['status']);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseHas('notification_logs', ['status' => 'approval_prompt', 'matched_account' => 'Maybank MAE']);
    }

    #[TestWith(['Secure2u activation successful'])]
    #[TestWith(['Your Secure2u transaction to be approved has expired'])]
    public function test_other_secure2u_notices_stay_unmatched(string $text): void
    {
        $this->assertSame('unparsed', app(NotificationIngestService::class)->ingest($text, self::MAYBANK, 1)['status']);
    }

    public function test_reads_a_bank_islam_alert_with_its_own_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 10:00:00', 'Asia/Kuala_Lumpur'));

        $parsed = app(MalaysianNotificationParserService::class)->parse(self::BIMB);

        $this->assertSame('MOHA**** BIN', $parsed['merchant_or_note']);
        $this->assertSame(100, $parsed['amount_sen']);
        $this->assertSame('2026-11-29', $parsed['transacted_on']);
        $this->assertSame('qr', $parsed['payment_method']);
        $this->assertSame('Bank Islam', $parsed['suggested_account']);
    }

    public function test_pasting_a_bank_islam_alert_records_it_once(): void
    {
        $bimb = Account::create(['name' => 'BIMB', 'type' => 'bank', 'institution' => 'bank_islam', 'balance_sen' => 5000]);
        $payload = ['raw_text' => self::BIMB, 'account_id' => $bimb->id];

        $this->post('/parse-notification', $payload)->assertSessionHasNoErrors();
        $this->post('/parse-notification', $payload)->assertSessionHasErrors('raw_text');

        $this->assertSame(4900, $bimb->refresh()->balance_sen);
        $this->assertSame($this->uncategorisedExpense(), Transaction::sole()->category_id);
    }

    public function test_two_equal_purchases_on_one_day_are_both_recorded(): void
    {
        $ingest = app(NotificationIngestService::class);
        $text = 'Payment of RM5.00 to ZUS COFFEE was successful';
        $first = now()->subHours(3)->getTimestampMs();

        $this->assertSame('recorded', $ingest->ingest($text, 'my.com.tngdigital.ewallet', $first)['status']);
        $this->assertSame('recorded', $ingest->ingest($text, 'my.com.tngdigital.ewallet', now()->getTimestampMs())['status']);

        $this->assertDatabaseCount('transactions', 2);
    }

    #[TestWith([0])]
    #[TestWith([4000])]
    public function test_a_reposted_notification_is_recorded_once(int $laterMs): void
    {
        $ingest = app(NotificationIngestService::class);
        $text = 'Payment of RM5.00 to ZUS COFFEE was successful';
        $ingest->ingest($text, 'my.com.tngdigital.ewallet', 1_795_900_000_000);

        $result = $ingest->ingest($text, 'my.com.tngdigital.ewallet', 1_795_900_000_000 + $laterMs);

        $this->assertSame('duplicate', $result['status']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_pasting_an_alert_that_was_already_captured_is_refused(): void
    {
        $text = 'Payment of RM5.00 to ZUS COFFEE was successful';
        app(NotificationIngestService::class)->ingest($text, 'my.com.tngdigital.ewallet', now()->getTimestampMs());

        $this->post('/parse-notification', ['raw_text' => $text, 'account_id' => $this->account('TNG eWallet')->id])
            ->assertSessionHasErrors('raw_text');

        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_a_merchant_filed_before_keeps_its_category(): void
    {
        $transport = $this->category('Transport');
        $this->record(['merchant_or_note' => 'AEON BIG', 'category_id' => $transport->id]);
        $ingest = app(NotificationIngestService::class);

        $ingest->ingest("You've paid RM40.00 to Aeon Big.", self::MAYBANK, 1);
        $ingest->ingest("You've paid RM9.00 to Aeon Big Express.", self::MAYBANK, 2);

        $this->assertSame($transport->id, Transaction::where('amount_sen', 4000)->sole()->category_id);
        $this->assertSame($this->uncategorisedExpense(), Transaction::where('amount_sen', 900)->sole()->category_id);
    }

    #[TestWith(['my.com.gxbank.app', 'gxbank'])]
    #[TestWith(['com.publicbank.pbengage.pbebank', 'public_bank'])]
    #[TestWith(['com.rhbgroup.rhbmobilebanking', 'rhb'])]
    #[TestWith(['my.com.hongleongconnect', 'hlb'])]
    #[TestWith(['com.cimb.cimbocto', 'cimb'])]
    #[TestWith(['my.com.myboost', 'boost'])]
    #[TestWith(['com.grabtaxi.passenger', 'grabpay'])]
    public function test_the_sending_app_chooses_the_account(string $package, string $institution): void
    {
        $account = Account::create(['name' => 'Mine', 'type' => 'bank', 'institution' => $institution, 'balance_sen' => 1000]);

        app(NotificationIngestService::class)->ingest('Payment of RM2.00 to SHOP was successful', $package, 1);

        $this->assertSame(800, $account->refresh()->balance_sen);
    }

    public function test_a_known_bank_without_an_account_is_not_charged_elsewhere(): void
    {
        $result = app(NotificationIngestService::class)->ingest("You've paid RM2.00 to SHOP.", 'my.com.gxbank.app', 1);

        $this->assertSame('no_account', $result['status']);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('unmatched', NotificationLog::sole()->status);
    }

    public function test_a_wallet_reload_raises_the_balance_without_counting_as_income(): void
    {
        $wallet = $this->account('TNG eWallet');
        $before = $wallet->balance_sen;

        app(NotificationIngestService::class)->ingest('Reload of RM50.00 was successful', 'my.com.tngdigital.ewallet', 1);

        $this->assertSame($before + 5000, $wallet->refresh()->balance_sen);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('monthSummary.income_sen', 0));
    }

    public function test_only_the_newest_thirty_alerts_are_kept_and_shown(): void
    {
        $ingest = app(NotificationIngestService::class);

        foreach (range(1, 32) as $number) {
            $ingest->ingest("Notice {$number}", self::MAYBANK, $number);
        }

        $this->assertDatabaseCount('notification_logs', 30);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('notificationLogs', 30)
            ->where('notificationLogs.0.raw_text', 'Notice 32')
            ->where('notificationLogs.29.raw_text', 'Notice 3'));
    }

    private function uncategorisedExpense(): int
    {
        return Category::where('kind', 'expense')->where('name', 'Uncategorised')->sole()->id;
    }
}
