<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, Category, LedgerFilters, TransactionItem } from '@/types/kira';
import { CalendarDays, List, Search, SlidersHorizontal, X } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import CalendarCard from './CalendarCard.vue';
import { sourceLabels } from './catalog';
import FilterSortScreen from './FilterSortScreen.vue';
import { dateLabel, formatRM, monthLabel, shortDate } from './format';
import { defaultFilters, filterTransactions, sortLabels } from './ledger';
import TransactionRow from './TransactionRow.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    transactions: TransactionItem[];
    currentMonth: string;
    ledgerLimit: number;
}>();

const filters = defineModel<LedgerFilters>('filters', { required: true });

const emit = defineEmits<{ inspect: [transactionId: number] }>();

const VIEW_KEY = 'kira.ledger-view';
const view = ref<'list' | 'calendar'>(sessionStorage.getItem(VIEW_KEY) === 'calendar' ? 'calendar' : 'list');

const toggleView = () => {
    view.value = view.value === 'list' ? 'calendar' : 'list';
    sessionStorage.setItem(VIEW_KEY, view.value);

    if (view.value === 'calendar') {
        filters.value = { ...filters.value, month: filters.value.month ?? props.currentMonth };
    } else {
        filters.value = { ...filters.value, day: null };
    }
};

const searching = ref(filters.value.search !== '');
const searchInput = ref<HTMLInputElement | null>(null);
const filtering = ref(false);

const closeSearch = () => {
    searching.value = false;
    filters.value = { ...filters.value, search: '' };
};

const toggleSearch = async () => {
    if (searching.value) {
        closeSearch();

        return;
    }

    searching.value = true;
    await nextTick();
    searchInput.value?.focus();
};

useBackLayer(() => searching.value, closeSearch);

const matches = computed(() => filterTransactions(props.transactions, filters.value));

const calendarSource = computed(() =>
    filterTransactions(props.transactions, { ...filters.value, month: null, day: null }),
);

// Date headings only make sense while the list is in date order.
const groups = computed<Array<{ heading: string | null; items: TransactionItem[] }>>(() => {
    if (filters.value.sort !== 'newest' && filters.value.sort !== 'oldest') {
        return matches.value.length ? [{ heading: null, items: matches.value }] : [];
    }

    const days = new Map<string, TransactionItem[]>();

    for (const tx of matches.value) {
        const day = tx.transacted_on.slice(0, 10);
        days.set(day, [...(days.get(day) ?? []), tx]);
    }

    return [...days].map(([day, items]) => ({ heading: dateLabel(day), items }));
});

const chips = computed(() => {
    const f = filters.value;
    const list: Array<{ label: string; clear: Partial<LedgerFilters> }> = [];

    if (f.day) {
        list.push({ label: shortDate(f.day), clear: { day: null } });
    }

    if (f.type !== 'all') {
        list.push({ label: { expense: 'Expense', income: 'Income', transfer: 'Transfers', adjustment: 'Adjustments' }[f.type], clear: { type: 'all' } });
    }

    if (f.accountId) {
        list.push({ label: props.accounts.find((a) => a.id === f.accountId)?.name ?? 'Account', clear: { accountId: null } });
    }

    if (f.categoryId) {
        list.push({ label: props.categories.find((c) => c.id === f.categoryId)?.name ?? 'Category', clear: { categoryId: null } });
    }

    if (f.source !== 'all') {
        list.push({ label: sourceLabels[f.source], clear: { source: 'all' } });
    }

    if (f.minSen !== null || f.maxSen !== null) {
        const min = f.minSen === null ? 'Any' : formatRM(f.minSen);
        const max = f.maxSen === null ? 'Any' : formatRM(f.maxSen);
        list.push({ label: `${min} – ${max}`, clear: { minSen: null, maxSen: null } });
    }

    if (f.sort !== 'newest') {
        list.push({ label: sortLabels[f.sort], clear: { sort: 'newest' } });
    }

    return list;
});

const patch = (changes: Partial<LedgerFilters>) => (filters.value = { ...filters.value, ...changes });

const apply = (next: LedgerFilters) => {
    // A day picked on the calendar cannot outlive a change of month.
    filters.value = { ...next, day: next.day?.startsWith(next.month ?? '') ? next.day : null };
    filtering.value = false;
};
</script>

<template>
    <div class="space-y-4">
        <header class="flex items-center justify-between gap-2">
            <h1 class="text-xl font-bold tracking-tight">Transactions</h1>
            <div class="flex gap-2">
                <button type="button" class="squircle bg-white shadow-card" :aria-label="searching ? 'Close search' : 'Search'" :aria-pressed="searching" @click="toggleSearch">
                    <component :is="searching ? X : Search" class="h-5 w-5" />
                </button>
                <button type="button" class="squircle relative bg-white shadow-card" aria-label="Filter & sort" @click="filtering = true">
                    <SlidersHorizontal class="h-5 w-5" />
                    <span v-if="chips.length" class="absolute -right-1 -top-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-ink px-1 text-[10px] font-bold text-white">{{ chips.length }}</span>
                </button>
                <button type="button" class="squircle bg-ink text-white" :aria-label="view === 'list' ? 'Show calendar' : 'Show list'" @click="toggleView">
                    <component :is="view === 'list' ? CalendarDays : List" class="h-5 w-5" />
                </button>
            </div>
        </header>

        <input
            v-if="searching"
            ref="searchInput"
            :value="filters.search"
            type="search"
            aria-label="Search transactions"
            placeholder="Search merchant, category, account"
            class="field bg-white shadow-card"
            @input="patch({ search: ($event.target as HTMLInputElement).value })"
        />

        <div class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 py-1">
            <button v-if="filters.month" type="button" class="pill pill-active" aria-label="Remove month filter" @click="patch({ month: null, day: null })">
                {{ monthLabel(filters.month) }} <X class="h-3.5 w-3.5" />
            </button>
            <button v-else type="button" class="pill" @click="patch({ month: currentMonth })">All time</button>
            <button v-for="chip in chips" :key="chip.label" type="button" class="pill" :aria-label="`Remove filter ${chip.label}`" @click="patch(chip.clear)">
                {{ chip.label }} <X class="h-3.5 w-3.5" />
            </button>
        </div>

        <CalendarCard
            v-if="view === 'calendar'"
            :month="filters.month ?? currentMonth"
            :transactions="calendarSource"
            :selected="filters.day"
            @month="patch({ month: $event, day: null })"
            @select="patch({ day: $event, month: $event ? $event.slice(0, 7) : filters.month })"
        />

        <div v-if="!groups.length" class="card px-4 py-10 text-center text-sm text-slate-600">
            <p>No transactions match these filters.</p>
            <button type="button" class="mt-3 text-xs font-bold underline underline-offset-4" @click="filters = defaultFilters(null)">Clear all filters</button>
        </div>

        <section v-for="group in groups" :key="group.heading ?? 'sorted'">
            <h2 v-if="group.heading" class="mb-2 px-1 text-xs font-bold text-slate-600">{{ group.heading }}</h2>
            <div class="card divide-y divide-slate-100 px-4">
                <TransactionRow
                    v-for="tx in group.items"
                    :key="tx.id"
                    :transaction="tx"
                    :show-date="!group.heading"
                    @click="emit('inspect', tx.id)"
                />
            </div>
        </section>

        <p v-if="transactions.length >= ledgerLimit" class="text-center text-xs text-slate-600">
            Showing the latest {{ ledgerLimit }} transactions.
        </p>

        <FilterSortScreen
            v-if="filtering"
            :filters="filters"
            :accounts="accounts"
            :categories="categories"
            :transactions="transactions"
            :current-month="currentMonth"
            @close="filtering = false"
            @apply="apply"
        />
    </div>
</template>
