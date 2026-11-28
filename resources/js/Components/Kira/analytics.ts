import type { TransactionItem } from '@/types/kira';
import { addDays, parseISO, toISO } from './format';

export type Period = 'week' | 'month' | 'quarter' | 'year';

export interface DateRange {
    start: Date;
    /** Inclusive. */
    end: Date;
    label: string;
}

const short = (date: Date) =>
    date.toLocaleDateString('en-MY', { day: 'numeric', month: 'short' });

/** The period containing `today`, moved back (negative) or forward by `offset` periods. */
export const periodRange = (
    period: Period,
    offset: number,
    today: Date,
): DateRange => {
    const year = today.getFullYear();
    const month = today.getMonth();

    if (period === 'week') {
        const monday = addDays(today, -((today.getDay() + 6) % 7) + offset * 7);
        const sunday = addDays(monday, 6);

        return {
            start: monday,
            end: sunday,
            label: `${short(monday)} – ${short(sunday)} ${sunday.getFullYear()}`,
        };
    }

    if (period === 'month') {
        const start = new Date(year, month + offset, 1);

        return {
            start,
            end: new Date(start.getFullYear(), start.getMonth() + 1, 0),
            label: start.toLocaleDateString('en-MY', {
                month: 'long',
                year: 'numeric',
            }),
        };
    }

    if (period === 'quarter') {
        const start = new Date(year, (Math.floor(month / 3) + offset) * 3, 1);

        return {
            start,
            end: new Date(start.getFullYear(), start.getMonth() + 3, 0),
            label: `Q${Math.floor(start.getMonth() / 3) + 1} ${start.getFullYear()}`,
        };
    }

    return {
        start: new Date(year + offset, 0, 1),
        end: new Date(year + offset, 11, 31),
        label: String(year + offset),
    };
};

export const within = (
    transactions: TransactionItem[],
    range: DateRange,
): TransactionItem[] => {
    const start = toISO(range.start);
    const end = toISO(range.end);

    return transactions.filter((tx) => {
        const day = tx.transacted_on.slice(0, 10);

        return day >= start && day <= end;
    });
};

/** Whole days from the start of the range up to `date`, counting both ends. */
export const dayNumber = (range: DateRange, date: Date): number =>
    Math.round((date.getTime() - range.start.getTime()) / 86_400_000) + 1;

export const totalOf = (
    transactions: TransactionItem[],
    type: 'income' | 'expense',
): number =>
    transactions.reduce(
        (sum, tx) => (tx.type === type ? sum + tx.amount_sen : sum),
        0,
    );

/** Running expense total for each day of the range. */
export const cumulativeExpense = (
    transactions: TransactionItem[],
    range: DateRange,
): number[] => {
    const daily = new Array<number>(dayNumber(range, range.end)).fill(0);

    for (const tx of within(transactions, range)) {
        if (tx.type === 'expense') {
            daily[dayNumber(range, parseISO(tx.transacted_on)) - 1] +=
                tx.amount_sen;
        }
    }

    let running = 0;

    return daily.map((amount) => (running += amount));
};

/** Expense totals grouped by a key, largest first. */
export const expenseBy = (
    transactions: TransactionItem[],
    keyOf: (tx: TransactionItem) => string,
): Array<{ key: string; total: number }> => {
    const totals = new Map<string, number>();

    for (const tx of transactions) {
        if (tx.type === 'expense') {
            const key = keyOf(tx);
            totals.set(key, (totals.get(key) ?? 0) + tx.amount_sen);
        }
    }

    return [...totals]
        .map(([key, total]) => ({ key, total }))
        .sort((a, b) => b.total - a.total);
};
