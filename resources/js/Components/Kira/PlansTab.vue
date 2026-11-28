<script setup lang="ts">
import type { BudgetItem, Category, Commitment, Iou, PlanFilter, SavingsGoal, SheetState } from '@/types/kira';
import { router } from '@inertiajs/vue3';
import { LayoutGrid, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { billingCycles, commitmentKinds, goalIcons } from './catalog';
import CategoryIcon from './CategoryIcon.vue';
import CommitmentRow from './CommitmentRow.vue';
import { formatRM, shortDate } from './format';
import PillGroup from './PillGroup.vue';
import PlanCard from './PlanCard.vue';
import ProgressBar from './ProgressBar.vue';

const props = defineProps<{
    categories: Category[];
    commitments: Commitment[];
    budgets: BudgetItem[];
    categorySpendSen: Record<string, number>;
    monthExpenseSen: number;
    goals: SavingsGoal[];
    ious: Iou[];
    currentMonth: string;
}>();

const filter = defineModel<PlanFilter>('filter', { required: true });

const emit = defineEmits<{ open: [sheet: SheetState] }>();

const filters: Array<{ value: PlanFilter; label: string }> = [
    { value: 'all', label: 'All' },
    { value: 'spend', label: 'Spend' },
    { value: 'save', label: 'Save' },
    { value: 'owe', label: 'Owe' },
    { value: 'people', label: 'People' },
];

const shows = (section: PlanFilter) => filter.value === 'all' || filter.value === section;

const budgetRows = computed(() =>
    [...props.budgets]
        .sort((a, b) => (a.category_id ?? 0) - (b.category_id ?? 0))
        .map((budget) => ({
            ...budget,
            category: props.categories.find((c) => c.id === budget.category_id),
            name: budget.category_id === null
                ? 'All spending'
                : (props.categories.find((c) => c.id === budget.category_id)?.name ?? 'Category'),
            spent: budget.category_id === null
                ? props.monthExpenseSen
                : Number(props.categorySpendSen[budget.category_id] ?? 0),
        })),
);

const inGroup = (group: 'bills' | 'debt') =>
    props.commitments.filter((item) => commitmentKinds[item.kind].group === group);

const bills = computed(() => inGroup('bills'));
const debts = computed(() => inGroup('debt'));

const monthlySummary = (items: Commitment[]) => {
    const total = items
        .filter((item) => item.status === 'active')
        .reduce((sum, item) => sum + item.amount_sen * billingCycles[item.billing_cycle].perMonth, 0);

    return items.length ? `About ${formatRM(Math.round(total))} a month` : undefined;
};

const savedSummary = computed(() =>
    props.goals.length
        ? `${formatRM(props.goals.reduce((s, g) => s + g.saved_sen, 0))} of ${formatRM(props.goals.reduce((s, g) => s + g.target_sen, 0))}`
        : undefined,
);

const openIous = computed(() => props.ious.filter((iou) => !iou.is_settled));
const settledIous = computed(() => props.ious.filter((iou) => iou.is_settled));
const showSettled = ref(false);

const owed = (direction: Iou['direction']) =>
    openIous.value.filter((i) => i.direction === direction).reduce((s, i) => s + i.amount_sen, 0);

/** Where the money went, shown only when a balance actually moved. */
const accountBadge = (iou: Iou): string | null => {
    if (iou.is_settled) {
        const name = iou.settlement_account?.name;

        return name ? `${iou.direction === 'owed_to_me' ? 'Repaid into' : 'Repaid from'} ${name}` : null;
    }

    return iou.transactions_count && iou.account
        ? `${iou.direction === 'owed_to_me' ? 'Paid from' : 'Added to'} ${iou.account.name}`
        : null;
};

const confirmingIou = ref<number | null>(null);

const removeIou = (iou: Iou) => {
    if (confirmingIou.value !== iou.id) {
        confirmingIou.value = iou.id;

        return;
    }

    router.delete(`/ious/${iou.id}`, { preserveScroll: true });
};
</script>

<template>
    <div class="space-y-4">
        <h1 class="text-2xl font-extrabold leading-tight tracking-tight">Plan, save, and clear debt</h1>

        <PillGroup v-model="filter" :options="filters" />

        <PlanCard
            v-if="shows('spend')"
            title="Monthly budgets"
            :empty="budgetRows.length ? undefined : 'No budgets for this month yet.'"
            @add="emit('open', { name: 'budget', categoryId: null })"
        >
            <button
                v-for="row in budgetRows"
                :key="row.id"
                type="button"
                class="flex w-full items-center gap-3 py-3 text-left"
                @click="emit('open', { name: 'budget', categoryId: row.category_id })"
            >
                <CategoryIcon v-if="row.category" :icon="row.category.icon" :name="row.category.name" />
                <span v-else class="squircle bg-[#F4F4F5]"><LayoutGrid class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1 space-y-1.5">
                <span class="flex justify-between gap-3">
                    <span class="truncate text-sm font-semibold">{{ row.name }}</span>
                    <span class="shrink-0 text-xs tabular-nums text-slate-600">
                        {{ formatRM(row.spent) }} / {{ formatRM(row.limit_sen) }}
                    </span>
                </span>
                    <ProgressBar :value="row.spent" :max="row.limit_sen" :label="`${row.name} budget used`" warn />
                </span>
            </button>
        </PlanCard>

        <PlanCard
            v-if="shows('spend')"
            title="Bills & subscriptions"
            :summary="monthlySummary(bills)"
            :empty="bills.length ? undefined : 'No bills yet.'"
            @add="emit('open', { name: 'commitment', commitmentId: null, group: 'bills' })"
        >
            <CommitmentRow
                v-for="item in bills"
                :key="item.id"
                :commitment="item"
                :current-month="currentMonth"
                @edit="emit('open', { name: 'commitment', commitmentId: item.id })"
            />
        </PlanCard>

        <PlanCard
            v-if="shows('save')"
            title="Savings goals"
            :summary="savedSummary"
            :empty="goals.length ? undefined : 'No savings goals yet.'"
            @add="emit('open', { name: 'goal' })"
        >
            <button
                v-for="goal in goals"
                :key="goal.id"
                type="button"
                class="flex w-full items-center gap-3 py-3 text-left"
                @click="emit('open', { name: 'goal-detail', goalId: goal.id })"
            >
                <span class="squircle"><component :is="goalIcons[goal.icon] ?? goalIcons.flag" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1 space-y-1.5">
                    <span class="flex justify-between gap-3">
                        <span class="truncate text-sm font-semibold">{{ goal.title }}</span>
                        <span class="shrink-0 text-xs tabular-nums text-slate-600">
                            {{ goal.status === 'completed' ? 'Reached' : `${formatRM(goal.saved_sen)} / ${formatRM(goal.target_sen)}` }}
                        </span>
                    </span>
                    <ProgressBar :value="goal.saved_sen" :max="goal.target_sen" :label="`${goal.title} saved`" />
                </span>
            </button>
        </PlanCard>

        <PlanCard
            v-if="shows('owe')"
            title="Loans & BNPL"
            :summary="monthlySummary(debts)"
            :empty="debts.length ? undefined : 'No loans or BNPL plans.'"
            @add="emit('open', { name: 'commitment', commitmentId: null, group: 'debt' })"
        >
            <CommitmentRow
                v-for="item in debts"
                :key="item.id"
                :commitment="item"
                :current-month="currentMonth"
                @edit="emit('open', { name: 'commitment', commitmentId: item.id })"
            />
        </PlanCard>

        <PlanCard
            v-if="shows('people')"
            title="Who owes who"
            :summary="ious.length ? `Owed to me ${formatRM(owed('owed_to_me'))} · I owe ${formatRM(owed('i_owe'))}` : undefined"
            :empty="ious.length ? undefined : 'Nobody owes anybody.'"
            @add="emit('open', { name: 'iou' })"
        >
            <article
                v-for="iou in showSettled ? ious : openIous"
                :key="iou.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3"
            >
                <span class="squircle text-sm font-bold uppercase">{{ iou.person_name.charAt(0) }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ iou.person_name }}</p>
                    <p class="truncate text-xs text-slate-600">
                        {{ iou.direction === 'owed_to_me' ? 'Owes me' : 'I owe' }}
                        <template v-if="iou.is_settled && iou.settled_on"> · Settled {{ shortDate(iou.settled_on) }}</template>
                        <template v-else-if="iou.due_on"> · Due {{ shortDate(iou.due_on) }}</template>
                        <template v-if="iou.note"> · {{ iou.note }}</template>
                    </p>
                    <p class="text-sm font-bold tabular-nums">{{ formatRM(iou.amount_sen) }}</p>
                </div>
                <button
                    type="button"
                    class="flex h-9 shrink-0 items-center justify-center rounded-full px-2.5 text-xs font-bold"
                    :class="confirmingIou === iou.id ? 'bg-danger text-white' : 'text-slate-600'"
                    :aria-label="`Delete IOU for ${iou.person_name}`"
                    @click="removeIou(iou)"
                >
                    <template v-if="confirmingIou === iou.id">
                        {{ iou.transactions_count ? 'Delete & reverse?' : 'Delete?' }}
                    </template>
                    <Trash2 v-else class="h-4 w-4" />
                </button>
                <div
                    v-if="accountBadge(iou) || !iou.is_settled"
                    class="flex w-full flex-wrap items-center justify-between gap-2 pl-[52px]"
                >
                    <span
                        v-if="accountBadge(iou)"
                        class="min-w-0 break-words rounded-md bg-tile px-2 py-1 text-[11px] font-semibold text-slate-700"
                    >
                        {{ accountBadge(iou) }}
                    </span>
                    <button
                        v-if="!iou.is_settled"
                        type="button"
                        class="btn-primary ml-auto min-h-[36px] px-3 text-xs"
                        @click="emit('open', { name: 'iou-settle', iouId: iou.id })"
                    >
                        Mark Settled
                    </button>
                </div>
            </article>
            <button v-if="settledIous.length" type="button" class="w-full py-3 text-xs font-bold" @click="showSettled = !showSettled">
                {{ showSettled ? 'Hide settled' : `Show ${settledIous.length} settled` }}
            </button>
        </PlanCard>
    </div>
</template>
