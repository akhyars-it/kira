<?php

namespace Tests\Feature\Kira;

use App\Models\Transaction;
use App\Services\LedgerBackupService;
use PHPUnit\Framework\Attributes\TestWith;

class DataSafetyTest extends KiraTestCase
{
    #[TestWith(['25/03/2026', '2026-03-25'])]
    #[TestWith(['05/03/2026', '2026-03-05'])]
    #[TestWith(['5-3-2026', '2026-03-05'])]
    #[TestWith(['5 Mar 2026', '2026-03-05'])]
    #[TestWith(['05/03/26', '2026-03-05'])]
    #[TestWith(['2026-03-05', '2026-03-05'])]
    public function test_statement_dates_are_read_day_first(string $written, string $expected): void
    {
        $this->import("{$written},Lunch,10.00,")->assertSessionHasNoErrors();

        $this->assertSame($expected, Transaction::sole()->transacted_on->toDateString());
    }

    public function test_an_impossible_statement_date_imports_nothing(): void
    {
        $this->import("01/03/2026,Fine,1.00,\n31/02/2026,Lunch,10.00,")->assertSessionHasErrors('file');

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_identical_rows_are_kept_and_a_second_import_skips_them(): void
    {
        $rows = "01/11/2026,Parking,3.00,\n01/11/2026,Parking,3.00,";

        $this->import($rows);
        $this->import($rows);

        $this->assertDatabaseCount('transactions', 2);
    }

    #[TestWith(['', 'Untitled entry'])]
    #[TestWith(["  Nasi \t  Lemak ", 'Nasi Lemak'])]
    public function test_descriptions_are_tidied_when_saved(string $written, string $saved): void
    {
        $this->assertSame($saved, $this->record(['merchant_or_note' => $written])->merchant_or_note);
    }

    public function test_long_descriptions_are_cut_to_the_limit(): void
    {
        $this->import('01/11/2026,'.str_repeat('é', 300).',1.00,');

        $this->assertSame(255, mb_strlen(Transaction::sole()->merchant_or_note));
    }

    public function test_a_backup_with_unusable_descriptions_still_restores(): void
    {
        $this->record();
        $this->record();
        $snapshot = app(LedgerBackupService::class)->snapshot();
        $snapshot['transactions'][0]['merchant_or_note'] = '';
        $snapshot['transactions'][1]['merchant_or_note'] = str_repeat('A', 300);

        $this->post('/restore/json', ['snapshot' => json_encode($snapshot)])->assertSessionHasNoErrors();

        $this->assertSame(
            ['Untitled entry', str_repeat('A', 255)],
            Transaction::orderBy('id')->pluck('merchant_or_note')->all(),
        );
    }

    public function test_adjustments_survive_a_backup_round_trip(): void
    {
        $this->post("/accounts/{$this->account('Cash')->id}/adjust", ['balance_sen' => 100]);
        $snapshot = app(LedgerBackupService::class)->snapshot();

        $this->post('/restore/json', ['snapshot' => json_encode($snapshot)])->assertSessionHasNoErrors();

        $this->assertSame('out', Transaction::sole()->adjustment_flow);
    }

    private function import(string $rows)
    {
        return $this->post('/import-csv', [
            'csv_text' => "date,description,debit,credit\n{$rows}\n",
            'account_id' => $this->account('Cash')->id,
            'category_id' => $this->category()->id,
        ]);
    }
}
