import type { Account, ExpensePrefill, Institution, NativeDiagnostic, NotificationLogItem } from '@/types/kira';
import { toISO, todayISO } from './format';

/** Kept in step with MalaysianNotificationParserService::paymentWithoutAmount(). */
const PHRASE = /payment completed\. tap for details\./i;
const PAYMENT = /\b(?:paid|payment (?:completed|successful|made)|(?:purchase|transaction) (?:completed|successful))\b/i;
const AMOUNT = /(?:RM|MYR)\s?\d/i;
const NOT_A_PAYMENT = /\b(?:failed|unsuccessful|declined|rejected|cancelled)\b/i;

/** Cards Samsung Wallet alerts are matched to by name; Maybank when none is named. */
const cards: Array<[RegExp, Institution[]]> = [
    [/\bcimb\b/i, ['cimb']],
    [/hong leong|\bhlb\b/i, ['hlb']],
    [/public bank|\bpbe/i, ['public_bank']],
    [/\brhb\b/i, ['rhb']],
];

const isWalletPayment = (packageName: string | null, text: string) =>
    !AMOUNT.test(text) &&
    !NOT_A_PAYMENT.test(text) &&
    (PHRASE.test(text) || (Boolean(packageName?.includes('samsung.android.spay')) && PAYMENT.test(text)));

const accountFor = (text: string, accounts: Account[]) => {
    const wanted = cards.find(([pattern]) => pattern.test(text))?.[1] ?? ['mae', 'maybank'];

    return accounts.find((a) => a.institution !== null && wanted.includes(a.institution));
};

const methodFor = (text: string): ExpensePrefill['paymentMethod'] =>
    /\b(?:card|visa|mastercard|debit|credit)\b/i.test(text) ? 'card' : 'qr';

export interface WalletShortcut {
    accountName: string;
    prefill: ExpensePrefill;
}

/** The shortcut for a captured alert that is still waiting for its amount. */
export const shortcutForLog = (log: NotificationLogItem, accounts: Account[]): WalletShortcut | null => {
    // Alerts captured before this status existed are still marked unmatched.
    const waiting =
        log.status === 'needs_amount' ||
        (log.status === 'unmatched' && isWalletPayment(log.package_name, log.raw_text));
    const account = log.matched_account
        ? accounts.find((a) => a.name === log.matched_account)
        : accountFor(log.raw_text, accounts);

    if (!waiting || !account) {
        return null;
    }

    return {
        accountName: account.name,
        prefill: {
            accountId: account.id,
            paymentMethod: methodFor(log.raw_text),
            date: toISO(new Date(log.created_at)),
            logId: log.id,
        },
    };
};

/** A prefilled expense for a payment the owner approved in the Maybank app. */
export const approvalPrefill = (log: NotificationLogItem, accounts: Account[]): ExpensePrefill | null => {
    const account =
        log.status === 'approval_prompt' ? accounts.find((a) => a.name === log.matched_account) : undefined;

    return account
        ? {
              accountId: account.id,
              paymentMethod: 'transfer',
              date: toISO(new Date(log.created_at)),
              logId: log.id,
          }
        : null;
};

/** When the listener saw an event, in milliseconds on this device. */
const seenAt = (event: NativeDiagnostic) =>
    new Date(`${event.date || todayISO()}T${event.time}`).getTime();

/**
 * The same shortcut for a raw listener event. The captured alert it led to, if any,
 * decides whether the expense has already been entered.
 */
export const shortcutForEvent = (
    event: NativeDiagnostic,
    logs: NotificationLogItem[],
    accounts: Account[],
): WalletShortcut | 'logged' | null => {
    const text = `${event.title} ${event.text}`.trim();

    if (!isWalletPayment(event.package_name, text)) {
        return null;
    }

    // PHP saves its copy moments after the listener, longer on a cold start.
    const captured = logs
        .filter((log) => log.package_name === event.package_name && log.status !== 'duplicate')
        .map((log) => ({ log, delay: new Date(log.created_at).getTime() - seenAt(event) }))
        .filter(({ delay }) => delay > -2_000 && delay < 90_000)
        .sort((a, b) => a.delay - b.delay)[0]?.log;

    if (captured) {
        return captured.status === 'recorded' || captured.status === 'paired_transfer'
            ? 'logged'
            : shortcutForLog(captured, accounts);
    }

    const account = accountFor(text, accounts);

    return account
        ? {
              accountName: account.name,
              prefill: {
                  accountId: account.id,
                  paymentMethod: methodFor(text),
                  date: event.date || todayISO(),
                  logId: null,
              },
          }
        : null;
};
