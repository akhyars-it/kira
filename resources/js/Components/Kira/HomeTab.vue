<script setup lang="ts">
import type { Account, AccountGroup, Category, MonthStats, TransactionItem } from '@/types/kira';
import {
    ArrowLeftRight,
    BellRing,
    CalendarClock,
    ChartColumn,
    ChartPie,
    Eye,
    EyeOff,
    Plus,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { captureStatus } from './actions';
import CardStack from './CardStack.vue';
import { institutionOf } from './catalog';
import { amountsHidden, formatRM } from './format';
import InstitutionLogo from './InstitutionLogo.vue';
import PillGroup from './PillGroup.vue';
import TransactionRow from './TransactionRow.vue';

const props = defineProps<{
    userName: string;
    isNativeAndroid: boolean;
    accounts: Account[];
    categories: Category[];
    availableFundsSen: number;
    savingsTotalSen: number;
    accountMonthStats: Record<string, MonthStats>;
    transactions: TransactionItem[];
}>();

const selectedId = defineModel<number | null>('selectedId', { required: true });

const emit = defineEmits<{
    manage: [];
    addAccount: [group: AccountGroup];
    capture: [];
    analytics: [];
    plans: [group: 'all' | 'spend'];
    move: [accountId: number | null];
    seeAll: [accountId: number | null];
    inspect: [transactionId: number];
}>();

type View = 'stack' | 'list';

const VIEW_KEY = 'kira.home-view';
const view = ref<View>(localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'stack');

watch(view, (value) => localStorage.setItem(VIEW_KEY, value));

const views: Array<{ value: View; label: string }> = [
    { value: 'stack', label: 'Stack' },
    { value: 'list', label: 'List' },
];

const selected = computed(
    () =>
        props.accounts.find((account) => account.id === selectedId.value) ??
        props.accounts[0] ??
        null,
);

const groups = computed(() =>
    (['spending', 'savings'] as const).map((group) => ({
        group,
        accounts: props.accounts.filter((a) => a.account_group === group),
        totalSen: group === 'spending' ? props.availableFundsSen : props.savingsTotalSen,
    })),
);

const recent = computed(() => {
    const id = selected.value?.id;

    return props.transactions
        .filter((tx) => tx.account_id === id || tx.to_account_id === id)
        .slice(0, 5);
});

const statsFor = (accountId: number): MonthStats =>
    props.accountMonthStats[accountId] ?? { income_sen: 0, expense_sen: 0 };
</script>

<template>
    <div class="space-y-5">
        <header class="flex items-center justify-between gap-3">
            <h1 class="truncate text-xl font-bold tracking-tight">Hi, {{ userName }}</h1>
            <button type="button" class="pill" @click="emit('capture')">
                <span
                    class="h-2 w-2 rounded-full"
                    :class="isNativeAndroid && captureStatus === 'enabled' ? 'bg-emerald-500' : 'bg-slate-400'"
                />
                <template v-if="!isNativeAndroid">Auto-Capture · Android</template>
                <template v-else-if="captureStatus === 'enabled'">Auto-Capture on</template>
                <template v-else-if="captureStatus === 'disabled'">Auto-Capture off</template>
                <template v-else-if="captureStatus === 'checking'">Checking…</template>
                <template v-else>Auto-Capture unknown</template>
            </button>
        </header>

        <section>
            <p class="section-label">Available funds</p>
            <div class="mt-1 flex items-center gap-2">
                <p class="truncate text-4xl font-extrabold tabular-nums tracking-tight">
                    {{ formatRM(availableFundsSen) }}
                </p>
                <button
                    type="button"
                    class="p-2 text-slate-600"
                    :aria-label="amountsHidden ? 'Show amounts' : 'Hide amounts'"
                    :aria-pressed="amountsHidden"
                    @click="amountsHidden = !amountsHidden"
                >
                    <component :is="amountsHidden ? EyeOff : Eye" class="h-5 w-5" />
                </button>
            </div>
        </section>

        <div class="flex items-center gap-2">
            <PillGroup v-model="view" :options="views" segmented class="flex-1" />
            <button type="button" class="pill" @click="emit('manage')">Manage</button>
        </div>

        <template v-for="entry in groups" :key="entry.group">
            <button
                v-if="!entry.accounts.length"
                type="button"
                class="card flex w-full items-center gap-3 p-4 text-left"
                @click="emit('addAccount', entry.group)"
            >
                <span class="squircle"><Plus class="h-5 w-5" /></span>
                <span>
                    <span class="block text-sm font-bold">
                        {{ entry.group === 'savings' ? 'Add Savings' : 'Add a spending account' }}
                    </span>
                    <span class="block text-xs text-slate-600">
                        {{ entry.group === 'savings' ? 'ASB, KWSP, Versa, Tabung Haji, SSPN' : 'Bank, e-wallet or card' }}
                    </span>
                </span>
            </button>

            <CardStack
                v-else-if="view === 'stack'"
                :group="entry.group"
                :accounts="accounts"
                :categories="categories"
                :total-sen="entry.totalSen"
                :stats-for="statsFor"
                :selected-id="selected?.id ?? null"
                @select="selectedId = $event"
            />

            <section v-else class="card px-4 py-3">
                <header class="flex items-center justify-between gap-2">
                    <h2 class="section-label">{{ entry.group }}</h2>
                    <p class="text-sm font-bold tabular-nums">{{ formatRM(entry.totalSen) }}</p>
                </header>
                <span
                    v-if="entry.group === 'savings'"
                    class="mt-1 inline-block rounded-full bg-tile px-2.5 py-1 text-[11px] font-semibold text-slate-700"
                >
                    Excluded from available
                </span>
                <button
                    v-for="account in entry.accounts"
                    :key="account.id"
                    type="button"
                    class="-mx-2 flex w-[calc(100%+1rem)] items-center gap-3 rounded-2xl px-2 py-2.5 text-left"
                    :class="selected?.id === account.id ? 'bg-tile' : ''"
                    :aria-pressed="selected?.id === account.id"
                    @click="selectedId = account.id"
                >
                    <InstitutionLogo :code="institutionOf(account)" :size="40" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ account.name }}</span>
                        <span v-if="entry.group === 'spending' && !account.count_in_available_funds" class="block text-xs text-slate-600">
                            Not in available funds
                        </span>
                    </span>
                    <span class="text-sm font-bold tabular-nums">{{ formatRM(account.balance_sen) }}</span>
                </button>
            </section>
        </template>

        <section class="grid grid-cols-4 gap-2">
            <button
                v-for="tool in [
                    { label: 'Bills & BNPL', icon: CalendarClock, run: () => emit('plans', 'all') },
                    { label: 'Budgets', icon: ChartPie, run: () => emit('plans', 'spend') },
                    { label: 'Analytics', icon: ChartColumn, run: () => emit('analytics') },
                    { label: 'Auto-Capture', icon: BellRing, run: () => emit('capture') },
                ]"
                :key="tool.label"
                type="button"
                class="card flex flex-col items-center gap-2 rounded-2xl px-1 py-3"
                @click="tool.run()"
            >
                <span class="squircle"><component :is="tool.icon" class="h-5 w-5" /></span>
                <span class="text-center text-[11px] font-semibold leading-tight">{{ tool.label }}</span>
            </button>
        </section>

        <section class="card px-4 py-3">
            <header class="flex items-center justify-between gap-3">
                <h2 class="min-w-0 truncate text-sm font-bold">
                    Recent<template v-if="selected"> · {{ selected.name }}</template>
                </h2>
                <div class="flex shrink-0 items-center gap-3">
                    <button type="button" class="flex items-center gap-1 rounded-full bg-tile px-3 py-1.5 text-xs font-bold" @click="emit('move', selected?.id ?? null)">
                        <ArrowLeftRight class="h-3.5 w-3.5" /> Move
                    </button>
                    <button type="button" class="py-1 text-xs font-bold underline underline-offset-4" @click="emit('seeAll', selected?.id ?? null)">
                        See all
                    </button>
                </div>
            </header>
            <p v-if="!recent.length" class="py-5 text-center text-sm text-slate-600">
                No transactions on this account yet.
            </p>
            <div v-else class="divide-y divide-slate-100">
                <TransactionRow v-for="tx in recent" :key="tx.id" :transaction="tx" @click="emit('inspect', tx.id)" />
            </div>
        </section>
    </div>
</template>
