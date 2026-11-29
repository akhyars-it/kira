import type { TransactionItem } from '@/types/kira';
import { ref, watch } from 'vue';

const PRIVACY_KEY = 'kira.privacy';

/** Shared across every component so the eye toggle masks the whole app. */
export const amountsHidden = ref(localStorage.getItem(PRIVACY_KEY) === '1');

watch(amountsHidden, (hidden) =>
    localStorage.setItem(PRIVACY_KEY, hidden ? '1' : '0'),
);

export const MASK = 'RM ••••••';

export const formatRM = (sen: number, prefix = ''): string => {
    if (amountsHidden.value) {
        return MASK;
    }

    const sign = sen < 0 ? '−' : prefix;
    const value = (Math.abs(sen) / 100).toLocaleString('en-MY', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    return `${sign}RM ${value}`;
};

export const signedAmount = (transaction: TransactionItem): string => {
    const flowPrefix = { in: '+', out: '−' };
    // IOU entries and adjustments say which way they moved the balance.
    const flow = transaction.iou_flow ?? transaction.adjustment_flow;
    const prefix = flow
        ? flowPrefix[flow]
        : { income: '+', expense: '−', transfer: '', adjustment: '' }[transaction.type];

    return formatRM(transaction.amount_sen, prefix);
};

/** Returns null for anything that is not a plain ringgit amount with at most two decimals. */
export const parseSen = (input: string): number | null => {
    const clean = input.replace(/RM|,|\s/gi, '');

    if (!/^-?(\d+(\.\d{0,2})?|\.\d{1,2})$/.test(clean)) {
        return null;
    }

    return Math.round(Number(clean) * 100);
};

/** Empty stays empty; unreadable text is passed on so the server can reject it. */
export const optionalSen = (input: string): number | string | null =>
    input.trim() === '' ? null : (parseSen(input) ?? input);

export const senToInput = (sen: number | null): string =>
    sen === null ? '' : (sen / 100).toFixed(2);

const pad = (part: number) => String(part).padStart(2, '0');

/** Calendar date on this device; toISOString() would report yesterday before 8am in Malaysia. */
export const toISO = (date: Date): string =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

export const todayISO = (): string => toISO(new Date());

export const parseISO = (value: string): Date => {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return new Date(year, month - 1, day || 1);
};

export const addDays = (date: Date, days: number): Date =>
    new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);

export const shiftMonth = (month: string, delta: number): string => {
    const date = parseISO(`${month}-01`);

    return toISO(
        new Date(date.getFullYear(), date.getMonth() + delta, 1),
    ).slice(0, 7);
};

export const monthLabel = (month: string): string =>
    parseISO(`${month}-01`).toLocaleDateString('en-MY', {
        month: 'long',
        year: 'numeric',
    });

export const dateLabel = (value: string): string =>
    parseISO(value).toLocaleDateString('en-MY', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

export const shortDate = (value: string): string =>
    parseISO(value).toLocaleDateString('en-MY', {
        day: 'numeric',
        month: 'short',
    });

/** A server timestamp as day and time on this device. */
export const timestampLabel = (value: string): string =>
    new Date(value).toLocaleString('en-MY', {
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
