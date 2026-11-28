<script setup lang="ts">
import type { Account, Category } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { RotateCw } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { cardStyle, institutionOf } from './catalog';
import CategoryIcon from './CategoryIcon.vue';
import { amountsHidden, parseSen, senToInput, todayISO } from './format';
import InstitutionLogo from './InstitutionLogo.vue';

const props = defineProps<{
    account: Account;
    accounts: Account[];
    categories: Category[];
}>();

const emit = defineEmits<{ done: [] }>();

type Mode = 'expense' | 'adjust' | 'transfer';

const modes: Array<{ id: Mode; label: string }> = [
    { id: 'expense', label: 'Expense' },
    { id: 'adjust', label: 'Add / Adjust' },
    { id: 'transfer', label: 'Transfer' },
];

const mode = ref<Mode>('expense');
const adjustMode = ref<'add' | 'set'>('add');

const ofKind = (kind: Category['kind']) => props.categories.filter((c) => c.kind === kind);

const targets = computed(() => props.accounts.filter((a) => a.id !== props.account.id));

const form = useForm({
    amount_rm: '',
    // Left empty while amounts are hidden, so the back does not reveal the balance.
    target_rm: amountsHidden.value ? '' : senToInput(props.account.balance_sen),
    note: '',
    expense_category_id: ofKind('expense')[0]?.id ?? null,
    // A top-up is rarely salary, so it starts as "Other".
    income_category_id:
        (ofKind('income').find((c) => c.name === 'Other') ?? ofKind('income')[0])?.id ?? null,
    to_account_id: targets.value[0]?.id ?? null,
});

watch([mode, adjustMode], () => form.clearErrors());

const isSetExact = computed(() => mode.value === 'adjust' && adjustMode.value === 'set');

const choices = computed(() => {
    if (mode.value === 'expense') {
        return ofKind('expense');
    }

    // The default top-up category leads, so the selected pill is visible.
    return [...ofKind('income')].sort((a, b) => Number(b.name === 'Other') - Number(a.name === 'Other'));
});

const chosenCategory = computed({
    get: () => (mode.value === 'expense' ? form.expense_category_id : form.income_category_id),
    set: (id) => {
        if (mode.value === 'expense') {
            form.expense_category_id = id;
        } else {
            form.income_category_id = id;
        }
    },
});

const submitLabel = computed(() => {
    if (mode.value === 'expense') {
        return 'Record Expense';
    }

    if (mode.value === 'transfer') {
        return 'Transfer';
    }

    return adjustMode.value === 'add' ? 'Add Money' : 'Set Balance';
});

const error = computed(() => Object.values(form.errors)[0]);

const submit = () => {
    if (form.processing) {
        return;
    }

    const options = { preserveScroll: true, onSuccess: () => emit('done') };

    if (isSetExact.value) {
        form.transform((data) => ({
            balance_sen: parseSen(data.target_rm),
            note: data.note.trim() || null,
        })).post(`/accounts/${props.account.id}/adjust`, options);

        return;
    }

    const type = mode.value === 'adjust' ? 'income' : mode.value;
    const categoryId = chosenCategory.value;

    form.transform((data) => {
        const target = targets.value.find((a) => a.id === data.to_account_id)?.name ?? 'account';
        const fallback = {
            expense: props.categories.find((c) => c.id === categoryId)?.name ?? 'Expense',
            income: 'Top up',
            transfer: `Transfer to ${target}`,
        }[type];

        return {
            type,
            account_id: props.account.id,
            to_account_id: type === 'transfer' ? data.to_account_id : null,
            category_id: type === 'transfer' ? null : categoryId,
            amount_sen: parseSen(data.amount_rm),
            merchant_or_note: data.note.trim() || fallback,
            transacted_on: todayISO(),
        };
    }).post('/transactions', options);
};
</script>

<template>
    <!-- Sized for the 208px deck: tabs, amount, one row of choices and the action. -->
    <form
        class="flex h-full w-full touch-pan-y flex-col gap-1.5 overflow-y-auto overscroll-contain rounded-[24px] border border-white/10 p-2.5"
        :style="cardStyle(account.card_theme)"
        novalidate
        :aria-label="`Quick actions for ${account.name}`"
        @submit.prevent="submit"
    >
        <div class="flex shrink-0 items-center gap-1.5">
            <div class="card-chip grid flex-1 grid-cols-[1fr_1.35fr_1fr] gap-0.5 rounded-full p-0.5">
                <button
                    v-for="tab in modes"
                    :key="tab.id"
                    type="button"
                    class="whitespace-nowrap rounded-full py-1.5 text-[11px] font-bold"
                    :class="mode === tab.id ? 'card-solid' : ''"
                    :aria-pressed="mode === tab.id"
                    @click="mode = tab.id"
                >
                    {{ tab.label }}
                </button>
            </div>
            <button type="button" class="card-chip flex h-8 w-8 shrink-0 items-center justify-center rounded-xl" aria-label="Flip back" @click="emit('done')">
                <RotateCw class="h-4 w-4" />
            </button>
        </div>

        <div v-if="mode === 'adjust'" class="grid shrink-0 grid-cols-2 gap-1">
            <button
                v-for="option in [
                    { id: 'add' as const, label: '+ Add Money' },
                    { id: 'set' as const, label: 'Set Exact' },
                ]"
                :key="option.id"
                type="button"
                class="rounded-full py-1 text-[11px] font-bold"
                :class="adjustMode === option.id ? 'card-solid' : 'card-chip'"
                :aria-pressed="adjustMode === option.id"
                @click="adjustMode = option.id"
            >
                {{ option.label }}
            </button>
        </div>

        <label class="card-chip flex shrink-0 items-center gap-2 rounded-xl px-3">
            <span class="card-muted text-xs font-bold">RM</span>
            <input
                v-if="isSetExact"
                v-model="form.target_rm"
                type="text"
                inputmode="decimal"
                placeholder="New balance"
                aria-label="New balance in ringgit"
                class="card-input !bg-transparent !px-0 !py-1 text-lg font-bold tabular-nums"
            />
            <input
                v-else
                v-model="form.amount_rm"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                aria-label="Amount in ringgit"
                class="card-input !bg-transparent !px-0 !py-1 text-lg font-bold tabular-nums"
            />
        </label>

        <p v-if="error" class="shrink-0 text-[11px] font-semibold" style="color: var(--card-error)" role="alert">{{ error }}</p>

        <div v-if="mode === 'transfer'" class="no-scrollbar flex shrink-0 gap-1.5 overflow-x-auto">
            <button
                v-for="target in targets"
                :key="target.id"
                type="button"
                class="flex shrink-0 items-center gap-1.5 rounded-full py-0.5 pl-0.5 pr-2.5 text-[11px] font-semibold"
                :class="form.to_account_id === target.id ? 'card-solid' : 'card-chip'"
                :aria-pressed="form.to_account_id === target.id"
                @click="form.to_account_id = target.id"
            >
                <InstitutionLogo :code="institutionOf(target)" :size="24" />
                {{ target.name }}
            </button>
            <p v-if="!targets.length" class="card-muted py-1 text-[11px]">Add another account first.</p>
        </div>

        <div v-else-if="!isSetExact" class="no-scrollbar flex shrink-0 gap-1.5 overflow-x-auto">
            <button
                v-for="category in choices"
                :key="category.id"
                type="button"
                class="flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1.5 text-[11px] font-semibold"
                :class="chosenCategory === category.id ? 'card-solid' : 'card-chip'"
                :aria-pressed="chosenCategory === category.id"
                @click="chosenCategory = category.id"
            >
                <CategoryIcon :icon="category.icon" :name="category.name" bare class="h-3 w-3" />
                {{ category.name }}
            </button>
        </div>

        <p v-else class="card-muted shrink-0 text-[11px]">The difference is recorded as an adjustment.</p>

        <div class="mt-auto flex shrink-0 gap-1.5">
            <input
                v-if="mode !== 'transfer'"
                v-model="form.note"
                type="text"
                maxlength="255"
                placeholder="Note"
                aria-label="Note (optional)"
                class="card-input flex-1 !rounded-full !py-1.5 text-xs"
            />
            <button
                type="submit"
                class="card-solid min-h-[34px] shrink-0 rounded-full px-3 text-xs font-bold disabled:opacity-50"
                :class="mode === 'transfer' ? 'w-full' : ''"
                :disabled="form.processing || (mode === 'transfer' && !targets.length)"
            >
                {{ form.processing ? 'Saving…' : submitLabel }}
            </button>
        </div>
    </form>
</template>
