<script setup lang="ts">
import type { Account, BillingCycle, Category, Commitment, CommitmentKind } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { Minus, Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AccountPills from '../AccountPills.vue';
import AmountInput from '../AmountInput.vue';
import { billingCycles, commitmentKinds, providers } from '../catalog';
import CategoryField from '../CategoryField.vue';
import { optionalSen, parseSen, senToInput } from '../format';
import FullScreen from '../FullScreen.vue';
import InstitutionLogo from '../InstitutionLogo.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{
    commitment: Commitment | null;
    accounts: Account[];
    categories: Category[];
    defaultGroup?: 'bills' | 'debt';
}>();

const emit = defineEmits<{ close: [] }>();

const existing = props.commitment;
const expenseCategories = props.categories.filter((c) => c.kind === 'expense');
const tenures = [1, 3, 6, 12, 24];
const cycles = (Object.keys(billingCycles) as BillingCycle[]).map((value) => ({
    value,
    label: billingCycles[value].label,
}));
const tickModes = [
    { value: true, label: 'When I tick it', hint: 'Records an expense' },
    { value: false, label: 'Reminder only', hint: 'Ledger untouched' },
];

const form = useForm({
    kind: (existing?.kind ?? (props.defaultGroup === 'debt' ? 'bnpl_instalment' : 'utility_bill')) as CommitmentKind,
    provider: existing?.provider ?? null,
    title: existing?.title ?? '',
    amount_rm: senToInput(existing?.amount_sen ?? null),
    billing_cycle: (existing?.billing_cycle ?? 'monthly') as BillingCycle,
    due_day: String(existing?.due_day ?? new Date().getDate()),
    total_installments: String(existing?.total_installments ?? ''),
    paid_installments: existing?.paid_installments ?? 0,
    principal_rm: senToInput(existing?.principal_total_sen ?? null),
    remaining_rm: senToInput(existing?.remaining_balance_sen == null ? null : Math.max(0, existing.remaining_balance_sen)),
    credit_limit_rm: senToInput(existing?.credit_limit_sen ?? null),
    first_payment_rm: senToInput(existing?.first_payment_sen ?? null),
    auto_record: existing?.auto_record ?? true,
    account_id: existing ? existing.account_id : (props.accounts[0]?.id ?? null),
    category_id: existing ? existing.category_id : (expenseCategories[0]?.id ?? null),
});

const hasTenure = computed(() => form.kind === 'bnpl_instalment' || form.kind === 'loan_financing');
const isDebt = computed(() => commitmentKinds[form.kind].group === 'debt');
const total = computed(() => Number(form.total_installments) || 0);

watch(
    () => form.total_installments,
    () => {
        if (total.value > 0 && form.paid_installments > total.value) {
            form.paid_installments = total.value;
        }
    },
);

const step = (delta: number) => {
    const max = total.value || 600;
    form.paid_installments = Math.max(0, Math.min(max, form.paid_installments + delta));
};

const chooseProvider = (provider: string) => {
    const previous = form.provider;
    form.provider = previous === provider ? null : provider;

    // Fill the title unless the user has typed their own.
    if (form.title === '' || form.title === previous) {
        form.title = form.provider && form.provider !== 'Other' ? form.provider : '';
    }
};

const errors = computed(() => form.errors as Record<string, string>);

const submit = () => {
    if (form.processing) {
        return;
    }

    const request = form.transform(
        ({ amount_rm, principal_rm, remaining_rm, credit_limit_rm, first_payment_rm, ...data }) => ({
            ...data,
            amount_sen: parseSen(amount_rm),
            total_installments: hasTenure.value && data.total_installments !== '' ? data.total_installments : null,
            paid_installments: hasTenure.value ? data.paid_installments : (existing?.paid_installments ?? 0),
            principal_total_sen: hasTenure.value ? optionalSen(principal_rm) : null,
            remaining_balance_sen: hasTenure.value ? optionalSen(remaining_rm) : null,
            first_payment_sen: hasTenure.value ? optionalSen(first_payment_rm) : null,
            credit_limit_sen: data.kind === 'bnpl_postpaid' ? optionalSen(credit_limit_rm) : null,
        }),
    );
    const options = { preserveScroll: true, onSuccess: () => emit('close') };

    if (existing) {
        request.patch(`/commitments/${existing.id}`, options);
    } else {
        request.post('/commitments', options);
    }
};

const toggle = () =>
    router.patch(`/commitments/${existing!.id}/toggle`, {}, { preserveScroll: true, onSuccess: () => emit('close') });

const confirming = ref(false);
const deleting = ref(false);

const remove = () => {
    if (!confirming.value) {
        confirming.value = true;

        return;
    }

    deleting.value = true;
    router.delete(`/commitments/${existing!.id}`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (deleting.value = false),
    });
};
</script>

<template>
    <FullScreen
        :title="commitment ? 'Edit Commitment' : isDebt ? 'New BNPL / Loan' : 'New Bill'"
        cancel-label="Cancel"
        @close="emit('close')"
    >
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">Save</button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <fieldset>
                <legend class="section-label mb-2">Category type</legend>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="(item, key) in commitmentKinds"
                        :key="key"
                        type="button"
                        class="flex min-h-[52px] items-center gap-2 rounded-2xl px-3 py-2 text-left text-xs font-bold shadow-card"
                        :class="form.kind === key ? 'bg-ink text-white' : 'bg-white'"
                        :aria-pressed="form.kind === key"
                        @click="form.kind = key"
                    >
                        <component :is="item.icon" class="h-4 w-4 shrink-0" />
                        {{ item.label }}
                    </button>
                </div>
                <p v-if="errors.kind" class="field-error">{{ errors.kind }}</p>
            </fieldset>

            <fieldset class="min-w-0">
                <legend class="section-label mb-2">Provider</legend>
                <div class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1">
                    <button
                        v-for="provider in providers"
                        :key="provider"
                        type="button"
                        class="pill min-h-[44px] pl-2"
                        :class="form.provider === provider ? 'bg-ink text-white' : ''"
                        :aria-pressed="form.provider === provider"
                        @click="chooseProvider(provider)"
                    >
                        <InstitutionLogo :code="provider" :size="28" />
                        {{ provider }}
                    </button>
                </div>
                <p v-if="errors.provider" class="field-error">{{ errors.provider }}</p>
            </fieldset>

            <label class="block">
                <span class="section-label">Title</span>
                <input v-model="form.title" type="text" maxlength="255" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.title" class="field-error block">{{ errors.title }}</span>
            </label>

            <AmountInput v-model="form.amount_rm" :label="hasTenure ? 'Per instalment' : 'Amount'" :error="errors.amount_sen" />

            <PillGroup v-model="form.billing_cycle" :options="cycles" label="Billing cycle" wrap />

            <label class="block">
                <span class="section-label">Due day (1–31)</span>
                <input v-model="form.due_day" type="text" inputmode="numeric" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.due_day" class="field-error block">{{ errors.due_day }}</span>
            </label>

            <template v-if="hasTenure">
                <fieldset>
                    <legend class="section-label mb-2">Tenure</legend>
                    <div class="grid grid-cols-5 gap-2">
                        <button
                            v-for="months in tenures"
                            :key="months"
                            type="button"
                            class="rounded-2xl py-3 text-center shadow-card"
                            :class="total === months ? 'bg-ink text-white' : 'bg-white'"
                            :aria-pressed="total === months"
                            @click="form.total_installments = String(months)"
                        >
                            <span class="block text-lg font-extrabold">{{ months }}</span>
                            <span class="block text-[10px] font-semibold">mo</span>
                        </button>
                    </div>
                    <input
                        v-model="form.total_installments"
                        type="text"
                        inputmode="numeric"
                        aria-label="Other tenure in instalments"
                        placeholder="Or type the number of instalments"
                        class="field mt-2 bg-white text-sm shadow-card"
                    />
                    <p v-if="errors.total_installments" class="field-error">{{ errors.total_installments }}</p>
                </fieldset>

                <div class="card flex items-center justify-between gap-3 p-4">
                    <div>
                        <p class="section-label">Instalments already paid</p>
                        <p class="text-sm font-bold">{{ form.paid_installments }} of {{ total || '—' }}</p>
                        <p v-if="errors.paid_installments" class="field-error">{{ errors.paid_installments }}</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="squircle" aria-label="One fewer paid" @click="step(-1)"><Minus class="h-4 w-4" /></button>
                        <button type="button" class="squircle" aria-label="One more paid" @click="step(1)"><Plus class="h-4 w-4" /></button>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <label
                        v-for="field in [
                            { key: 'principal_rm' as const, label: 'Principal (RM)', error: errors.principal_total_sen },
                            { key: 'remaining_rm' as const, label: 'Remaining (RM)', error: errors.remaining_balance_sen },
                            { key: 'first_payment_rm' as const, label: 'First payment (RM)', error: errors.first_payment_sen },
                        ]"
                        :key="field.key"
                        class="block"
                    >
                        <span class="section-label">{{ field.label }}</span>
                        <input v-model="form[field.key]" type="text" inputmode="decimal" placeholder="Optional" class="field mt-2 bg-white text-sm tabular-nums shadow-card" />
                        <span v-if="field.error" class="field-error block">{{ field.error }}</span>
                    </label>
                </div>
            </template>

            <label v-if="form.kind === 'bnpl_postpaid'" class="block">
                <span class="section-label">Credit limit (RM)</span>
                <input v-model="form.credit_limit_rm" type="text" inputmode="decimal" placeholder="Optional" class="field mt-2 bg-white tabular-nums shadow-card" />
                <span v-if="errors.credit_limit_sen" class="field-error block">{{ errors.credit_limit_sen }}</span>
            </label>

            <fieldset>
                <legend class="section-label mb-2">Recording</legend>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="mode in tickModes"
                        :key="mode.label"
                        type="button"
                        class="rounded-2xl p-3 text-left shadow-card"
                        :class="form.auto_record === mode.value ? 'bg-ink text-white' : 'bg-white'"
                        :aria-pressed="form.auto_record === mode.value"
                        @click="form.auto_record = mode.value"
                    >
                        <span class="block text-sm font-bold">{{ mode.label }}</span>
                        <span class="block text-xs opacity-80">{{ mode.hint }}</span>
                    </button>
                </div>
            </fieldset>

            <AccountPills v-model="form.account_id" :accounts="accounts" label="Pay from" none-label="No default" :error="errors.account_id" />

            <CategoryField v-model="form.category_id" :categories="expenseCategories" any-label="No default" :error="errors.category_id" />
            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>

        <template v-if="commitment">
            <button v-if="commitment.status !== 'completed'" type="button" class="btn-secondary w-full bg-white shadow-card" @click="toggle">
                {{ commitment.status === 'paused' ? 'Resume' : 'Pause' }}
            </button>
            <button type="button" class="btn-danger w-full" :disabled="deleting" @click="remove">
                {{ confirming ? 'Tap again to delete' : 'Delete' }}
            </button>
        </template>
    </FullScreen>
</template>
