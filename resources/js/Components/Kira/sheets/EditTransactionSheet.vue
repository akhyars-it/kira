<script setup lang="ts">
import type { Account, Category, PaymentMethod, TransactionItem, TransactionType } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AccountPills from '../AccountPills.vue';
import AmountInput from '../AmountInput.vue';
import { evaluate } from '../calculator';
import { paymentMethods } from '../catalog';
import CategoryField from '../CategoryField.vue';
import DateStepper from '../DateStepper.vue';
import { parseSen, senToInput } from '../format';
import FullScreen from '../FullScreen.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{
    transaction: TransactionItem;
    accounts: Account[];
    categories: Category[];
    /** Opens the sheet ready to convert to this type. */
    initialType?: TransactionType;
}>();

const emit = defineEmits<{ close: [] }>();

const tx = props.transaction;

const isIou = tx.iou_flow !== null;
/** Entries tied to an IOU, bill or goal, and adjustments, keep their type. */
const convertible =
    !isIou && !tx.recurring_commitment_id && !tx.savings_goal_id && tx.type !== 'adjustment';
const types: Array<{ value: TransactionType; label: string }> = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
    { value: 'transfer', label: 'Transfer' },
];
/** Archived accounts are not listed, so such an entry stays where it is. */
const isOpen = (id: number | null) => props.accounts.some((a) => a.id === id);

const methods = (Object.keys(paymentMethods) as PaymentMethod[]).map((value) => ({
    value,
    label: paymentMethods[value],
}));

const form = useForm({
    type: tx.type,
    amount_rm: senToInput(tx.amount_sen),
    account_id: tx.account_id as number | null,
    to_account_id: tx.to_account_id,
    category_id: tx.category_id,
    payment_method: tx.payment_method,
    transacted_on: tx.transacted_on.slice(0, 10),
    merchant_or_note: tx.merchant_or_note,
});

const isTransfer = computed(() => form.type === 'transfer' && !isIou);
const hasCategory = computed(() => form.type === 'income' || form.type === 'expense');
const converting = computed(() => form.type !== tx.type);
const canMove = computed(() => !isIou && (converting.value || isOpen(tx.account_id)));
const canRetarget = computed(
    () => isTransfer.value && (converting.value || isOpen(tx.to_account_id)),
);

const filteredCategories = computed(() =>
    props.categories.filter((category) => category.kind === form.type),
);

watch(
    () => form.type,
    (type) => {
        form.clearErrors();
        form.account_id = tx.account_id;
        form.to_account_id = tx.to_account_id;
        form.category_id =
            type === tx.type
                ? tx.category_id
                : (filteredCategories.value.find((c) => c.name === 'Uncategorised')?.id ?? null);

        // Money that came in arrived here, so the owner picks where it came from.
        if (type === 'transfer' && tx.type === 'income') {
            form.to_account_id = tx.account_id;
            form.account_id = null;
        }
    },
);

const destinations = computed(() =>
    props.accounts.filter((account) => account.id !== form.account_id),
);

const errors = computed(() => form.errors as Record<string, string>);

// After the watcher exists, so the accounts are arranged for the new type.
if (props.initialType && convertible) {
    form.type = props.initialType;
}

const submit = () => {
    if (form.processing) {
        return;
    }

    form.transform(({ amount_rm, ...data }) => ({
        ...data,
        // An IOU's amount is fixed, so the original figure goes back untouched.
        amount_sen: isIou ? tx.amount_sen : parseSen(evaluate(amount_rm) ?? ''),
        to_account_id: data.type === 'transfer' ? data.to_account_id : null,
    })).patch(`/transactions/${tx.id}`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
};
</script>

<template>
    <FullScreen title="Edit Transaction" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">
                {{ form.processing ? 'Saving…' : 'Save' }}
            </button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <p v-if="isIou" class="card p-4 text-xs text-slate-600">
                This entry belongs to an IOU, so only its date, note and payment method can change here.
                <span v-if="errors.amount_sen" class="field-error block" role="alert">{{ errors.amount_sen }}</span>
            </p>
            <AmountInput v-else v-model="form.amount_rm" :error="errors.amount_sen" calculator />

            <PillGroup v-if="convertible" v-model="form.type" :options="types" segmented />
            <span v-if="errors.type" class="field-error block" role="alert">{{ errors.type }}</span>

            <AccountPills
                v-if="canMove"
                v-model="form.account_id"
                :accounts="accounts"
                :label="isTransfer ? 'From' : 'Account'"
                :error="errors.account_id"
            />

            <AccountPills
                v-if="canRetarget"
                v-model="form.to_account_id"
                :accounts="destinations"
                label="To"
                :error="errors.to_account_id"
            />

            <CategoryField
                v-if="hasCategory"
                v-model="form.category_id"
                :categories="filteredCategories"
                :error="errors.category_id"
            />

            <PillGroup v-model="form.payment_method" :options="methods" label="Payment method" wrap />

            <DateStepper v-model="form.transacted_on" :error="errors.transacted_on" />

            <label class="block">
                <span class="section-label">Merchant / Note</span>
                <input
                    v-model="form.merchant_or_note"
                    type="text"
                    maxlength="255"
                    class="mt-2 block w-full rounded-2xl border-0 bg-[#F4F4F5] px-4 py-3.5 text-base focus:ring-2 focus:ring-ink"
                />
                <span v-if="errors.merchant_or_note" class="field-error block">{{ errors.merchant_or_note }}</span>
            </label>

            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>
    </FullScreen>
</template>
