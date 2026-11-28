<script setup lang="ts">
import type { Account, SavingsGoal } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AccountPills from '../AccountPills.vue';
import AmountInput from '../AmountInput.vue';
import BottomSheet from '../BottomSheet.vue';
import { dateLabel, formatRM, parseSen } from '../format';

const props = defineProps<{ goal: SavingsGoal; accounts: Account[] }>();

const emit = defineEmits<{ close: [] }>();

const form = useForm({
    amount_rm: '',
    move: false,
    from_account_id: props.accounts[0]?.id ?? null,
    to_account_id: props.accounts.find((a) => !a.count_in_available_funds)?.id ?? props.accounts[1]?.id ?? null,
});

const destinations = computed(() => props.accounts.filter((a) => a.id !== form.from_account_id));

const errors = computed(() => form.errors as Record<string, string>);

const submit = () =>
    form
        .transform((data) => ({
            amount_sen: parseSen(data.amount_rm),
            from_account_id: data.move ? data.from_account_id : null,
            to_account_id: data.move && data.to_account_id !== data.from_account_id ? data.to_account_id : null,
        }))
        .post(`/goals/${props.goal.id}/contribute`, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });

const confirming = ref(false);

const remove = () => {
    if (!confirming.value) {
        confirming.value = true;

        return;
    }

    router.delete(`/goals/${props.goal.id}`, { preserveScroll: true, onSuccess: () => emit('close') });
};
</script>

<template>
    <BottomSheet :title="goal.title" @close="emit('close')">
        <p class="text-3xl font-extrabold tabular-nums">{{ formatRM(goal.saved_sen) }}</p>
        <p class="text-sm text-slate-600">
            of {{ formatRM(goal.target_sen) }}
            <template v-if="goal.deadline"> · by {{ dateLabel(goal.deadline) }}</template>
            <template v-if="goal.monthly_target_sen"> · {{ formatRM(goal.monthly_target_sen) }} a month</template>
        </p>

        <form class="mt-4 space-y-4" novalidate @submit.prevent="submit">
            <AmountInput v-model="form.amount_rm" label="Add to savings" :error="errors.amount_sen" />
            <label v-if="accounts.length > 1" class="flex items-center justify-between gap-4 rounded-2xl bg-canvas p-4">
                <span>
                    <span class="block text-sm font-semibold">Move money between accounts</span>
                    <span class="block text-xs text-slate-600">Records a transfer in the ledger.</span>
                </span>
                <input v-model="form.move" type="checkbox" role="switch" class="h-6 w-6 rounded-md border-slate-400 text-ink focus:ring-ink" />
            </label>
            <template v-if="form.move">
                <AccountPills v-model="form.from_account_id" :accounts="accounts" label="From" :error="errors.from_account_id" />
                <AccountPills v-model="form.to_account_id" :accounts="destinations" label="Into" :error="errors.to_account_id" />
            </template>
            <button type="submit" class="btn-primary w-full" :disabled="form.processing">Add to goal</button>
        </form>

        <button type="button" class="btn-danger mt-3 w-full" @click="remove">
            {{ confirming ? 'Tap again to delete' : 'Delete goal' }}
        </button>
    </BottomSheet>
</template>
