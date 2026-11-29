<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Services\LedgerBackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

/**
 * Uses migrations without a wrapping transaction, as SQLite cannot vacuum inside one.
 */
class DatabaseSnapshotTest extends TestCase
{
    use DatabaseMigrations;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir().'/kira-snapshot-'.uniqid();
        $this->app->useStoragePath($this->storage);
        File::ensureDirectoryExists($this->storage.'/framework/views');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    public function test_restoring_first_copies_the_current_database_aside(): void
    {
        $backup = app(LedgerBackupService::class);
        $snapshot = json_encode($backup->snapshot());
        Account::where('name', 'Maybank MAE')->update(['name' => 'Before restore']);

        $backup->restore($snapshot);

        $copies = File::glob(storage_path('app/backups/pre-restore-*.sqlite'));
        $this->assertCount(1, $copies);
        $names = (new PDO('sqlite:'.$copies[0]))->query('select name from accounts')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('Before restore', $names);
        $this->assertDatabaseHas('accounts', ['name' => 'Maybank MAE']);
    }

    public function test_only_the_newest_five_copies_are_kept(): void
    {
        $backup = app(LedgerBackupService::class);
        $snapshot = json_encode($backup->snapshot());

        foreach (range(1, 7) as $attempt) {
            $backup->restore($snapshot);
        }

        $this->assertCount(5, File::glob(storage_path('app/backups/pre-restore-*.sqlite')));
    }
}
