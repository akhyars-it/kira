<?php

namespace App\Services;

class MalaysianNotificationParserService
{
    /**
     * Parse Malaysian bank/e-wallet alert text into structured transaction payload.
     */
    public function parse(string $rawText): ?array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $rawText));

        // 1. TNG eWallet: "Payment of RM12.50 to ZUS COFFEE was successful"
        if (preg_match('/Payment of RM\s?([\d,]+\.\d{2}) to (.+?) (?:was successful|is successful)/i', $clean, $m)) {
            return [
                'type' => 'expense',
                'amount_sen' => $this->toSen($m[1]),
                'merchant_or_note' => trim($m[2]),
                'suggested_account' => 'TNG eWallet',
                'reference_hash' => hash('sha256', now()->toDateString().'|'.$this->toSen($m[1]).'|'.strtolower(trim($m[2]))),
            ];
        }

        // 2. Maybank MAE / DuitNow QR: "You have paid RM 18.90 to KEDAI MAKAN via DuitNow QR"
        if (preg_match('/(?:paid|transferred) RM\s?([\d,]+\.\d{2}) to (.+?)(?: via| on|\.)/i', $clean, $m)) {
            return [
                'type' => 'expense',
                'amount_sen' => $this->toSen($m[1]),
                'merchant_or_note' => trim($m[2]),
                'suggested_account' => 'Maybank MAE',
                'reference_hash' => hash('sha256', now()->toDateString().'|'.$this->toSen($m[1]).'|'.strtolower(trim($m[2]))),
            ];
        }

        // 3. Incoming DuitNow / Transfer: "You have received RM 150.00 from AMIRUL"
        if (preg_match('/received RM\s?([\d,]+\.\d{2}) from (.+?)(?: via| on|\.)/i', $clean, $m)) {
            return [
                'type' => 'income',
                'amount_sen' => $this->toSen($m[1]),
                'merchant_or_note' => 'From '.trim($m[2]),
                'suggested_account' => 'Maybank MAE',
                'reference_hash' => hash('sha256', now()->toDateString().'|'.$this->toSen($m[1]).'|'.strtolower(trim($m[2]))),
            ];
        }

        return null;
    }

    public function paymentMethod(string $rawText): string
    {
        if (preg_match('/\bQR\b/i', $rawText)) {
            return 'qr';
        }

        return preg_match('/^\s*(?:TNG|Touch)|Payment of RM/i', $rawText) ? 'ewallet' : 'transfer';
    }

    private function toSen(string $rmString): int
    {
        return (int) round((float) str_replace(',', '', $rmString) * 100);
    }
}
