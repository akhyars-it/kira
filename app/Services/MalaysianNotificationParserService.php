<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Reads Malaysian bank and e-wallet alert text into a transaction payload.
 */
class MalaysianNotificationParserService
{
    private const AMOUNT = '(?:RM|MYR)\s?([\d,]+(?:\.\d{1,2})?)(?!\.?\d)';

    /** How Samsung Wallet names a card, such as "MAE Visa Debit" or "CIMB Mastercard". */
    private const CARD_LABEL = '(?:(?:MAE|Maybank|CIMB|RHB|Public Bank|Hong Leong|HLB)\b(?:\s+(?:Visa|Master\s?card)\b)?|(?:Visa|Master\s?card)\b)'
        .'(?:\s+(?:Debit|Credit|Platinum|Gold|Signature|Classic|Infinite|Card)\b)*(?:\s*[•*·x]{1,4}\s?\d{4})?';

    /** How an alert addresses the owner: "You've", "You have just", "You have successfully". */
    private const YOU = 'You(?:\'ve| have)?(?:\s+(?:just|successfully))*\s+';

    private const MONTH = '(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*';

    /**
     * Where a merchant name stops: "via", a date or time, a success phrase, or the end
     * of the sentence. Full stops after common abbreviations do not end a sentence.
     */
    private const END = '(?=\s+via\s'
        .'|\s+on\s+\d{1,2}(?:[\/\-.]\d{1,2}|(?:st|nd|rd|th)?[\s\-]'.self::MONTH.'\b|'.self::MONTH.'\d{2}\b)'
        .'|\s+at\s+\d{1,2}(?:[:.]\d{2}|\s?[AP]M\b)'
        .'|\s+(?:(?:is|was|has been)\s+)?(?:successful|successfully|completed)\b'
        .'|[!?;]'
        .'|\.\s*$'
        .'|(?<!\bSdn)(?<!\bCo)(?<!\bSt)(?<!\bJln)(?<!\bDr)(?<!\bMr)(?<!\bMrs)(?<!\bMs)(?<!\bNo)(?<!\bSg)(?<!\bKg)(?<!\bTmn)(?<!\bBdr)(?<!\bHj)(?<!\b(?-i:[A-Z]))\.\s+(?=(?-i:[A-Z]))'
        .'|\s*$)';

    /** Marketing wording. These alerts are never recorded. */
    private const PROMO = '/\bcash\s?back\b|\bwin up to\b|\bvouchers?\b|%\s?off\b|\bpromo(?:tion)?s?\b/i';

    /** Alerts that mention money without any having moved. */
    private const NOT_A_PAYMENT = '/\b(?:failed|unsuccessful|declined|rejected|insufficient|cancelled|TAC|OTP|verification code|is due|due on|due date|reminder|will be (?:debited|charged)|request(?:ed|ing|s)?|we(?:\'ve| have) received)\b/i';

    /**
     * Account institutions and display name for each source.
     *
     * @var array<string, array{name: string, institutions: list<string>, mention: string}>
     */
    private const SOURCES = [
        'gxbank' => ['name' => 'GXBank', 'institutions' => ['gxbank'], 'mention' => '/\bGX\s?Bank\b/i'],
        'tng' => ['name' => 'TNG eWallet', 'institutions' => ['tng'], 'mention' => '/\bTNG\b|Touch\s?[\'n&]+\s?Go/i'],
        'public_bank' => ['name' => 'Public Bank', 'institutions' => ['public_bank'], 'mention' => '/\bPublic Bank\b|\bPBe/i'],
        'rhb' => ['name' => 'RHB', 'institutions' => ['rhb'], 'mention' => '/\bRHB\b/i'],
        'hlb' => ['name' => 'Hong Leong', 'institutions' => ['hlb'], 'mention' => '/\bHong Leong\b|\bHLB\b/i'],
        'cimb' => ['name' => 'CIMB', 'institutions' => ['cimb'], 'mention' => '/\bCIMB\b/i'],
        'boost' => ['name' => 'Boost', 'institutions' => ['boost'], 'mention' => '/\bBoost\b/i'],
        'grabpay' => ['name' => 'GrabPay', 'institutions' => ['grabpay'], 'mention' => '/\bGrabPay\b/i'],
        'maybank' => ['name' => 'Maybank MAE', 'institutions' => ['mae', 'maybank'], 'mention' => '/\bMaybank|\bMAE\b|\bM2U\b/i'],
        'bank_islam' => ['name' => 'Bank Islam', 'institutions' => ['bank_islam'], 'aliases' => ['bimb', 'bank islam'], 'mention' => '/\bBank Islam\b|\bBIMB\b/i'],
        // Banks without their own institution are matched by account name.
        'ambank' => ['name' => 'AmBank', 'institutions' => [], 'mention' => '/\bAmBank\b/i'],
        'alliance' => ['name' => 'Alliance Bank', 'institutions' => [], 'mention' => '/\bAlliance\b/i'],
        'ryt' => ['name' => 'Ryt Bank', 'institutions' => [], 'mention' => '/\bRyt\s?Bank\b/i'],
    ];

    private const WALLETS = ['tng', 'boost', 'grabpay'];

    /** Samsung Wallet pays with another bank's card, so it is not an account itself. */
    public const SAMSUNG_WALLET = 'samsung_wallet';

    /** Cards Samsung Wallet alerts are matched to by name. */
    private const WALLET_CARDS = ['maybank', 'cimb', 'hlb', 'public_bank', 'rhb'];

    private const WALLET_PROMO = '/\b(?:coupons?|vouchers?|cashback|rewards?|points|deals?|boarding pass(?:es)?)\b/i';

    public function __construct(private SelfTransferKeywords $keywords) {}

    /**
     * @return array{type: string, adjustment_flow: ?string, amount_sen: int, merchant_or_note: string,
     *     suggested_account: ?string, suggested_institutions: list<string>, transacted_on: string,
     *     has_alert_time: bool, occurred_at: ?string, is_self_transfer: bool, payment_method: string,
     *     reference_hash: string}|null
     */
    public function parse(string $rawText, ?string $package = null, ?int $postTimeMs = null): ?array
    {
        $text = $this->clean($rawText);

        if ($this->isPromo($text, $package) || preg_match(self::NOT_A_PAYMENT, $text)) {
            return null;
        }

        $source = $this->sourceForPackage($package);
        $isWallet = $source === self::SAMSUNG_WALLET;
        $card = $this->matchCardPayment($text, $source);
        $isCard = $card !== null;
        $found = $card ?? ($isWallet
            ? $this->matchSamsungWallet($text)
            : $this->matchBankIslam($text)
                ?? $this->matchIncoming($text)
                ?? $this->matchReload($text, $source ?? $this->sourceMentioned($text))
                ?? $this->matchOutgoing($text));

        if ($found === null || $found['amount_sen'] < 1) {
            return null;
        }

        // The sending app is certain; a bank named in the text is next; wording is a guess.
        $suggested = $isWallet || $isCard
            ? $found['usual_source']
            : $source ?? $this->sourceMentioned($text) ?? $found['usual_source'];
        $merchant = $found['merchant_or_note'];
        [$date, $time] = $this->alertTimestamp($text);
        $postedAt = $postTimeMs === null ? null : Carbon::createFromTimestampMs($postTimeMs)->setTimezone(config('app.timezone'));
        $transactedOn = $date ?? ($postedAt ?? now())->toDateString();
        $key = $found['amount_sen'].'|'.mb_strtolower($merchant);

        // The alert's own time is the same however the text arrives. Android's post time
        // comes next. With neither, one alert a day per amount and merchant.
        $hash = match (true) {
            $time !== null => "alert|{$transactedOn} {$time}|{$key}|{$found['type']}",
            $postTimeMs !== null => "post|{$postTimeMs}|{$package}|{$key}|{$found['type']}",
            default => "{$transactedOn}|{$key}",
        };

        return [
            'type' => $found['type'],
            'adjustment_flow' => $found['type'] === 'adjustment' ? 'in' : null,
            'amount_sen' => $found['amount_sen'],
            'merchant_or_note' => $merchant,
            'suggested_account' => $suggested ? self::SOURCES[$suggested]['name'] : null,
            'suggested_institutions' => $suggested ? self::SOURCES[$suggested]['institutions'] : [],
            'transacted_on' => $transactedOn,
            'has_alert_time' => $time !== null,
            'occurred_at' => $time === null ? null : "{$transactedOn} {$time}",
            'is_self_transfer' => $found['type'] !== 'adjustment' && $this->keywords->matches($merchant, $text),
            'payment_method' => match (true) {
                $isCard => 'card',
                $isWallet => preg_match('/\bQR\b|DuitNow/i', $text) ? 'qr' : 'card',
                default => $this->paymentMethod($text, $suggested),
            },
            'reference_hash' => hash('sha256', $hash),
        ];
    }

    /**
     * The account behind a payment alert that gives no amount, such as Samsung
     * Wallet's "Payment completed. Tap for details.". Null for any other alert.
     *
     * @return array{suggested_account: string, suggested_institutions: list<string>}|null
     */
    public function paymentWithoutAmount(string $rawText, ?string $package = null): ?array
    {
        $text = $this->clean($rawText);

        if (preg_match('/'.self::AMOUNT.'/i', $text) || preg_match(self::NOT_A_PAYMENT, $text)) {
            return null;
        }

        $source = $this->sourceForPackage($package);
        $isWallet = $source === self::SAMSUNG_WALLET;
        $isPayment = stripos($text, 'Payment completed. Tap for details.') !== false
            || ($isWallet && preg_match('/\b(?:paid|payment (?:completed|successful|made)|(?:purchase|transaction) (?:completed|successful))\b/i', $text));

        if (! $isPayment) {
            return null;
        }

        $card = $isWallet ? $this->walletCard($text) : ($source ?? $this->sourceMentioned($text) ?? 'maybank');

        return [
            'suggested_account' => self::SOURCES[$card]['name'],
            'suggested_institutions' => self::SOURCES[$card]['institutions'],
        ];
    }

    public function isPromo(string $rawText, ?string $package = null): bool
    {
        $text = $this->clean($rawText);

        return preg_match(self::PROMO, $text) === 1
            || ($this->sourceForPackage($package) === self::SAMSUNG_WALLET && preg_match(self::WALLET_PROMO, $text) === 1);
    }

    public function clean(string $rawText): string
    {
        $text = str_replace(['’', '‘'], "'", mb_scrub($rawText));

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * The bank or wallet behind an Android package name.
     */
    public function sourceForPackage(?string $package): ?string
    {
        if ($package === null || $package === '') {
            return null;
        }

        $package = strtolower($package);
        $segments = preg_split('/[._]/', $package);
        $contains = fn (string ...$needles) => collect($needles)->contains(fn ($needle) => str_contains($package, $needle));
        $startsSegment = fn (string $prefix) => collect($segments)->contains(fn ($segment) => str_starts_with($segment, $prefix));

        return match (true) {
            $contains('samsung.android.spay') => self::SAMSUNG_WALLET,
            $contains('bankislam', 'bimb') => 'bank_islam',
            $contains('gxbank') => 'gxbank',
            $contains('tngdigital') => 'tng',
            $contains('pbebank', 'publicbank') => 'public_bank',
            $contains('rhbgroup') || $startsSegment('rhb') => 'rhb',
            $contains('hongleong') || $startsSegment('hlb') => 'hlb',
            $contains('cimb') => 'cimb',
            $contains('myboost') => 'boost',
            $contains('grabtaxi') => 'grabpay',
            $contains('maybank') || $startsSegment('m2u') || in_array('mae', $segments, true) => 'maybank',
            $contains('ambank') => 'ambank',
            $contains('alliancebank') => 'alliance',
            $contains('rytbank') => 'ryt',
            default => null,
        };
    }

    /**
     * Null for no source, and for Samsung Wallet, which has no account of its own.
     *
     * @return array{name: string, institutions: list<string>, aliases?: list<string>}|null
     */
    public function describeSource(?string $source): ?array
    {
        return self::SOURCES[$source ?? ''] ?? null;
    }

    public function sourceMentioned(string $text): ?string
    {
        foreach (self::SOURCES as $key => $source) {
            // A reload "to TNG" names the destination, not the account that paid.
            if (preg_match($source['mention'], preg_replace('/\b(?:to|at|from)\s+.*$/i', '', $text))) {
                return $key;
            }
        }

        return null;
    }

    private function matchBankIslam(string $text): ?array
    {
        $pattern = '/(?<yours>Your )?(?<kind>QR transfer|DuitNow transfer|Fund transfer|Instant transfer|Payment|(?<=Your )transfer) of '
            .self::AMOUNT.' to (?<merchant>.+?)(?<dated> on \d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}(?:\s+\d{1,2}:\d{2}(?::\d{2})?\s*(?:AM|PM)?)?)? (?:is|was) successful/i';

        if (! preg_match($pattern, $text, $m)) {
            return null;
        }

        $kind = strtolower($m['kind']);
        $isBankIslam = $m['yours'] !== '' || ($m['dated'] ?? '') !== ''
            || in_array($kind, ['qr transfer', 'duitnow transfer', 'instant transfer'], true);
        // Drop the masked account number that can follow the name.
        $merchant = preg_replace('/\s*\/\s*\*+\d+$/', '', $m['merchant']);

        return $this->found(
            'expense',
            $m[3],
            preg_replace('/\s+via\s.*$/i', '', $merchant),
            'Payment',
            $isBankIslam ? 'bank_islam' : ($kind === 'payment' ? 'tng' : 'maybank'),
        );
    }

    private function matchIncoming(string $text): ?array
    {
        // "ALI has transferred RM10 to you"
        if (preg_match('/(?:^|[.!:]\s+)(?<sender>[^.!:]+?)\s+(?:has\s+)?(?:transferred|paid|sent)\s+'.self::AMOUNT.'\s+to you\b/i', $text, $m)) {
            return $this->found('income', $m[2], 'From '.$m['sender'], 'Money received', 'maybank');
        }

        $patterns = [
            // "RM1.00 received from *Maybank Berhad via DuitNow"
            '/'.self::AMOUNT.'\s+received\s+from\s+\*?(?<merchant>.+?)'.self::END.'/i',
            // "QR transfer of RM1.00 from ALI"
            '/\b(?:QR|DuitNow|Fund|Instant) transfer of\s+'.self::AMOUNT.'\s+from\s+\*?(?<merchant>.+?)'.self::END.'/i',
            '/(?<you>'.self::YOU.')?\breceived\s+(?:an?\s+(?:(?:QR|DuitNow|fund|instant)\s+)?transfer\s+of\s+)?'.self::AMOUNT.'(?:\s+from\s+\*?(?<merchant>.+?)'.self::END.')?/i',
            '/\bPayment of\s+'.self::AMOUNT.'\s+(?:has been\s+)?received\s+from\s+(?<merchant>.+?)'.self::END.'/i',
        ];

        foreach ($patterns as $pattern) {
            if (! preg_match($pattern, $text, $m)) {
                continue;
            }

            $merchant = $this->merchant($m['merchant'] ?? '', $text);

            // Without a sender, only wording addressed to the owner counts.
            if ($merchant === '' && trim($m['you'] ?? '') === '') {
                continue;
            }

            $amount = ($m['you'] ?? null) === null ? $m[1] : $m[2];

            return $this->found('income', $amount, $merchant === '' ? '' : 'From '.$merchant, 'Money received', 'maybank');
        }

        return null;
    }

    /**
     * Topping up a wallet moves your own money, so it is not spending. Phone credit,
     * and money a bank sends out, are.
     */
    private function matchReload(string $text, ?string $source): ?array
    {
        if (! preg_match('/\bReload of\s+'.self::AMOUNT.'(?:\s+(?:to|for|into)\s+(?<target>.+?)'.self::END.')?/i', $text, $m)) {
            return null;
        }

        $target = $this->merchant($m['target'] ?? '', $text);
        $isPhoneNumber = preg_match('/^\+?[\d\s\-*]{7,}$/', $target) === 1;
        $isSpending = $isPhoneNumber || ($source !== null && ! in_array($source, self::WALLETS, true));

        return $this->found(
            $isSpending ? 'expense' : 'adjustment',
            $m[1],
            $isSpending && $target !== '' ? 'Reload '.$target : '',
            $isSpending ? 'Reload' : 'Wallet reload',
            'tng',
        );
    }

    private function matchOutgoing(string $text): ?array
    {
        $merchant = '(?:\s+(?:to|at|for)\s+(?<merchant>.+?)'.self::END.')?';

        $patterns = [
            ['/\b(?:DuitNow QR\s+)?Payment of\s+'.self::AMOUNT.$merchant.'/i', 'Payment', 'tng'],
            ['/\bFund Transfer of\s+'.self::AMOUNT.$merchant.'/i', 'Fund transfer', 'maybank'],
            ['/(?<you>\b'.self::YOU.')?\b(?:paid|transferred)\s+'.self::AMOUNT.$merchant.'/i', 'Payment', 'maybank'],
        ];

        foreach ($patterns as [$pattern, $fallback, $usualSource]) {
            if (! preg_match($pattern, $text, $m)) {
                continue;
            }

            $name = $this->merchant($m['merchant'] ?? '', $text);
            $isVerb = array_key_exists('you', $m);

            if ($isVerb && $name === '' && trim($m['you']) === '') {
                continue;
            }

            return $this->found('expense', $isVerb ? $m[2] : $m[1], $name, $fallback, $usualSource);
        }

        return null;
    }

    /**
     * A card purchase written as "<card> <merchant> MYR <amount>". Samsung Wallet may
     * use RM too. Pasted text must use MYR, which bank apps do not.
     */
    private function matchCardPayment(string $text, ?string $source): ?array
    {
        if ($source !== null && $source !== self::SAMSUNG_WALLET) {
            return null;
        }

        $currency = $source === self::SAMSUNG_WALLET ? '(?:RM|MYR)' : 'MYR';
        $pattern = '/^(?<card>'.self::CARD_LABEL.')\s+(?<merchant>.+?)\s+(?='.$currency.'\s?\d)'.self::AMOUNT.'/iu';

        if (! preg_match($pattern, $text, $m)) {
            return null;
        }

        // A title such as "Maybank" can come before the card's full name.
        $merchant = trim(preg_replace('/^(?:'.self::CARD_LABEL.'\s+)+/iu', '', $m['merchant']), ' .,:-');

        // Sentences and separators mean this is some other kind of alert.
        if ($merchant === ''
            || preg_match('/[•·|]|\b(?:paid|payment|purchase|transaction|transfer(?:red)?|received|completed|refund(?:ed)?|reload|top[ -]?up|you(?:\'ve)?|at)\b/iu', $merchant)
            || preg_match('/^(?:'.self::CARD_LABEL.')$/iu', $merchant)) {
            return null;
        }

        return $this->found('expense', $m[3], $merchant, 'Card payment', $this->walletCard($m['card']));
    }

    /** Maybank asks for approval in its app and gives no amount. */
    public function isApprovalPrompt(string $rawText): bool
    {
        $text = $this->clean($rawText);

        return preg_match('/transaction to be approved|secure2u/i', $text) === 1
            && ! preg_match('/'.self::AMOUNT.'/i', $text)
            && ! preg_match('/\b(?:failed|unsuccessful|declined|rejected|cancelled|expired|activat\w*)\b/i', $text);
    }

    /**
     * A card or QR payment made through Samsung Wallet. The card named in the alert
     * chooses the account, and Maybank is assumed when none is.
     */
    private function matchSamsungWallet(string $text): ?array
    {
        if (! preg_match('/'.self::AMOUNT.'/i', $text, $m)
            || ! preg_match('/\b(?:paid|payment|purchase|transaction)\b|[•·]/iu', $text)
            || preg_match('/\b(?:received|refund(?:ed)?|top[ -]?up|reload)\b/i', $text)) {
            return null;
        }

        $merchant = preg_match('/\b(?:paid|payment|purchase|'.self::AMOUNT.')\s+(?:at|to)\s+(?<merchant>.+?)'.self::END.'/i', $text, $at)
            ? $this->merchant(preg_replace('/\s+(?:with|using)\s.*$|\s*[•·|].*$/iu', '', $at['merchant']), $text)
            : '';

        // The shop's own name must not pick the card.
        $rest = $merchant === '' ? $text : str_ireplace($merchant, '', $text);

        return $this->found('expense', $m[1], $merchant, 'Samsung Wallet payment', $this->walletCard($rest));
    }

    /** The card a Samsung Wallet alert names, assuming Maybank when it names none. */
    private function walletCard(string $text): string
    {
        return collect(self::WALLET_CARDS)
            ->first(fn (string $key) => preg_match(self::SOURCES[$key]['mention'], $text) === 1, 'maybank');
    }

    /**
     * @return array{type: string, amount_sen: int, merchant_or_note: string, usual_source: string}
     */
    private function found(string $type, string $amount, string $merchant, string $fallback, string $usualSource): array
    {
        $merchant = trim($merchant);

        return [
            'type' => $type,
            'amount_sen' => (int) round((float) str_replace(',', '', $amount) * 100),
            'merchant_or_note' => mb_substr($merchant === '' ? $fallback : $merchant, 0, 255),
            'usual_source' => $usualSource,
        ];
    }

    /**
     * Tidy a captured name, keeping the full stop that belongs to "Bhd.".
     */
    private function merchant(string $captured, string $text): string
    {
        $name = rtrim(trim($captured), ' ,.-');

        return preg_match('/\bBhd$/i', $name) && str_contains($text, $name.'.') ? $name.'.' : $name;
    }

    /**
     * The date and time printed in the alert, when it has them.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function alertTimestamp(string $text): array
    {
        $date = '(?:(\d{1,2})\s*('.self::MONTH.')\s*(\d{4}|\d{2})|(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4}))';
        $time = '(?:,?\s+(?:at\s+)?(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([AP]M)?)?';

        if (! preg_match('/\bon\s+'.$date.$time.'/i', $text, $m)) {
            return [null, null];
        }

        $m = array_pad($m, 11, '');
        [$day, $month, $year] = $m[1] !== ''
            ? [(int) $m[1], (int) Carbon::parse('1 '.substr($m[2], 0, 3).' 2000')->month, (int) $m[3] + (strlen($m[3]) === 2 ? 2000 : 0)]
            : [(int) $m[4], (int) $m[5], (int) $m[6]];

        if (! checkdate($month, $day, $year)) {
            return [null, null];
        }

        $on = sprintf('%04d-%02d-%02d', $year, $month, $day);

        // A date ahead of today is a due date or a typo, not when money moved.
        if ($on > now()->addDay()->toDateString()) {
            return [null, null];
        }

        if ($m[7] === '') {
            return [$on, null];
        }

        $hour = (int) $m[7];

        if ($m[10] !== '') {
            $hour = $hour % 12 + (strtoupper($m[10]) === 'PM' ? 12 : 0);
        }

        return [$on, sprintf('%02d:%02d:%02d', $hour, (int) $m[8], (int) $m[9])];
    }

    private function paymentMethod(string $text, ?string $source): string
    {
        if (preg_match('/\bQR\b/i', $text)) {
            return 'qr';
        }

        return in_array($source, self::WALLETS, true) ? 'ewallet' : 'transfer';
    }
}
