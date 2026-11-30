<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Names and phrases that mark a payment as moving money between the owner's accounts.
 * Kept in the database because alerts are read while no screen is open.
 */
class SelfTransferKeywords
{
    public const KEY = 'self_transfer_keywords';

    public const DEFAULTS = ['AMIRUL', 'AKHYAR', 'MOHAMAD', 'MOHA****', 'SELF TRANSFER', 'OWN ACCOUNT'];

    /** Anything shorter would match half of all names. */
    private const SHORTEST = 3;

    /**
     * @return list<string>
     */
    public function all(): array
    {
        $stored = DB::table('settings')->where('key', self::KEY)->value('value');

        return $stored === null ? self::DEFAULTS : (json_decode($stored, true) ?: []);
    }

    /** Saves a comma or line separated list. */
    public function save(string $list): void
    {
        $keywords = collect(preg_split('/[,\r\n]+/', $list))
            ->map(fn (string $keyword) => trim($keyword))
            ->filter(fn (string $keyword) => mb_strlen($keyword) >= self::SHORTEST)
            ->unique(fn (string $keyword) => mb_strtolower($keyword))
            ->take(20)
            ->values();

        DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => $keywords->toJson()]);
    }

    /**
     * Single words are looked for in the other party's name only, as an alert may
     * greet the owner by name. Phrases are looked for anywhere in the alert.
     */
    public function matches(string $counterparty, string $alert): bool
    {
        foreach ($this->all() as $keyword) {
            $pattern = '/'
                .(preg_match('/^\p{L}/u', $keyword) ? '(?<!\p{L})' : '')
                .preg_quote($keyword, '/')
                .(preg_match('/\p{L}$/u', $keyword) ? '(?!\p{L})' : '')
                .'/iu';

            if (preg_match($pattern, $counterparty) || (str_contains($keyword, ' ') && preg_match($pattern, $alert))) {
                return true;
            }
        }

        return false;
    }
}
