<script setup lang="ts">
import type { Account, Category, LedgerFilters, SortOrder, TransactionItem } from '@/types/kira';
import { computed, reactive, ref } from 'vue';
import { institutionOf, sourceLabels } from './catalog';
import CategoryField from './CategoryField.vue';
import { parseSen, senToInput } from './format';
import FullScreen from './FullScreen.vue';
import InstitutionLogo from './InstitutionLogo.vue';
import { defaultFilters, filterTransactions, sortLabels } from './ledger';
import PillGroup from './PillGroup.vue';

const props = defineProps<{
    filters: LedgerFilters;
    accounts: Account[];
    categories: Category[];
    transactions: TransactionItem[];
    currentMonth: string;
}>();

const emit = defineEmits<{ close: []; apply: [filters: LedgerFilters] }>();

const draft = reactive<LedgerFilters>({ ...props.filters });
const min = ref(senToInput(props.filters.minSen));
const max = ref(senToInput(props.filters.maxSen));

const sorts = (Object.keys(sortLabels) as SortOrder[]).map((value) => ({ value, label: sortLabels[value] }));

const result = computed<LedgerFilters>(() => ({
    ...draft,
    minSen: parseSen(min.value),
    maxSen: parseSen(max.value),
}));

const count = computed(() => filterTransactions(props.transactions, result.value).length);

const reset = () => {
    Object.assign(draft, defaultFilters(props.currentMonth));
    min.value = '';
    max.value = '';
};

const types = [
    { value: 'income' as const, label: 'Income' },
    { value: 'expense' as const, label: 'Expense' },
    { value: 'transfer' as const, label: 'Transfers' },
    { value: 'adjustment' as const, label: 'Adjustments' },
];

const sources = [
    { value: 'all' as const, label: 'All sources' },
    { value: 'manual' as const, label: sourceLabels.manual },
    { value: 'notification_parser' as const, label: 'Auto-Capture' },
    { value: 'csv_import' as const, label: sourceLabels.csv_import },
];
</script>

<template>
    <FullScreen title="Filter & sort" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="py-2 text-sm font-bold" @click="reset">Reset</button>
        </template>

        <PillGroup v-model="draft.sort" :options="sorts" label="Sort by" wrap />

        <fieldset>
            <legend class="section-label mb-2">Type</legend>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="type in types"
                    :key="type.value"
                    type="button"
                    role="radio"
                    class="flex flex-col items-center gap-2 rounded-2xl bg-white py-3 text-xs font-bold shadow-card"
                    :class="draft.type === type.value ? 'ring-2 ring-ink' : ''"
                    :aria-checked="draft.type === type.value"
                    @click="draft.type = draft.type === type.value ? 'all' : type.value"
                >
                    <span class="h-4 w-4 rounded-full border-2" :class="draft.type === type.value ? 'border-[5px] border-ink' : 'border-slate-400'" />
                    {{ type.label }}
                </button>
            </div>
        </fieldset>

        <fieldset>
            <legend class="section-label mb-2">Amount</legend>
            <div class="grid grid-cols-2 gap-3">
                <input v-model="min" type="text" inputmode="decimal" aria-label="Minimum amount" placeholder="Min (RM)" class="field bg-white tabular-nums shadow-card" />
                <input v-model="max" type="text" inputmode="decimal" aria-label="Maximum amount" placeholder="Max (RM)" class="field bg-white tabular-nums shadow-card" />
            </div>
        </fieldset>

        <fieldset>
            <legend class="section-label mb-2">Category</legend>
            <CategoryField v-model="draft.categoryId" :categories="categories" any-label="All categories" />
        </fieldset>

        <fieldset>
            <legend class="section-label mb-2">Account</legend>
            <div class="card divide-y divide-slate-100 px-4">
                <button
                    v-for="account in [null, ...accounts]"
                    :key="account?.id ?? 'all'"
                    type="button"
                    role="radio"
                    class="flex w-full items-center gap-3 py-3 text-left text-sm font-semibold"
                    :aria-checked="draft.accountId === (account?.id ?? null)"
                    @click="draft.accountId = account?.id ?? null"
                >
                    <InstitutionLogo v-if="account" :code="institutionOf(account)" :size="32" />
                    <span v-else class="h-8 w-8 rounded-xl bg-tile" />
                    <span class="flex-1 truncate">{{ account?.name ?? 'All accounts' }}</span>
                    <span class="h-5 w-5 rounded-full border-2" :class="draft.accountId === (account?.id ?? null) ? 'border-[6px] border-ink' : 'border-slate-400'" />
                </button>
            </div>
        </fieldset>

        <fieldset>
            <legend class="section-label mb-2">Source</legend>
            <div class="card divide-y divide-slate-100 px-4">
                <button
                    v-for="source in sources"
                    :key="source.value"
                    type="button"
                    role="radio"
                    class="flex w-full items-center justify-between py-3 text-left text-sm font-semibold"
                    :aria-checked="draft.source === source.value"
                    @click="draft.source = source.value"
                >
                    {{ source.label }}
                    <span class="h-5 w-5 rounded-full border-2" :class="draft.source === source.value ? 'border-[6px] border-ink' : 'border-slate-400'" />
                </button>
            </div>
        </fieldset>

        <template #footer>
            <button type="button" class="btn-primary w-full" :disabled="count === 0" @click="emit('apply', result)">
                {{ count === 0 ? 'No matching transactions' : `Show ${count} transaction${count === 1 ? '' : 's'}` }}
            </button>
        </template>
    </FullScreen>
</template>
