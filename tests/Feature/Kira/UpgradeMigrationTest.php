<?php

namespace Tests\Feature\Kira;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Runs against a real database file: SQLite cannot toggle foreign keys inside the
 * transaction that RefreshDatabase would wrap around the test.
 */
class UpgradeMigrationTest extends TestCase
{
    private const UPGRADE = '2026_11_29_000001_upgrade_kira_belanje_complete';

    private const SYNC = '2026_11_29_000003_sync_belanje_categories_and_account_groups';

    private string $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = tempnam(sys_get_temp_dir(), 'kira-upgrade-');
        config(['database.connections.sqlite.database' => $this->database]);
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        @unlink($this->database);

        parent::tearDown();
    }

    public function test_upgrading_an_installed_ledger_keeps_every_link_between_rows(): void
    {
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path, '.php') < self::UPGRADE) {
                Artisan::call('migrate', ['--path' => $path, '--realpath' => true, '--force' => true]);
            }
        }

        $commitmentId = DB::table('recurring_commitments')->insertGetId([
            'title' => 'Unifi', 'kind' => 'bill', 'account_id' => 1, 'category_id' => 3,
            'amount_sen' => 12900, 'due_day' => 5,
        ]);
        DB::table('budgets')->insert(['category_id' => 3, 'month' => '2026-11', 'limit_sen' => 100]);
        DB::table('transactions')->insert([
            'type' => 'expense', 'account_id' => 1, 'category_id' => 3,
            'recurring_commitment_id' => $commitmentId, 'amount_sen' => 12900,
            'merchant_or_note' => 'Unifi', 'transacted_on' => '2026-11-05', 'reference_hash' => 'abc',
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $transaction = DB::table('transactions')->sole();
        $this->assertSame($commitmentId, $transaction->recurring_commitment_id);
        $this->assertSame(1, $transaction->account_id);
        $this->assertSame(3, $transaction->category_id);
        $this->assertSame('qr', $transaction->payment_method);
        $this->assertSame('utility_bill', DB::table('recurring_commitments')->sole()->kind);
        $this->assertSame(3, DB::table('budgets')->sole()->category_id);
        $this->assertSame(
            ['mae/obsidian', 'tng/midnight'],
            DB::table('accounts')->orderBy('id')->get()
                ->map(fn ($account) => "{$account->institution}/{$account->card_theme}")->all(),
        );
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame(1, DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        // Constraints that existed before the table rebuilds still hold.
        $this->expectException(QueryException::class);
        DB::table('transactions')->insert([
            'type' => 'expense', 'account_id' => 1, 'amount_sen' => 1,
            'merchant_or_note' => 'Duplicate', 'transacted_on' => '2026-11-06', 'reference_hash' => 'abc',
        ]);
    }

    public function test_adding_iou_links_keeps_existing_ious_and_transactions(): void
    {
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path, '.php') <= self::UPGRADE) {
                Artisan::call('migrate', ['--path' => $path, '--realpath' => true, '--force' => true]);
            }
        }

        DB::table('ious')->insert([
            'direction' => 'owed_to_me', 'person_name' => 'Ali', 'amount_sen' => 100,
            'account_id' => 1, 'occurred_on' => '2026-11-01',
        ]);
        DB::table('transactions')->insert([
            'type' => 'expense', 'account_id' => 1, 'category_id' => 3, 'amount_sen' => 100,
            'merchant_or_note' => 'Teh', 'transacted_on' => '2026-11-05',
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(1, DB::table('ious')->sole()->account_id);
        $this->assertSame(3, DB::table('transactions')->sole()->category_id);
        $this->assertNull(DB::table('transactions')->sole()->iou_id);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_category_sync_removes_cash_only_when_it_has_no_history_and_groups_accounts(): void
    {
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path, '.php') < self::SYNC) {
                Artisan::call('migrate', ['--path' => $path, '--realpath' => true, '--force' => true]);
            }
        }

        $account = fn (string $name, string $institution, bool $counts = true) => DB::table('accounts')->insertGetId([
            'name' => $name, 'type' => 'cash', 'institution' => $institution, 'count_in_available_funds' => $counts,
        ]);
        $unused = $account('Cash', 'cash');
        $used = $account('Wallet', 'cash');
        $receiver = $account('Jar', 'cash');
        $asb = $account('ASB', 'asb');
        $excluded = $account('Rainy day', 'other', false);
        DB::table('transactions')->insert([
            'type' => 'transfer', 'account_id' => $used, 'to_account_id' => $receiver, 'amount_sen' => 100,
            'merchant_or_note' => 'Move', 'transacted_on' => '2026-11-05',
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $this->assertNull(DB::table('accounts')->find($unused));
        $this->assertNotNull(DB::table('accounts')->find($used));
        $this->assertNotNull(DB::table('accounts')->find($receiver));
        $this->assertSame('savings', DB::table('accounts')->find($asb)->account_group);
        $this->assertSame(0, DB::table('accounts')->find($asb)->count_in_available_funds);
        $this->assertSame('savings', DB::table('accounts')->find($excluded)->account_group);
        $this->assertSame('spending', DB::table('accounts')->where('name', 'Maybank MAE')->value('account_group'));
        $this->assertSame(18, DB::table('categories')->count());
    }

    public function test_a_fresh_install_starts_without_a_cash_account(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(['Maybank MAE', 'TNG eWallet'], DB::table('accounts')->orderBy('id')->pluck('name')->all());
    }

    public function test_the_upgrade_can_be_rolled_back_and_applied_again(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        Artisan::call('migrate:rollback', ['--step' => 3, '--force' => true]);
        $exitCode = Artisan::call('migrate', ['--force' => true]);

        $this->assertSame(0, $exitCode);
    }
}
