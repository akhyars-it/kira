<?php

namespace App\Console\Commands;

use App\Services\NotificationIngestService;
use Illuminate\Console\Command;

class IngestNotificationCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'kira:ingest-notification
                            {payload : Base64-encoded notification text}
                            {--package= : Source Android package name}
                            {--post-time= : When Android posted it, in milliseconds}';

    /**
     * @var string
     */
    protected $description = 'Ingest a captured Android notification into the Kira ledger';

    public function handle(NotificationIngestService $ingest): int
    {
        $decoded = base64_decode((string) $this->argument('payload'), true);

        if ($decoded === false || trim($decoded) === '') {
            $this->error('Invalid payload.');

            return self::FAILURE;
        }

        // The Android shell passes quoted values; a direct caller may not strip them.
        $package = trim((string) $this->option('package'), '"\' ');
        $postTime = trim((string) $this->option('post-time'), '"\' ');

        $result = $ingest->ingest(
            $decoded,
            $package === '' ? null : $package,
            ctype_digit($postTime) && $postTime !== '0' ? (int) $postTime : null,
        );

        $this->line(json_encode($result));

        return $result['status'] === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
