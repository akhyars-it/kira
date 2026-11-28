<script setup lang="ts">
import type { Account, AccountGroup, Category, MonthStats, TransactionItem } from '@/types/kira';
import {
    ArrowLeftRight,
    BellRing,
    CalendarClock,
    ChartColumn,
    ChartPie,
    ChevronDown,
    Eye,
    EyeOff,
    Layers,
    List,
    Plus,
    WalletCards,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { captureStatus } from './actions';
import CardDeck from './CardDeck.vue';
import { institutionOf } from './catalog';
import { amountsHidden, formatRM } from './format';
import InstitutionLogo from './InstitutionLogo.vue';
import { MANAGE_CARD_ID } from './selection';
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

/** An account id, or MANAGE_CARD_ID when every account is in view. */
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

const VIEW_KEY = 'kira.home-view';
const SAVINGS_KEY = 'kira.include-savings';

const view = ref<'stack' | 'list'>(localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'stack');
const includeSavings = ref(localStorage.getItem(SAVINGS_KEY) === '1');

watch(view, (value) => localStorage.setItem(VIEW_KEY, value));
watch(includeSavings, (value) => localStorage.setItem(SAVINGS_KEY, value ? '1' : '0'));

const views = [
    { id: 'stack' as const, label: 'Stack view', icon: Layers },
    { id: 'list' as const, label: 'List view', icon: List },
];

const inGroup = (group: AccountGroup) => props.accounts.filter((a) => a.account_group === group);

const savings = computed(() => inGroup('savings'));

const visibleAccounts = computed(() => [
    ...inGroup('spending'),
    ...(includeSavings.value ? savings.value : []),
]);

const shownTotal = computed(
    () => props.availableFundsSen + (includeSavings.value ? props.savingsTotalSen : 0),
);

const totalAll = computed(() => props.accounts.reduce((sum, a) => sum + a.balance_sen, 0));

// Hiding savings, or removing an account, must not leave an invisible card selected.
watch(
    [selectedId, visibleAccounts],
    () => {
        const id = selectedId.value;

        if (id !== MANAGE_CARD_ID && !visibleAccounts.value.some((a) => a.id === id)) {
            selectedId.value = visibleAccounts.value[0]?.id ?? MANAGE_CARD_ID;
        }
    },
    { immediate: true },
);

const selected = computed(
    () => visibleAccounts.value.find((a) => a.id === selectedId.value) ?? null,
);

const recent = computed(() => {
    const id = selected.value?.id;

    return props.transactions
        .filter((tx) => id === undefined || tx.account_id === id || tx.to_account_id === id)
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
            <div class="flex items-center justify-between gap-3">
                <button
                    type="button"
                    class="-ml-1 flex items-center gap-1 rounded-full px-1 py-1.5"
                    :aria-pressed="includeSavings"
                    :aria-label="includeSavings ? 'Available funds include savings. Tap to exclude them.' : 'Available funds exclude savings. Tap to include them.'"
                    @click="includeSavings = !includeSavings"
                >
                    <span class="section-label">Available funds</span>
                    <ChevronDown class="h-4 w-4 text-slate-600 transition-transform" :class="includeSavings ? 'rotate-180' : ''" />
                </button>
                <div class="flex gap-2" role="group" aria-label="Home view">
                    <button
                        v-for="option in views"
                        :key="option.id"
                        type="button"
                        class="icon-btn"
                        :class="view === option.id ? 'icon-btn-active' : ''"
                        :aria-label="option.label"
                        :aria-pressed="view === option.id"
                        @click="view = option.id"
                    >
                        <component :is="option.icon" class="h-[18px] w-[18px]" :stroke-width="1.75" />
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <p class="truncate text-4xl font-extrabold tabular-nums tracking-tight">
                    {{ formatRM(shownTotal) }}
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
            <p class="text-xs font-medium tabular-nums text-slate-600">
                {{ includeSavings ? `Includes ${formatRM(savingsTotalSen)} in Savings` : 'Spending accounts' }}
            </p>
        </section>

        <CardDeck
            v-if="view === 'stack'"
            :accounts="visibleAccounts"
            :all-accounts="accounts"
            :categories="categories"
            :stats-for="statsFor"
            :total-all-sen="totalAll"
            :front-id="selectedId"
            @select="selectedId = $event"
            @manage="emit('manage')"
        />

        <div v-else class="space-y-3">
            <template v-for="group in (['spending', 'savings'] as const)" :key="group">
                <section v-if="inGroup(group).length && (group === 'spending' || includeSavings)" class="card px-4 py-3">
                    <header class="flex items-center justify-between gap-2">
                        <h2 class="section-label">{{ group }}</h2>
                        <p class="text-sm font-bold tabular-nums">
                            {{ formatRM(group === 'spending' ? availableFundsSen : savingsTotalSen) }}
                        </p>
                    </header>
                    <button
                        v-for="account in inGroup(group)"
                        :key="account.id"
                        type="button"
                        class="-mx-2 flex w-[calc(100%+1rem)] items-center gap-3 rounded-2xl px-2 py-2.5 text-left"
                        :class="selectedId === account.id ? 'bg-tile' : ''"
                        :aria-pressed="selectedId === account.id"
                        @click="selectedId = account.id"
                    >
                        <InstitutionLogo :code="institutionOf(account)" :size="40" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">{{ account.name }}</span>
                            <span v-if="group === 'spending' && !account.count_in_available_funds" class="block text-xs text-slate-600">
                                Not in available funds
                            </span>
                        </span>
                        <span class="text-sm font-bold tabular-nums">{{ formatRM(account.balance_sen) }}</span>
                    </button>
                </section>
            </template>

            <button
                v-if="savings.length && !includeSavings"
                type="button"
                class="card flex w-full items-center justify-between gap-3 px-4 py-3 text-left"
                @click="includeSavings = true"
            >
                <span>
                    <span class="section-label block">Savings</span>
                    <span class="block text-xs text-slate-600">Excluded from available. Tap to include.</span>
                </span>
                <span class="shrink-0 whitespace-nowrap text-sm font-bold tabular-nums">{{ formatRM(savingsTotalSen) }}</span>
            </button>

            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    class="btn-secondary bg-white shadow-card"
                    :class="selectedId === MANAGE_CARD_ID ? 'ring-2 ring-ink' : ''"
                    :aria-pressed="selectedId === MANAGE_CARD_ID"
                    @click="selectedId = MANAGE_CARD_ID"
                >
                    All accounts
                </button>
                <button type="button" class="btn-primary min-h-[44px]" @click="emit('manage')">
                    <WalletCards class="h-4 w-4" /> Manage cards
                </button>
            </div>
        </div>

        <button
            v-if="includeSavings && !savings.length"
            type="button"
            class="card flex w-full items-center gap-3 p-4 text-left"
            @click="emit('addAccount', 'savings')"
        >
            <span class="squircle"><Plus class="h-5 w-5" /></span>
            <span>
                <span class="block text-sm font-bold">Add Savings</span>
                <span class="block text-xs text-slate-600">ASB, KWSP, Versa, Tabung Haji, SSPN</span>
            </span>
        </button>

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
                    Recent · {{ selected?.name ?? 'All Accounts' }}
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
                {{ selected ? 'No transactions on this account yet.' : 'No transactions yet.' }}
            </p>
            <div v-else class="divide-y divide-slate-100">
                <TransactionRow
                    v-for="tx in recent"
                    :key="tx.id"
                    :transaction="tx"
                    :account-badge="!selected"
                    @click="emit('inspect', tx.id)"
                />
            </div>
        </section>
    </div>
</template>
