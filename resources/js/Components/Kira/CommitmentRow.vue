<script setup lang="ts">
import type { Commitment } from '@/types/kira';
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';
import { payCommitment, payingCommitmentId } from './actions';
import { billingCycles, commitmentKinds } from './catalog';
import { formatRM } from './format';
import InstitutionLogo from './InstitutionLogo.vue';
import ProgressBar from './ProgressBar.vue';

const props = defineProps<{ commitment: Commitment; currentMonth: string }>();

const emit = defineEmits<{ edit: [] }>();

const kind = computed(() => commitmentKinds[props.commitment.kind]);

const paidThisMonth = computed(() =>
    Boolean(props.commitment.last_paid_date?.startsWith(props.currentMonth)),
);

const detail = computed(() => {
    const item = props.commitment;
    const parts = [kind.value.label, `Due ${item.due_day}`];

    if (item.billing_cycle !== 'monthly') {
        parts.push(billingCycles[item.billing_cycle].label);
    }

    if (item.status !== 'active') {
        parts.push(item.status === 'paused' ? 'Paused' : 'Completed');
    } else if (paidThisMonth.value) {
        parts.push('Paid this month');
    }

    return parts.join(' · ');
});
</script>

<template>
    <article class="py-3">
        <div class="flex items-center gap-3">
            <button type="button" class="flex min-w-0 flex-1 items-center gap-3 text-left" :aria-label="`Edit ${commitment.title}`" @click="emit('edit')">
                <InstitutionLogo v-if="commitment.provider && commitment.provider !== 'Other'" :code="commitment.provider" :size="40" />
                <span v-else class="squircle"><component :is="kind.icon" class="h-5 w-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{ commitment.title }}</span>
                    <span class="block truncate text-xs text-slate-600">{{ detail }}</span>
                </span>
                <span class="shrink-0 text-sm font-bold tabular-nums">{{ formatRM(commitment.amount_sen) }}</span>
            </button>
            <button
                v-if="commitment.status === 'active'"
                type="button"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 disabled:opacity-40"
                :class="paidThisMonth ? 'border-ink bg-ink text-white' : 'border-slate-300 text-slate-600'"
                :aria-label="`${commitment.auto_record ? 'Log payment for' : 'Mark paid:'} ${commitment.title}`"
                :disabled="payingCommitmentId !== null"
                @click="payCommitment(commitment)"
            >
                <Check class="h-4 w-4" />
            </button>
        </div>
        <div v-if="commitment.total_installments" class="mt-2 space-y-1 pl-[52px]">
            <ProgressBar :value="commitment.paid_installments" :max="commitment.total_installments" :label="`${commitment.title} instalments paid`" />
            <p class="flex justify-between text-xs tabular-nums text-slate-600">
                <span>{{ commitment.paid_installments }} of {{ commitment.total_installments }} paid</span>
                <span v-if="commitment.remaining_balance_sen !== null">
                    {{ formatRM(Math.max(0, commitment.remaining_balance_sen)) }} left
                </span>
            </p>
        </div>
        <p v-else-if="commitment.credit_limit_sen !== null" class="mt-1 pl-[52px] text-xs tabular-nums text-slate-600">
            Limit {{ formatRM(commitment.credit_limit_sen) }}
        </p>
    </article>
</template>
