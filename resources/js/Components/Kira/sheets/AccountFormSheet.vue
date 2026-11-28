<script setup lang="ts">
import type { Account, AccountGroup, AccountType, CardTheme, Institution } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AccountCard from '../AccountCard.vue';
import AccountPills from '../AccountPills.vue';
import { cardStyle, cardThemes, groupInstitutions, institutionOf, institutions } from '../catalog';
import { optionalSen, parseSen, senToInput } from '../format';
import FullScreen from '../FullScreen.vue';
import InstitutionLogo from '../InstitutionLogo.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{
    account: Account | null;
    accounts: Account[];
    initialGroup?: AccountGroup;
}>();

const emit = defineEmits<{ close: [] }>();

const existing = props.account;

const groups: Array<{ value: AccountGroup; label: string }> = [
    { value: 'spending', label: 'Spending' },
    { value: 'savings', label: 'Savings' },
];

// Cash is no longer offered; an existing cash account keeps its type until one is picked.
const types: Array<{ value: AccountType; label: string }> = [
    { value: 'bank', label: 'Bank' },
    { value: 'ewallet', label: 'E-Wallet' },
    { value: 'credit', label: 'Credit Card / PayLater' },
];

const fundingModes = [
    { value: 'new_money' as const, label: 'New money' },
    { value: 'split_transfer' as const, label: 'Split from another account' },
];

const startingGroup: AccountGroup = existing?.account_group ?? props.initialGroup ?? 'spending';

const form = useForm({
    account_group: startingGroup,
    name: existing?.name ?? '',
    type: (existing?.type ?? 'bank') as AccountType,
    institution: (existing
        ? institutionOf(existing)
        : startingGroup === 'savings'
          ? 'asb'
          : 'mae') as Institution,
    card_theme: (existing?.card_theme ?? 'obsidian') as CardTheme,
    credit_limit_rm: senToInput(existing?.credit_limit_sen ?? null),
    opening_rm: '0.00',
    funding_mode: 'new_money' as 'new_money' | 'split_transfer',
    source_account_id: props.accounts[0]?.id ?? null,
    count_in_available_funds:
        startingGroup === 'spending' && (existing?.count_in_available_funds ?? true),
});

watch(
    () => form.account_group,
    (group) => {
        // Savings products are all held as bank-style accounts.
        form.type = 'bank';
        form.count_in_available_funds = group === 'spending';

        if (!groupInstitutions[group].includes(form.institution)) {
            form.institution = groupInstitutions[group][0];
        }
    },
);

const institutionChoices = computed(() =>
    groupInstitutions[form.account_group].map((key) => ({
        key,
        label:
            key === 'other' && form.account_group === 'savings'
                ? 'Other Savings'
                : institutions[key].label,
    })),
);

const preview = computed(() => ({
    name: form.name,
    type: form.type,
    institution: form.institution,
    card_theme: form.card_theme,
    balance_sen: existing?.balance_sen ?? parseSen(form.opening_rm) ?? 0,
    credit_limit_sen: parseSen(form.credit_limit_rm),
    count_in_available_funds: form.count_in_available_funds,
    account_group: form.account_group,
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

        <PillGroup v-model="form.account_group" :options="groups" segmented />

        <AccountCard :account="preview" />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <label class="block">
                <span class="section-label">Name</span>
                <input v-model="form.name" type="text" maxlength="255" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.name" class="field-error block">{{ errors.name }}</span>
            </label>

            <PillGroup v-if="form.account_group === 'spending'" v-model="form.type" :options="types" label="Type" wrap />

            <fieldset class="min-w-0">
                <legend class="section-label mb-2">Card design</legend>
                <div class="no-scrollbar -mx-4 flex gap-3 overflow-x-auto px-4 py-1">
                    <button
                        v-for="(theme, key) in cardThemes"
                        :key="key"
                        type="button"
                        class="w-28 shrink-0 text-left"
                        :aria-pressed="form.card_theme === key"
                        @click="form.card_theme = key"
                    >
                        <span
                            class="flex h-[68px] w-full items-end justify-end rounded-2xl border border-black/10 p-2"
                            :class="form.card_theme === key ? 'ring-2 ring-ink ring-offset-2 ring-offset-canvas' : ''"
                            :style="cardStyle(key)"
                        >
                            <Check v-if="form.card_theme === key" class="h-4 w-4" />
                        </span>
                        <span class="mt-1.5 block text-[11px] font-semibold leading-tight">{{ theme.label }}</span>
                    </button>
                </div>
                <p v-if="errors.card_theme" class="field-error">{{ errors.card_theme }}</p>
            </fieldset>

            <fieldset>
                <legend class="section-label mb-2">Institution</legend>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="item in institutionChoices"
                        :key="item.key"
                        type="button"
                        class="pill min-h-[44px] pl-2"
                        :class="form.institution === item.key ? 'bg-ink text-white' : ''"
                        :aria-pressed="form.institution === item.key"
                        @click="form.institution = item.key"
                    >
                        <InstitutionLogo :code="item.key" :size="28" />
                        {{ item.label }}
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

            <label v-if="form.account_group === 'spending'" class="card flex items-center justify-between gap-4 p-4">
                <span>
                    <span class="block text-sm font-semibold">Count in available funds</span>
                    <span class="block text-xs text-slate-600">Turn off to leave this account out of the total.</span>
                </span>
                <input v-model="form.count_in_available_funds" type="checkbox" role="switch" class="h-6 w-6 rounded-md border-slate-400 text-ink focus:ring-ink" />
            </label>
            <p v-else class="card p-4 text-sm font-semibold">
                Tracked under Savings. Excluded from Available Funds.
            </p>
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
