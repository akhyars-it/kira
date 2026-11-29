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
    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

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
        $occurrences = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 3 || empty(trim($row[0]))) {
                continue;
            }

            $date = $this->parseDate(trim($row[0]));

            $desc = trim($row[1]);
            $debit = (float) str_replace([',', 'RM', ' '], '', $row[2] ?? '0');
            $credit = (float) str_replace([',', 'RM', ' '], '', $row[3] ?? '0');

            if ($debit <= 0 && $credit <= 0) {
                continue;
            }

            $type = $debit > 0 ? 'expense' : 'income';
            $amountSen = (int) round(($debit > 0 ? $debit : $credit) * 100);

            if ($amountSen < 1) {
                continue;
            }

            // Identical rows are separate payments, told apart by their order in the file.
            // The first keeps the plain key, so earlier imports are still recognised.
            $key = "{$accountId}|{$date}|{$type}|{$amountSen}|".strtolower($desc);
            $occurrence = $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
            $hash = hash('sha256', $occurrence === 1 ? $key : "{$key}|{$occurrence}");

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

    /**
     * Malaysian statements put the day first, which Carbon would read as the month.
     */
    private function parseDate(string $value): string
    {
        if (preg_match('/^(\d{1,2})([\/\-.])(\d{1,2})\2(\d{4}|\d{2})(?:\s.*)?$/', $value, $m)) {
            return $this->calendarDate((int) $m[1], (int) $m[3], $m[4], $value);
        }

        if (preg_match('/^(\d{1,2})[\s\-]([A-Za-z]{3,9})[\s\-,]+(\d{4}|\d{2})(?:\s.*)?$/', $value, $m)) {
            $month = array_search(strtolower(substr($m[2], 0, 3)), self::MONTHS, true);

            return $this->calendarDate((int) $m[1], $month === false ? 0 : $month + 1, $m[3], $value);
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (InvalidFormatException) {
            $this->rejectDate($value);
        }
    }

    private function calendarDate(int $day, int $month, string $year, string $value): string
    {
        $year = strlen($year) === 2 ? 2000 + (int) $year : (int) $year;

        if (! checkdate($month, $day, $year)) {
            $this->rejectDate($value);
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function rejectDate(string $value): never
    {
        throw ValidationException::withMessages([
            'file' => 'Unreadable date "'.$value.'". Use DD/MM/YYYY or YYYY-MM-DD. Nothing was imported.',
        ]);
    }
}
