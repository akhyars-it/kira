<?php

namespace App\Services;

use App\Models\ImportBatch;
use App\Models\Transaction;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StatementCsvImportService
{
    public function __construct(private TransactionLedgerService $ledger) {}

    public function import(string $filePath, string $originalName, int $accountId, int $defaultCategoryId): ImportBatch
    {
        return DB::transaction(fn () => $this->importRows($filePath, $originalName, $accountId, $defaultCategoryId));
    }

    private function importRows(string $filePath, string $originalName, int $accountId, int $defaultCategoryId): ImportBatch
    {
        $batch = ImportBatch::create([
            'filename' => $originalName,
            'source_type' => 'csv',
        ]);

        $handle = fopen($filePath, 'r');
        $header = fgetcsv($handle); // Expected columns: date, description, debit, credit

        $imported = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 3 || empty(trim($row[0]))) {
                continue;
            }

            try {
                $date = Carbon::parse(trim($row[0]))->toDateString();
            } catch (InvalidFormatException) {
                throw ValidationException::withMessages([
                    'file' => 'Unreadable date "'.trim($row[0]).'". Use YYYY-MM-DD. Nothing was imported.',
                ]);
            }

            $desc = trim($row[1]);
            $debit = (float) str_replace([',', 'RM', ' '], '', $row[2] ?? '0');
            $credit = (float) str_replace([',', 'RM', ' '], '', $row[3] ?? '0');

            if ($debit <= 0 && $credit <= 0) {
                continue;
            }

            $type = $debit > 0 ? 'expense' : 'income';
            $amountSen = (int) round(($debit > 0 ? $debit : $credit) * 100);
            $hash = hash('sha256', "{$accountId}|{$date}|{$type}|{$amountSen}|".strtolower($desc));

            if (Transaction::where('reference_hash', $hash)->exists()) {
                $skipped++;

                continue;
            }

            $this->ledger->record([
                'type' => $type,
                'account_id' => $accountId,
                'category_id' => $defaultCategoryId,
                'import_batch_id' => $batch->id,
                'amount_sen' => $amountSen,
                'merchant_or_note' => $desc,
                'transacted_on' => $date,
                'source' => 'csv_import',
                'payment_method' => 'transfer',
                'reference_hash' => $hash,
            ]);

            $imported++;
        }

        fclose($handle);

        $batch->update([
            'imported_count' => $imported,
            'skipped_duplicates' => $skipped,
        ]);

        return $batch;
    }
}
