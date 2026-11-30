<script setup lang="ts">
import { captureStatus, refreshCaptureStatus } from '@/Components/Kira/actions';
import BottomNav from '@/Components/Kira/BottomNav.vue';
import HealthScoreScreen from '@/Components/Kira/HealthScoreScreen.vue';
import HomeTab from '@/Components/Kira/HomeTab.vue';
import { defaultFilters } from '@/Components/Kira/ledger';
import LedgerTab from '@/Components/Kira/LedgerTab.vue';
import PlansTab from '@/Components/Kira/PlansTab.vue';
import ReportsScreen from '@/Components/Kira/ReportsScreen.vue';
import { scrollToTop } from '@/Components/Kira/scroll';
import { MANAGE_CARD_ID } from '@/Components/Kira/selection';
import AccountFormSheet from '@/Components/Kira/sheets/AccountFormSheet.vue';
import AccountsSheet from '@/Components/Kira/sheets/AccountsSheet.vue';
import AutoCaptureSheet from '@/Components/Kira/sheets/AutoCaptureSheet.vue';
import BackupSheet from '@/Components/Kira/sheets/BackupSheet.vue';
import BudgetSheet from '@/Components/Kira/sheets/BudgetSheet.vue';
import CommitmentSheet from '@/Components/Kira/sheets/CommitmentSheet.vue';
import EditTransactionSheet from '@/Components/Kira/sheets/EditTransactionSheet.vue';
import GoalDetailSheet from '@/Components/Kira/sheets/GoalDetailSheet.vue';
import GoalSheet from '@/Components/Kira/sheets/GoalSheet.vue';
import ImportCsvSheet from '@/Components/Kira/sheets/ImportCsvSheet.vue';
import IouSettleSheet from '@/Components/Kira/sheets/IouSettleSheet.vue';
import IouSheet from '@/Components/Kira/sheets/IouSheet.vue';
import LogPaymentSheet from '@/Components/Kira/sheets/LogPaymentSheet.vue';
import ParseAlertSheet from '@/Components/Kira/sheets/ParseAlertSheet.vue';
import QuickActionsSheet from '@/Components/Kira/sheets/QuickActionsSheet.vue';
import TransactionDetailSheet from '@/Components/Kira/sheets/TransactionDetailSheet.vue';
import TransactionScreen from '@/Components/Kira/sheets/TransactionScreen.vue';
import Toast from '@/Components/Kira/Toast.vue';
import ToolsTab from '@/Components/Kira/ToolsTab.vue';
import { useAndroidBackStack, useBackLayer } from '@/composables/useAndroidBackStack';
import type {
    Account,
    BudgetItem,
    Category,
    Commitment,
    HealthScore,
    ImportBatchItem,
    Iou,
    LedgerFilters,
    MonthStats,
    NotificationLogItem,
    PlanFilter,
    SavingsGoal,
    SheetState,
    TabId,
    TransactionItem,
} from '@/types/kira';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{
    accounts: Account[];
    accountMonthStats: Record<string, MonthStats>;
    accountAllTimeStats: Record<string, MonthStats>;
    categories: Category[];
    availableFundsSen: number;
    savingsTotalSen: number;
    healthScore: HealthScore;
    commitments: Commitment[];
    goals: SavingsGoal[];
    ious: Iou[];
    transactions: TransactionItem[];
    ledgerLimit: number;
    monthSummary: MonthStats;
    currentMonth: string;
    budgets: BudgetItem[];
    categorySpendSen: Record<string, number>;
    importBatches: ImportBatchItem[];
    notificationLogs: NotificationLogItem[];
    selfTransferKeywords: string[];
}>();

const page = usePage();
const isNativeAndroid = computed(() => Boolean(page.props.isNativeAndroid));
const userName = computed(() => page.props.auth?.user?.name ?? 'Akhyar');

// Installed first so the tab and screen layers below push on top of the root entry.
useAndroidBackStack();

const TABS: TabId[] = ['home', 'ledger', 'plans', 'tools'];
const TAB_KEY = 'kira-tab';

const initialTab = (): TabId => {
    const candidates = [
        new URLSearchParams(window.location.search).get('tab'),
        router.restore(TAB_KEY),
    ];

    return TABS.find((tab) => candidates.includes(tab)) ?? 'home';
};

const activeTab = ref<TabId>(initialTab());

/** Keep ?tab= in step so redirects and reloads land on the same tab. */
const syncUrl = () => {
    const url = new URL(window.location.href);
    const wanted = activeTab.value === 'home' ? null : activeTab.value;

    if (url.searchParams.get('tab') === wanted) {
        return;
    }

    if (wanted) {
        url.searchParams.set('tab', wanted);
    } else {
        url.searchParams.delete('tab');
    }

    router.replace({
        url: url.pathname + url.search,
        preserveState: true,
        preserveScroll: true,
    });
};

watch(activeTab, (tab) => {
    router.remember(tab, TAB_KEY);
    syncUrl();
    nextTick(scrollToTop);
});

useBackLayer(
    () => activeTab.value !== 'home',
    () => (activeTab.value = 'home'),
    false,
);

const ledgerFilters = ref<LedgerFilters>(defaultFilters(props.currentMonth));
const planFilter = ref<PlanFilter>('all');
// Home picks the first visible card when nothing is selected yet.
const selectedAccountId = ref<number | null>(null);
const sheet = ref<SheetState | null>(null);
const showReports = ref(false);
const showHealth = ref(false);

// An archived account must not linger as the active filter.
watch(
    () => props.accounts,
    (accounts) => {
        const exists = (id: number | null) => accounts.some((a) => a.id === id);

        if (selectedAccountId.value !== MANAGE_CARD_ID && !exists(selectedAccountId.value)) {
            selectedAccountId.value = null;
        }

        if (!exists(ledgerFilters.value.accountId)) {
            ledgerFilters.value.accountId = null;
        }
    },
);

const openSheet = (next: SheetState) => (sheet.value = next);
const closeSheet = () => (sheet.value = null);

const showPlans = (filter: PlanFilter) => {
    planFilter.value = filter;
    activeTab.value = 'plans';
};

const seeAll = (accountId: number | null) => {
    ledgerFilters.value = { ...defaultFilters(null), accountId };
    activeTab.value = 'ledger';
};

const detail = computed(() => {
    const current = sheet.value;

    return current?.name === 'detail' || current?.name === 'edit'
        ? props.transactions.find((tx) => tx.id === current.transactionId)
        : undefined;
});

const openGoal = computed(() => {
    const current = sheet.value;

    return current?.name === 'goal-detail'
        ? props.goals.find((goal) => goal.id === current.goalId)
        : undefined;
});

const settlingIou = computed(() => {
    const current = sheet.value;

    return current?.name === 'iou-settle'
        ? props.ious.find((iou) => iou.id === current.iouId && !iou.is_settled)
        : undefined;
});

// Deleting or settling the record unmounts its sheet before the sheet can close itself.
watch([detail, openGoal, settlingIou], () => {
    if (
        ((sheet.value?.name === 'detail' || sheet.value?.name === 'edit') && !detail.value) ||
        (sheet.value?.name === 'goal-detail' && !openGoal.value) ||
        (sheet.value?.name === 'iou-settle' && !settlingIou.value)
    ) {
        closeSheet();
    }
});

const editingCommitment = computed(() => {
    const current = sheet.value;

    return current?.name === 'commitment'
        ? (props.commitments.find((c) => c.id === current.commitmentId) ?? null)
        : null;
});

const editingAccount = computed(() => {
    const current = sheet.value;

    return current?.name === 'account'
        ? (props.accounts.find((a) => a.id === current.accountId) ?? null)
        : null;
});

// Re-check after the user returns from Android's notification settings.
const onVisible = () => {
    if (isNativeAndroid.value && document.visibilityState === 'visible') {
        refreshCaptureStatus();
    }
};

let removeFinishListener: (() => void) | undefined;

onMounted(() => {
    captureStatus.value = 'checking';
    onVisible();
    document.addEventListener('visibilitychange', onVisible);
    removeFinishListener = router.on('finish', () => syncUrl());
});

onUnmounted(() => {
    document.removeEventListener('visibilitychange', onVisible);
    removeFinishListener?.();
});
</script>

<template>
    <div class="min-h-screen bg-canvas text-ink">
        <Head title="Personal Ledger" />
        <Toast />
        <div
            class="status-bar-shield pointer-events-none fixed inset-x-0 top-0 z-40 bg-canvas"
            aria-hidden="true"
        />

        <main
            class="mx-auto max-w-lg px-4"
            style="
                padding-top: max(0.875rem, var(--safe-top));
                padding-bottom: calc(7rem + var(--safe-bottom));
            "
        >
            <HomeTab
                v-if="activeTab === 'home'"
                v-model:selected-id="selectedAccountId"
                :user-name="userName"
                :is-native-android="isNativeAndroid"
                :accounts="accounts"
                :categories="categories"
                :available-funds-sen="availableFundsSen"
                :savings-total-sen="savingsTotalSen"
                :account-month-stats="accountMonthStats"
                :transactions="transactions"
                @manage="openSheet({ name: 'accounts' })"
                @add-account="openSheet({ name: 'account', accountId: null, group: $event, fromHome: true })"
                @capture="openSheet({ name: 'capture' })"
                @analytics="showReports = true"
                @plans="showPlans"
                @move="openSheet({ name: 'transaction', type: 'transfer', accountId: $event })"
                @see-all="seeAll"
                @inspect="openSheet({ name: 'detail', transactionId: $event })"
            />
            <LedgerTab
                v-else-if="activeTab === 'ledger'"
                v-model:filters="ledgerFilters"
                :accounts="accounts"
                :categories="categories"
                :transactions="transactions"
                :current-month="currentMonth"
                :ledger-limit="ledgerLimit"
                @inspect="openSheet({ name: 'detail', transactionId: $event })"
            />
            <PlansTab
                v-else-if="activeTab === 'plans'"
                v-model:filter="planFilter"
                :categories="categories"
                :commitments="commitments"
                :budgets="budgets"
                :category-spend-sen="categorySpendSen"
                :month-expense-sen="monthSummary.expense_sen"
                :goals="goals"
                :ious="ious"
                :current-month="currentMonth"
                @open="openSheet"
            />
            <ToolsTab
                v-else
                :is-native-android="isNativeAndroid"
                @accounts="openSheet({ name: 'accounts' })"
                @analytics="showReports = true"
                @health="showHealth = true"
                @capture="openSheet({ name: 'capture' })"
                @csv="openSheet({ name: 'csv' })"
                @backup="openSheet({ name: 'backup' })"
            />
        </main>

        <BottomNav
            :active="activeTab"
            @select="activeTab = $event"
            @add="openSheet({ name: 'quick' })"
        />

        <ReportsScreen
            v-if="showReports"
            :accounts="accounts"
            :account-all-time-stats="accountAllTimeStats"
            :transactions="transactions"
            :ledger-limit="ledgerLimit"
            :health-score="healthScore.score"
            @health="showHealth = true"
            @close="showReports = false"
        />
        <HealthScoreScreen v-if="showHealth" :health="healthScore" @close="showHealth = false" />

        <QuickActionsSheet v-if="sheet?.name === 'quick'" @close="closeSheet" @open="openSheet" />
        <TransactionScreen
            v-else-if="sheet?.name === 'transaction'"
            :accounts="accounts"
            :categories="categories"
            :initial-type="sheet.type"
            :initial-account-id="sheet.accountId ?? (selectedAccountId || null)"
            :prefill="sheet.prefill"
            @lend="openSheet({ name: 'iou', prefill: $event })"
            @close="closeSheet"
        />
        <ParseAlertSheet
            v-else-if="sheet?.name === 'parse'"
            :accounts="accounts"
            :categories="categories"
            :prefill="sheet.prefill"
            @close="closeSheet"
        />
        <ImportCsvSheet
            v-else-if="sheet?.name === 'csv'"
            :accounts="accounts"
            :categories="categories"
            :import-batches="importBatches"
            :is-native-android="isNativeAndroid"
            @close="closeSheet"
        />
        <LogPaymentSheet
            v-else-if="sheet?.name === 'payment'"
            :commitments="commitments"
            @close="closeSheet"
            @add="openSheet({ name: 'commitment', commitmentId: null })"
        />
        <TransactionDetailSheet
            v-else-if="sheet?.name === 'detail' && detail"
            :transaction="detail"
            @edit="openSheet({ name: 'edit', transactionId: detail.id })"
            @close="closeSheet"
        />
        <EditTransactionSheet
            v-else-if="sheet?.name === 'edit' && detail"
            :transaction="detail"
            :accounts="accounts"
            :categories="categories"
            :initial-type="sheet.type"
            @close="openSheet({ name: 'detail', transactionId: detail.id })"
        />
        <CommitmentSheet
            v-else-if="sheet?.name === 'commitment'"
            :commitment="editingCommitment"
            :accounts="accounts"
            :categories="categories"
            :default-group="sheet.group"
            @close="closeSheet"
        />
        <BudgetSheet
            v-else-if="sheet?.name === 'budget'"
            :categories="categories"
            :budgets="budgets"
            :category-spend-sen="categorySpendSen"
            :month-expense-sen="monthSummary.expense_sen"
            :current-month="currentMonth"
            :initial-category-id="sheet.categoryId"
            @close="closeSheet"
        />
        <GoalSheet v-else-if="sheet?.name === 'goal'" @close="closeSheet" />
        <GoalDetailSheet v-else-if="sheet?.name === 'goal-detail' && openGoal" :goal="openGoal" :accounts="accounts" @close="closeSheet" />
        <IouSheet v-else-if="sheet?.name === 'iou'" :accounts="accounts" :prefill="sheet.prefill" @close="closeSheet" />
        <IouSettleSheet
            v-else-if="sheet?.name === 'iou-settle' && settlingIou"
            :iou="settlingIou"
            :accounts="accounts"
            @close="closeSheet"
        />
        <AccountsSheet
            v-else-if="sheet?.name === 'accounts'"
            :accounts="accounts"
            :available-funds-sen="availableFundsSen"
            :savings-total-sen="savingsTotalSen"
            @close="closeSheet"
            @edit="openSheet({ name: 'account', accountId: $event })"
            @add="openSheet({ name: 'account', accountId: null, group: $event })"
        />
        <AccountFormSheet
            v-else-if="sheet?.name === 'account'"
            :account="editingAccount"
            :accounts="accounts"
            :initial-group="sheet.group"
            @close="sheet.fromHome ? closeSheet() : openSheet({ name: 'accounts' })"
        />
        <AutoCaptureSheet
            v-else-if="sheet?.name === 'capture'"
            :is-native-android="isNativeAndroid"
            :logs="notificationLogs"
            :accounts="accounts"
            :transactions="transactions"
            :keywords="selfTransferKeywords"
            @wallet="(type, prefill) => openSheet({ name: 'transaction', type, accountId: prefill.accountId, prefill })"
            @convert="openSheet({ name: 'edit', transactionId: $event, type: 'transfer' })"
            @close="closeSheet"
            @paste="openSheet({ name: 'parse', prefill: $event && { raw_text: $event.raw_text, package: $event.package_name } })"
        />
        <BackupSheet v-else-if="sheet?.name === 'backup'" :is-native-android="isNativeAndroid" @close="closeSheet" />
    </div>
</template>
