import type { LedgerFilters, SortOrder, TransactionItem } from '@/types/kira';

export const defaultFilters = (month: string | null): LedgerFilters => ({
    search: '',
    month,
    day: null,
    type: 'all',
    minSen: null,
    maxSen: null,
    categoryId: null,
    accountId: null,
    source: 'all',
    sort: 'newest',
});

export const sortLabels: Record<SortOrder, string> = {
    newest: 'Newest first',
    oldest: 'Oldest first',
    largest: 'Largest amount',
    smallest: 'Smallest amount',
    name: 'Name A to Z',
};

const newestFirst = (a: TransactionItem, b: TransactionItem) =>
    b.transacted_on.localeCompare(a.transacted_on) || b.id - a.id;

const sorters: Record<
    SortOrder,
    (a: TransactionItem, b: TransactionItem) => number
> = {
    newest: newestFirst,
    oldest: (a, b) => -newestFirst(a, b),
    largest: (a, b) => b.amount_sen - a.amount_sen || newestFirst(a, b),
    smallest: (a, b) => a.amount_sen - b.amount_sen || newestFirst(a, b),
    name: (a, b) =>
        a.merchant_or_note.localeCompare(b.merchant_or_note) ||
        newestFirst(a, b),
};

export const filterTransactions = (
    transactions: TransactionItem[],
    filters: LedgerFilters,
): TransactionItem[] => {
    const needle = filters.search.trim().toLowerCase();

    return transactions
        .filter(
            (tx) =>
                (!filters.month || tx.transacted_on.startsWith(filters.month)) &&
                (!filters.day || tx.transacted_on.startsWith(filters.day)) &&
                (filters.type === 'all' || tx.type === filters.type) &&
                (filters.minSen === null || tx.amount_sen >= filters.minSen) &&
                (filters.maxSen === null || tx.amount_sen <= filters.maxSen) &&
                (!filters.categoryId || tx.category_id === filters.categoryId) &&
                (!filters.accountId ||
                    tx.account_id === filters.accountId ||
                    tx.to_account_id === filters.accountId) &&
                (filters.source === 'all' || tx.source === filters.source) &&
                (!needle ||
                    [
                        tx.merchant_or_note,
                        tx.category?.name,
                        tx.account?.name,
                        tx.to_account?.name,
                    ].some((text) => text?.toLowerCase().includes(needle))),
        )
        .sort(sorters[filters.sort]);
};
