<script setup lang="ts">
import type { Account, Iou } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountPills from '../AccountPills.vue';
import AmountInput from '../AmountInput.vue';
import DatePills from '../DatePills.vue';
import { parseSen, todayISO } from '../format';
import FullScreen from '../FullScreen.vue';
import PillGroup from '../PillGroup.vue';

const props = defineProps<{
    accounts: Account[];
    /** Carried over from a transaction that turned out to be a loan. */
    prefill?: { amount_rm: string; account_id: number | null; note: string };
}>();

const emit = defineEmits<{ close: [] }>();

const directions: Array<{ value: Iou['direction']; label: string }> = [
    { value: 'owed_to_me', label: 'Someone owes me' },
    { value: 'i_owe', label: 'I owe someone' },
];

const form = useForm({
    direction: 'owed_to_me' as Iou['direction'],
    person_name: '',
    amount_rm: props.prefill?.amount_rm ?? '',
    note: props.prefill?.note ?? '',
    account_id: props.prefill?.account_id ?? null,
    occurred_on: todayISO(),
    due_on: '',
});

const errors = computed(() => form.errors as Record<string, string>);

const helper = computed(() => {
    const name = props.accounts.find((a) => a.id === form.account_id)?.name;

    if (!name) {
        return 'No account balance will change.';
    }

    return form.direction === 'owed_to_me'
        ? `Leaves ${name} now and comes back when repaid. Not spending, since you get it back.`
        : `Adds to ${name} now and leaves when repaid.`;
});

const submit = () => {
    if (form.processing) {
        return;
    }

    form.transform(({ amount_rm, ...data }) => ({
        ...data,
        amount_sen: parseSen(amount_rm),
        note: data.note || null,
        due_on: data.due_on || null,
    })).post('/ious', { preserveScroll: true, onSuccess: () => emit('close') });
};
</script>

<template>
    <FullScreen title="Who Owes Who" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">Save</button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <PillGroup v-model="form.direction" :options="directions" segmented />

            <AmountInput v-model="form.amount_rm" :error="errors.amount_sen" />

            <label class="block">
                <span class="section-label">Person</span>
                <input v-model="form.person_name" type="text" maxlength="255" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.person_name" class="field-error block">{{ errors.person_name }}</span>
            </label>

            <label class="block">
                <span class="section-label">Note</span>
                <input v-model="form.note" type="text" maxlength="255" placeholder="Optional" class="field mt-2 bg-white shadow-card" />
            </label>

            <div class="space-y-2">
                <AccountPills
                    v-model="form.account_id"
                    :accounts="accounts"
                    :label="form.direction === 'owed_to_me' ? 'Paid from' : 'Received into'"
                    none-label="No account"
                    :error="errors.account_id"
                />
                <p class="text-xs text-slate-600" role="status">{{ helper }}</p>
            </div>

            <DatePills v-model="form.occurred_on" :error="errors.occurred_on" />

            <label class="block">
                <span class="section-label">Due date (optional)</span>
                <input v-model="form.due_on" type="date" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.due_on" class="field-error block">{{ errors.due_on }}</span>
            </label>
            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>
    </FullScreen>
</template>
