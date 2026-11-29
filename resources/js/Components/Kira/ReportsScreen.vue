<script setup lang="ts">
import type { Account, MonthStats, TransactionItem } from '@/types/kira';
import { ChevronLeft, ChevronRight, HeartPulse } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import {
    cumulativeExpense,
    dayNumber,
    expenseBy,
    periodRange,
    totalOf,
    within,
    type Period,
} from './analytics';
import { institutionOf } from './catalog';
import CategoryIcon from './CategoryIcon.vue';
import { formatRM, parseISO, shortDate, toISO } from './format';
import FullScreen from './FullScreen.vue';
import InstitutionLogo from './InstitutionLogo.vue';
import PillGroup from './PillGroup.vue';
import ProgressBar from './ProgressBar.vue';
import SpendingPaceChart from './SpendingPaceChart.vue';

const props = defineProps<{
    accounts: Account[];
    accountAllTimeStats: Record<string, MonthStats>;
    transactions: TransactionItem[];
    ledgerLimit: number;
    healthScore: number;
}>();

const emit = defineEmits<{ close: []; health: [] }>();

const periods: Array<{ value: Period; label: string }> = [
    { value: 'week', label: 'Week' },
    { value: 'month', label: 'Month' },
    { value: 'quarter', label: 'Quarter' },
    { value: 'year', label: 'Year' },
];

const period = ref<Period>('month');
const offset = ref(0);
const accountId = ref<number | null>(null);

watch(period, () => (offset.value = 0));

const today = parseISO(toISO(new Date()));
const range = computed(() => periodRange(period.value, offset.value, today));
const previousRange = computed(() => periodRange(period.value, offset.value - 1, today));

const scoped = computed(() =>
    accountId.value === null
        ? props.transactions
        : props.transactions.filter((tx) => tx.account_id === accountId.value || tx.to_account_id === accountId.value),
);

// Income and expense belong to the paying account only.
const current = computed(() => within(scoped.value, range.value));

const income = computed(() => totalOf(current.value, 'income'));
const expense = computed(() => totalOf(current.value, 'expense'));

const elapsedDays = computed(() => {
    const length = dayNumber(range.value, range.value.end);

    return Math.max(0, Math.min(length, dayNumber(range.value, today)));
});

const topDay = computed(() => expenseBy(current.value, (tx) => tx.transacted_on.slice(0, 10))[0]);

const kpis = computed(() => [
    { label: 'Income', value: formatRM(income.value) },
    { label: 'Expense', value: formatRM(expense.value) },
    { label: 'Net', value: formatRM(income.value - expense.value) },
    { label: 'Entries', value: String(current.value.length) },
    { label: 'Avg / day', value: formatRM(elapsedDays.value ? Math.round(expense.value / elapsedDays.value) : 0) },
    {
        label: 'Top day',
        value: topDay.value ? formatRM(topDay.value.total) : '—',
        note: topDay.value ? shortDate(topDay.value.key) : undefined,
    },
]);

const position = computed(() => {
    const included = props.accounts.filter((a) => accountId.value === null || a.id === accountId.value);
    const sum = (pick: (account: Account) => number) => included.reduce((total, a) => total + pick(a), 0);
    const balance = sum((a) => a.balance_sen);
    const earned = sum((a) => props.accountAllTimeStats[a.id]?.income_sen ?? 0);
    const spent = sum((a) => props.accountAllTimeStats[a.id]?.expense_sen ?? 0);

    return [
        // The rest came from opening balances, transfers and balance adjustments.
        { label: 'Opening, transfers & adjustments', value: formatRM(balance - earned + spent) },
        { label: '+ All-time income', value: formatRM(earned) },
        { label: '− All-time expense', value: formatRM(spent) },
        { label: '= Cash position', value: formatRM(balance) },
    ];
});

const pace = computed(() => ({
    current: cumulativeExpense(scoped.value, range.value).slice(0, elapsedDays.value),
    previous: cumulativeExpense(scoped.value, previousRange.value),
}));

const weekdayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const chosenWeekday = ref<number | null>(null);

const weekdays = computed(() => {
    const totals = new Array<number>(7).fill(0);

    for (const tx of current.value) {
        if (tx.type === 'expense') {
            totals[(parseISO(tx.transacted_on).getDay() + 6) % 7] += tx.amount_sen;
        }
    }

    return totals;
});

const weekdayPeak = computed(() => Math.max(1, ...weekdays.value));
const highlightedWeekday = computed(
    () => chosenWeekday.value ?? weekdays.value.indexOf(Math.max(...weekdays.value)),
);

const byAccount = computed(() =>
    expenseBy(current.value, (tx) => String(tx.account_id)).map((row) => {
        const account = props.accounts.find((a) => a.id === Number(row.key));
        const name = account?.name
            ?? current.value.find((tx) => tx.account_id === Number(row.key))?.account?.name
            ?? 'Removed account';

        return { ...row, name, logo: account ? institutionOf(account) : 'other' };
    }),
);

const creditSplit = computed(() => {
    const creditIds = new Set(props.accounts.filter((a) => a.type === 'credit').map((a) => a.id));
    const totals = expenseBy(current.value, (tx) => (creditIds.has(tx.account_id) ? 'credit' : 'debit'));
    const of = (key: string) => totals.find((row) => row.key === key)?.total ?? 0;

    return [
        { label: 'Credit', total: of('credit') },
        { label: 'Debit & cash', total: of('debit') },
    ];
});

const byCategory = computed(() =>
    expenseBy(current.value, (tx) => tx.category?.name ?? 'Uncategorised').map((row) => ({
        ...row,
        icon: current.value.find((tx) => tx.category?.name === row.key)?.category?.icon,
    })),
);

const share = (total: number) => (expense.value ? Math.round((total / expense.value) * 100) : 0);

// Only the newest transactions are loaded, so older periods can be incomplete.
const truncated = computed(() => {
    if (props.transactions.length < props.ledgerLimit) {
        return false;
    }

    const oldest = props.transactions.reduce(
        (min, tx) => (tx.transacted_on < min ? tx.transacted_on : min),
        props.transactions[0].transacted_on,
    );

    return toISO(previousRange.value.start) <= oldest.slice(0, 10);
});
</script>

<template>
    <FullScreen title="Analytics" @close="emit('close')">
        <button type="button" class="pill mx-auto flex" @click="emit('health')">
            <HeartPulse class="h-4 w-4" />
            Health Score: {{ healthScore }}/100
            <ChevronRight class="h-4 w-4" />
        </button>

        <PillGroup v-model="period" :options="periods" segmented />

        <div class="flex items-center justify-between">
            <button type="button" class="squircle bg-white shadow-card" aria-label="Previous period" @click="offset -= 1">
                <ChevronLeft class="h-5 w-5" />
            </button>
            <p class="text-sm font-bold">{{ range.label }}</p>
            <button type="button" class="squircle bg-white shadow-card disabled:opacity-40" aria-label="Next period" :disabled="offset >= 0" @click="offset += 1">
                <ChevronRight class="h-5 w-5" />
            </button>
        </div>

        <div class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1">
            <button type="button" class="pill min-h-[44px]" :class="accountId === null ? 'bg-ink text-white' : ''" :aria-pressed="accountId === null" @click="accountId = null">
                All accounts
            </button>
            <button
                v-for="account in accounts"
                :key="account.id"
                type="button"
                class="pill min-h-[44px] pl-2"
                :class="accountId === account.id ? 'bg-ink text-white' : ''"
                :aria-pressed="accountId === account.id"
                @click="accountId = account.id"
            >
                <InstitutionLogo :code="institutionOf(account)" :size="28" />
                {{ account.name }}
            </button>
        </div>

        <p v-if="truncated" class="rounded-2xl bg-amber-100 px-4 py-3 text-xs font-medium text-amber-900" role="status">
            Charts use the latest {{ ledgerLimit }} transactions, so this comparison may be incomplete.
        </p>

        <section class="rounded-3xl bg-ink p-4 text-white">
            <h3 class="text-[11px] font-bold uppercase tracking-widest text-slate-300">All-time cash position</h3>
            <dl class="mt-3 grid grid-cols-2 gap-3">
                <div v-for="item in position" :key="item.label">
                    <dt class="text-xs text-slate-300">{{ item.label }}</dt>
                    <dd class="text-base font-bold tabular-nums">{{ item.value }}</dd>
                </div>
            </dl>
        </section>

        <dl class="grid grid-cols-3 gap-2">
            <div v-for="kpi in kpis" :key="kpi.label" class="card rounded-2xl p-3">
                <dt class="text-[11px] font-semibold text-slate-600">{{ kpi.label }}</dt>
                <dd class="mt-1 break-words text-[13px] font-extrabold tabular-nums">{{ kpi.value }}</dd>
                <dd v-if="kpi.note" class="text-[11px] text-slate-600">{{ kpi.note }}</dd>
            </div>
        </dl>

        <section class="card p-4">
            <h3 class="section-label mb-3">Spending pace</h3>
            <SpendingPaceChart :current="pace.current" :previous="pace.previous" />
        </section>

        <section class="card p-4">
            <header class="flex items-baseline justify-between">
                <h3 class="section-label">Day of week</h3>
                <p v-if="expense" class="text-xs font-bold tabular-nums">
                    {{ weekdayNames[highlightedWeekday] }} · {{ formatRM(weekdays[highlightedWeekday]) }}
                </p>
            </header>
            <div class="mt-3 grid h-32 grid-cols-7 gap-2">
                <button
                    v-for="(total, index) in weekdays"
                    :key="weekdayNames[index]"
                    type="button"
                    class="flex flex-col items-center justify-end gap-1.5"
                    :aria-label="`${weekdayNames[index]}: ${formatRM(total)}`"
                    @click="chosenWeekday = index"
                >
                    <span class="flex w-full flex-1 items-end justify-center border-b border-slate-200">
                        <span
                            class="w-full max-w-[22px] rounded-t"
                            :class="expense && highlightedWeekday === index ? 'bg-ink' : 'bg-slate-400'"
                            :style="{ height: `${(total / weekdayPeak) * 100}%` }"
                        />
                    </span>
                    <span class="text-[10px] font-semibold text-slate-600">{{ weekdayNames[index] }}</span>
                </button>
            </div>
        </section>

        <section class="card space-y-3 p-4">
            <h3 class="section-label">Spending by account</h3>
            <p v-if="!byAccount.length" class="text-sm text-slate-600">No spending in this period.</p>
            <div v-for="row in byAccount" :key="row.key" class="flex items-center gap-3">
                <InstitutionLogo :code="row.logo" :size="36" />
                <div class="min-w-0 flex-1 space-y-1.5">
                    <p class="flex justify-between gap-3 text-sm">
                        <span class="truncate font-semibold">{{ row.name }}</span>
                        <span class="shrink-0 font-bold tabular-nums">{{ formatRM(row.total) }}</span>
                    </p>
                    <ProgressBar :value="row.total" :max="expense" :label="`${row.name} share of spending`" />
                </div>
            </div>
        </section>

        <section class="card space-y-3 p-4">
            <h3 class="section-label">Credit vs debit</h3>
            <div v-for="row in creditSplit" :key="row.label" class="space-y-1.5">
                <p class="flex justify-between gap-3 text-sm">
                    <span class="font-semibold">{{ row.label }} · {{ share(row.total) }}%</span>
                    <span class="font-bold tabular-nums">{{ formatRM(row.total) }}</span>
                </p>
                <ProgressBar :value="row.total" :max="expense" :label="`${row.label} share of spending`" />
            </div>
        </section>

        <section class="card space-y-3 p-4">
            <h3 class="section-label">Expenses by category</h3>
            <p v-if="!byCategory.length" class="text-sm text-slate-600">No spending in this period.</p>
            <div v-for="row in byCategory" :key="row.key" class="flex items-center gap-3">
                <CategoryIcon :icon="row.icon" :name="row.key" size="sm" />
                <div class="min-w-0 flex-1 space-y-1.5">
                    <p class="flex justify-between gap-3 text-sm">
                        <span class="truncate font-semibold">{{ row.key }} · {{ share(row.total) }}%</span>
                        <span class="shrink-0 font-bold tabular-nums">{{ formatRM(row.total) }}</span>
                    </p>
                    <ProgressBar :value="row.total" :max="expense" :label="`${row.key} share of spending`" />
                </div>
            </div>
        </section>
    </FullScreen>
</template>
