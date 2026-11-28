<script setup lang="ts">
import type { Account, AccountType, CardTheme, Institution } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AccountCard from '../AccountCard.vue';
import AccountPills from '../AccountPills.vue';
import { cardThemes, institutionOf, institutions } from '../catalog';
import { optionalSen, parseSen, senToInput } from '../format';
import FullScreen from '../FullScreen.vue';
import InstitutionLogo from '../InstitutionLogo.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{ account: Account | null; accounts: Account[] }>();

const emit = defineEmits<{ close: [] }>();

const existing = props.account;

const types: Array<{ value: AccountType; label: string }> = [
    { value: 'bank', label: 'Bank' },
    { value: 'ewallet', label: 'E-wallet' },
    { value: 'cash', label: 'Cash' },
    { value: 'credit', label: 'Credit' },
];

const fundingModes = [
    { value: 'new_money' as const, label: 'New money' },
    { value: 'split_transfer' as const, label: 'Split from another account' },
];

const form = useForm({
    name: existing?.name ?? '',
    type: (existing?.type ?? 'bank') as AccountType,
    institution: (existing ? institutionOf(existing) : 'other') as Institution,
    card_theme: (existing?.card_theme ?? 'obsidian') as CardTheme,
    credit_limit_rm: senToInput(existing?.credit_limit_sen ?? null),
    opening_rm: '0.00',
    funding_mode: 'new_money' as 'new_money' | 'split_transfer',
    source_account_id: props.accounts[0]?.id ?? null,
    count_in_available_funds: existing?.count_in_available_funds ?? true,
});

// Credit and savings products default to being left out of available funds.
if (!existing) {
    watch(
        () => [form.type, form.institution],
        () => {
            form.count_in_available_funds =
                form.type !== 'credit' &&
                !['asb', 'kwsp', 'tabung_haji'].includes(form.institution);
        },
    );
}

const preview = computed(() => ({
    name: form.name,
    type: form.type,
    institution: form.institution,
    card_theme: form.card_theme,
    color: existing?.color ?? '#64748B',
    balance_sen: existing?.balance_sen ?? parseSen(form.opening_rm) ?? 0,
    credit_limit_sen: parseSen(form.credit_limit_rm),
    count_in_available_funds: form.count_in_available_funds,
}));

const errors = computed(() => form.errors as Record<string, string>);

const submit = () => {
    if (form.processing) {
        return;
    }

    const request = form.transform(
        ({ opening_rm, credit_limit_rm, funding_mode, source_account_id, ...data }) => ({
            ...data,
            credit_limit_sen: data.type === 'credit' ? optionalSen(credit_limit_rm) : null,
            ...(existing
                ? {}
                : {
                      opening_balance_sen: parseSen(opening_rm),
                      funding_mode,
                      source_account_id: funding_mode === 'split_transfer' ? source_account_id : null,
                  }),
        }),
    );
    const options = { preserveScroll: true, onSuccess: () => emit('close') };

    if (existing) {
        request.patch(`/accounts/${existing.id}`, options);
    } else {
        request.post('/accounts', options);
    }
};

const adjustForm = useForm({ balance_rm: senToInput(existing?.balance_sen ?? 0) });

const adjust = () =>
    adjustForm
        .transform((data) => ({ balance_sen: parseSen(data.balance_rm) }))
        .post(`/accounts/${existing!.id}/adjust`, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });

const adjustError = computed(() => (adjustForm.errors as Record<string, string>).balance_sen);

const historyCount =
    (existing?.transactions_count ?? 0) + (existing?.incoming_transfers_count ?? 0);
const confirming = ref(false);
const deleting = ref(false);

const remove = () => {
    if (!confirming.value) {
        confirming.value = true;

        return;
    }

    deleting.value = true;
    router.delete(`/accounts/${existing!.id}`, {
        data: { confirm: true },
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (deleting.value = false),
    });
};
</script>

<template>
    <FullScreen :title="account ? 'Edit Account' : 'Add Account'" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">Save</button>
        </template>

        <AccountCard :account="preview" />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <label class="block">
                <span class="section-label">Name</span>
                <input v-model="form.name" type="text" maxlength="255" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.name" class="field-error block">{{ errors.name }}</span>
            </label>

            <PillGroup v-model="form.type" :options="types" label="Type" segmented />

            <fieldset>
                <legend class="section-label mb-2">Card theme</legend>
                <div class="grid grid-cols-5 gap-2">
                    <button
                        v-for="(theme, key) in cardThemes"
                        :key="key"
                        type="button"
                        class="flex flex-col items-center gap-1.5 rounded-2xl py-2 text-[10px] font-semibold"
                        :class="form.card_theme === key ? 'bg-white ring-2 ring-ink' : ''"
                        :aria-pressed="form.card_theme === key"
                        @click="form.card_theme = key"
                    >
                        <span
                            class="h-9 w-9 rounded-xl border border-black/10"
                            :style="{ background: `linear-gradient(135deg, ${theme.sheen}, ${theme.base} 70%)` }"
                        />
                        <span class="text-center leading-tight">{{ theme.label }}</span>
                    </button>
                </div>
                <p v-if="errors.card_theme" class="field-error">{{ errors.card_theme }}</p>
            </fieldset>

            <fieldset>
                <legend class="section-label mb-2">Institution</legend>
                <div class="grid grid-cols-4 gap-2">
                    <button
                        v-for="(item, key) in institutions"
                        :key="key"
                        type="button"
                        class="flex flex-col items-center gap-1.5 rounded-2xl px-1 py-2.5 text-[10px] font-semibold"
                        :class="form.institution === key ? 'bg-white ring-2 ring-ink' : 'bg-white/60'"
                        :aria-pressed="form.institution === key"
                        @click="form.institution = key"
                    >
                        <InstitutionLogo :code="key" :size="36" />
                        <span class="text-center leading-tight">{{ item.label }}</span>
                    </button>
                </div>
                <p v-if="errors.institution" class="field-error">{{ errors.institution }}</p>
            </fieldset>

            <label v-if="form.type === 'credit'" class="block">
                <span class="section-label">Credit limit (RM)</span>
                <input v-model="form.credit_limit_rm" type="text" inputmode="decimal" class="field mt-2 bg-white tabular-nums shadow-card" />
                <span v-if="errors.credit_limit_sen" class="field-error block">{{ errors.credit_limit_sen }}</span>
            </label>

            <template v-if="!account">
                <label class="block">
                    <span class="section-label">Opening balance (RM)</span>
                    <input v-model="form.opening_rm" type="text" inputmode="decimal" class="field mt-2 bg-white tabular-nums shadow-card" />
                    <span class="mt-1.5 block text-xs text-slate-600">Use a minus sign for money owed.</span>
                    <span v-if="errors.opening_balance_sen" class="field-error block">{{ errors.opening_balance_sen }}</span>
                </label>
                <PillGroup v-if="accounts.length" v-model="form.funding_mode" :options="fundingModes" label="Where it comes from" wrap />
                <AccountPills
                    v-if="form.funding_mode === 'split_transfer'"
                    v-model="form.source_account_id"
                    :accounts="accounts"
                    label="Split from"
                    :error="errors.source_account_id"
                />
            </template>

            <label class="card flex items-center justify-between gap-4 p-4">
                <span>
                    <span class="block text-sm font-semibold">Count in available funds</span>
                    <span class="block text-xs text-slate-600">Turn off for savings and investments.</span>
                </span>
                <input v-model="form.count_in_available_funds" type="checkbox" role="switch" class="h-6 w-6 rounded-md border-slate-400 text-ink focus:ring-ink" />
            </label>
        </form>

        <template v-if="account">
            <form class="card space-y-3 p-4" novalidate @submit.prevent="adjust">
                <label class="block">
                    <span class="section-label">Balance adjust — actual balance (RM)</span>
                    <input v-model="adjustForm.balance_rm" type="text" inputmode="decimal" class="field mt-2 tabular-nums" />
                    <span v-if="adjustError" class="field-error block">{{ adjustError }}</span>
                </label>
                <p class="text-xs text-slate-600">
                    The difference is recorded in the ledger and counts toward this month’s income or spending.
                </p>
                <button type="submit" class="btn-secondary w-full" :disabled="adjustForm.processing">Record adjustment</button>
            </form>

            <p v-if="confirming" class="text-xs font-medium text-danger" role="alert">
                <template v-if="historyCount">This account has transactions. It will be archived: hidden from the app, history kept.</template>
                <template v-else>This permanently deletes the account.</template>
            </p>
            <button type="button" class="btn-danger w-full" :disabled="deleting" @click="remove">
                {{ confirming ? (historyCount ? 'Confirm archive' : 'Confirm delete') : 'Delete account' }}
            </button>
        </template>
    </FullScreen>
</template>
