<script setup lang="ts">
import type { Account, Category, ExpensePrefill, PaymentMethod, TransactionType } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { ChevronRight, HandCoins, Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AccountPills from '../AccountPills.vue';
import AmountInput from '../AmountInput.vue';
import { paymentMethods } from '../catalog';
import { evaluate } from '../calculator';
import CategoryField from '../CategoryField.vue';
import DateStepper from '../DateStepper.vue';
import { formatRM, optionalSen, parseSen, todayISO } from '../format';
import FullScreen from '../FullScreen.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    initialType?: TransactionType;
    initialAccountId?: number | null;
    /** From a captured alert: only the amount and merchant are left to type. */
    prefill?: ExpensePrefill;
}>();

const emit = defineEmits<{
    close: [];
    lend: [prefill: { amount_rm: string; account_id: number | null; note: string }];
}>();

const types: Array<{ value: TransactionType; label: string }> = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
    { value: 'transfer', label: 'Transfer' },
];

const methods = (['qr', 'transfer', 'card', 'cash', 'ewallet'] as const).map(
    (value) => ({ value: value as PaymentMethod, label: paymentMethods[value] }),
);

const firstCategory = (kind: string) =>
    props.categories.find((category) => category.kind === kind)?.id ?? null;

const initialType = props.initialType ?? 'expense';

const form = useForm({
    type: initialType,
    amount_rm: '',
    merchant_or_note: '',
    account_id: props.initialAccountId ?? props.accounts[0]?.id ?? null,
    to_account_id: null as number | null,
    category_id: firstCategory(initialType === 'income' ? 'income' : 'expense'),
    payment_method:
        props.prefill?.paymentMethod ?? ((initialType === 'transfer' ? 'transfer' : 'qr') as PaymentMethod),
    transacted_on: props.prefill?.date ?? todayISO(),
    fee_rm: '',
    fee_category_id: null as number | null,
});

const showFee = ref(false);

const feeCategories = computed(() =>
    ['Bills & Utilities', 'Other']
        .map((name) => props.categories.find((c) => c.kind === 'expense' && c.name === name))
        .filter((c): c is Category => Boolean(c)),
);

form.fee_category_id = feeCategories.value[0]?.id ?? null;

const sourceAccount = computed(() => props.accounts.find((a) => a.id === form.account_id));

/** A sum left in the field is worked out first; an unreadable one is rejected by the server. */
const amountSen = () => parseSen(evaluate(form.amount_rm) ?? '');

const lend = () =>
    emit('lend', {
        amount_rm: evaluate(form.amount_rm) ?? '',
        account_id: form.account_id,
        note: form.merchant_or_note,
    });

const filteredCategories = computed(() =>
    props.categories.filter((category) => category.kind === form.type),
);

const destinations = computed(() =>
    props.accounts.filter((account) => account.id !== form.account_id),
);

watch(
    () => [form.type, form.account_id] as const,
    ([type], previous) => {
        form.clearErrors();

        if (!filteredCategories.value.some((c) => c.id === form.category_id)) {
            form.category_id = firstCategory(type);
        }

        if (!destinations.value.some((a) => a.id === form.to_account_id)) {
            // From an alert, guessing where the money went would be worse than asking.
            form.to_account_id = props.prefill ? null : (destinations.value[0]?.id ?? null);
        }

        if (previous && type !== previous[0]) {
            form.payment_method = type === 'transfer' ? 'transfer' : 'qr';
        }
    },
    { immediate: true },
);

const errors = computed(() => form.errors as Record<string, string>);

/** The note is optional here, so fall back to something readable. */
const fallbackNote = () =>
    form.type === 'transfer'
        ? `Transfer to ${props.accounts.find((a) => a.id === form.to_account_id)?.name ?? 'account'}`
        : (filteredCategories.value.find((c) => c.id === form.category_id)?.name ?? 'Transaction');

const submit = () => {
    if (form.processing) {
        return;
    }

    form.transform(({ amount_rm, fee_rm, fee_category_id, ...data }) => ({
        ...data,
        amount_sen: amountSen(),
        // Money coming in does not answer a payment alert.
        ...(props.prefill?.logId && data.type !== 'income'
            ? { notification_log_id: props.prefill.logId }
            : {}),
        ...(data.type === 'transfer' && showFee.value
            ? { fee_sen: optionalSen(fee_rm), fee_category_id }
            : {}),
        merchant_or_note: data.merchant_or_note.trim() || fallbackNote(),
        to_account_id: data.type === 'transfer' ? data.to_account_id : null,
        category_id: data.type === 'transfer' ? null : data.category_id,
    })).post('/transactions', {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
};
</script>

<template>
    <FullScreen title="New Transaction" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">
                {{ form.processing ? 'Saving…' : 'Save' }}
            </button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <PillGroup v-model="form.type" :options="types" segmented />

            <AmountInput v-model="form.amount_rm" :error="errors.amount_sen" calculator :focus-on-open="Boolean(prefill)" />

            <AccountPills
                v-model="form.account_id"
                :accounts="accounts"
                :label="form.type === 'transfer' ? 'From' : form.type === 'income' ? 'Into account' : 'Paid from'"
                :error="errors.account_id"
            />
            <p v-if="form.type === 'transfer' && sourceAccount" class="!mt-1 px-1 text-xs font-semibold tabular-nums text-slate-600">
                Balance {{ formatRM(sourceAccount.balance_sen) }}
            </p>

            <AccountPills
                v-if="form.type === 'transfer'"
                v-model="form.to_account_id"
                :accounts="destinations"
                label="To"
                :error="errors.to_account_id"
            />

            <CategoryField
                v-else
                v-model="form.category_id"
                :categories="filteredCategories"
                :error="errors.category_id"
            />

            <PillGroup v-model="form.payment_method" :options="methods" label="Payment method" wrap />

            <section v-if="form.type === 'transfer'" class="space-y-3">
                <button v-if="!showFee" type="button" class="btn-secondary w-full bg-white shadow-card" @click="showFee = true">
                    <Plus class="h-4 w-4" /> Add charges or interest
                </button>
                <div v-else class="card space-y-3 p-4">
                    <label class="block">
                        <span class="section-label">Charges or interest (RM)</span>
                        <input v-model="form.fee_rm" type="text" inputmode="decimal" placeholder="0.00" class="field mt-2 tabular-nums" />
                        <span v-if="errors.fee_sen" class="field-error block">{{ errors.fee_sen }}</span>
                    </label>
                    <PillGroup
                        v-model="form.fee_category_id"
                        :options="feeCategories.map((c) => ({ value: c.id as number | null, label: c.name }))"
                        label="Record charges as"
                        wrap
                    />
                    <p class="text-xs text-slate-600">Recorded as a separate expense on the From account.</p>
                </div>
            </section>

            <DateStepper v-model="form.transacted_on" :error="errors.transacted_on" />

            <label class="block">
                <span class="section-label">Merchant / Note</span>
                <input
                    v-model="form.merchant_or_note"
                    type="text"
                    maxlength="255"
                    placeholder="Optional"
                    class="mt-2 block w-full rounded-2xl border-0 bg-[#F4F4F5] px-4 py-3.5 text-base placeholder:text-slate-600 focus:ring-2 focus:ring-ink"
                />
                <span v-if="errors.merchant_or_note" class="field-error block">{{ errors.merchant_or_note }}</span>
            </label>
            <button
                v-if="form.type === 'expense'"
                type="button"
                class="card flex w-full items-center gap-3 p-4 text-left"
                @click="lend"
            >
                <span class="squircle h-9 w-9 bg-[#F4F4F5]"><HandCoins class="h-4 w-4" /></span>
                <span class="flex-1 text-sm font-semibold">Lent it to someone? Track it in Who Owes Who</span>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-600" />
            </button>

            <!-- Lets the keyboard's enter key save. -->
            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>
    </FullScreen>
</template>
