<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Copies the whole SQLite database aside, so a destructive step can be undone.
 */
class DatabaseSnapshotService
{
    private const KEEP = 5;

    /**
     * Must run outside a database transaction: SQLite cannot vacuum inside one.
     *
     * @return string Path of the new copy.
     */
    public function create(string $label = 'pre-restore'): string
    {
        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        $path = $directory.'/'.$label.'-'.now()->format('Ymd-His-u').'.sqlite';

        DB::statement('VACUUM INTO ?', [$path]);

        $this->prune($directory, $label);

        return $path;
    }

    private function prune(string $directory, string $label): void
    {
        $copies = File::glob($directory.'/'.$label.'-*.sqlite');
        rsort($copies);

        File::delete(array_slice($copies, self::KEEP));
    }
}
