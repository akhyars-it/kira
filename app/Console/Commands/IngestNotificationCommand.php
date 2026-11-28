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
                            {--package= : Source Android package name}';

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

        $result = $ingest->ingest($decoded, $this->option('package'));

        $this->line(json_encode($result));

        return $result['status'] === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
