<script setup lang="ts">
import type { Account, Iou } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountPills from '../AccountPills.vue';
import BottomSheet from '../BottomSheet.vue';
import { formatRM } from '../format';

const props = defineProps<{ iou: Iou; accounts: Account[] }>();

const emit = defineEmits<{ close: [] }>();

// Default to where the money came from, if it did move and that account still exists.
const original = props.iou.transactions_count
    ? (props.accounts.find((a) => a.id === props.iou.account_id)?.id ?? null)
    : null;

const form = useForm({ account_id: original });

const helper = computed(() => {
    const name = props.accounts.find((a) => a.id === form.account_id)?.name;

    if (!name) {
        return 'Marks it settled without changing any balance.';
    }

    return props.iou.direction === 'owed_to_me'
        ? `Adds to ${name} now. Not income, since it was already yours.`
        : `Leaves ${name} now. Not spending, since you borrowed it.`;
});

const error = computed(() => Object.values(form.errors)[0]);

const submit = () =>
    form.patch(`/ious/${props.iou.id}/settle`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
</script>

<template>
    <BottomSheet title="Mark Settled" @close="emit('close')">
        <p class="text-3xl font-extrabold tabular-nums">{{ formatRM(iou.amount_sen) }}</p>
        <p class="mt-1 text-sm text-slate-600">
            {{ iou.direction === 'owed_to_me' ? `${iou.person_name} repaid you` : `You repaid ${iou.person_name}` }}
        </p>

        <form class="mt-4 space-y-3" novalidate @submit.prevent="submit">
            <AccountPills
                v-model="form.account_id"
                :accounts="accounts"
                :label="iou.direction === 'owed_to_me' ? 'Received into' : 'Paid from'"
                none-label="No account"
            />
            <p class="text-xs text-slate-600" role="status">{{ helper }}</p>
            <p v-if="error" class="field-error" role="alert">{{ error }}</p>
            <button type="submit" class="btn-primary w-full" :disabled="form.processing">
                {{ form.processing ? 'Saving…' : 'Confirm settled' }}
            </button>
        </form>
    </BottomSheet>
</template>
