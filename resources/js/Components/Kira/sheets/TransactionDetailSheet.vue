<script setup lang="ts">
import type { TransactionItem } from '@/types/kira';
import { router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import BottomSheet from '../BottomSheet.vue';
import { paymentMethods, sourceLabels } from '../catalog';
import { dateLabel, signedAmount } from '../format';

const props = defineProps<{ transaction: TransactionItem }>();

const emit = defineEmits<{ close: []; edit: [] }>();

const confirming = ref(false);
const processing = ref(false);

const remove = () => {
    if (!confirming.value) {
        confirming.value = true;

        return;
    }

    processing.value = true;
    router.delete(`/transactions/${props.transaction.id}`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (processing.value = false),
    });
};
</script>

<template>
    <BottomSheet title="Transaction" @close="emit('close')">
        <p class="text-3xl font-extrabold tabular-nums">{{ signedAmount(transaction) }}</p>
        <p class="mt-1 break-words text-sm font-semibold">{{ transaction.merchant_or_note }}</p>

        <dl class="mt-4 divide-y divide-slate-100 rounded-2xl bg-canvas px-4 text-sm">
            <div
                v-for="row in [
                    { label: 'Type', value: transaction.iou_flow ? 'IOU transfer' : transaction.type === 'adjustment' ? 'Balance adjustment' : transaction.type },
                    { label: 'Date', value: dateLabel(transaction.transacted_on) },
                    { label: transaction.type === 'transfer' && !transaction.iou_flow ? 'From' : 'Account', value: transaction.account?.name },
                    { label: 'To', value: transaction.type === 'transfer' && !transaction.iou_flow ? (transaction.to_account?.name ?? 'Removed') : null },
                    { label: 'Category', value: transaction.category?.name },
                    { label: 'Paid by', value: paymentMethods[transaction.payment_method] },
                    { label: 'Source', value: sourceLabels[transaction.source] },
                ].filter((entry) => entry.value)"
                :key="row.label"
                class="flex justify-between gap-4 py-3"
            >
                <dt class="text-slate-600">{{ row.label }}</dt>
                <dd class="text-right font-semibold first-letter:uppercase">{{ row.value }}</dd>
            </div>
        </dl>

        <p class="mt-4 text-xs text-slate-600">
            <template v-if="transaction.iou_flow">
                Deleting reverses the balance. The IOU is kept: removing a repayment reopens it,
                and removing the original entry unlinks its account.
            </template>
            <template v-else-if="transaction.type === 'adjustment'">
                Deleting reverses this correction to the balance.
            </template>
            <template v-else>
                Deleting puts the money back on the account<template v-if="transaction.type === 'transfer'">s</template>.
            </template>
            <template v-if="transaction.recurring_commitment_id">
                The linked bill loses one paid instalment.
            </template>
            <template v-if="transaction.savings_goal_id">
                The amount comes off the savings goal.
            </template>
        </p>
        <button type="button" class="btn-secondary mt-3 w-full" :disabled="processing" @click="emit('edit')">
            <Pencil class="h-4 w-4" />
            Edit
        </button>
        <button type="button" class="btn-danger mt-3 w-full" :disabled="processing" @click="remove">
            <Trash2 class="h-4 w-4" />
            {{ confirming ? 'Tap again to confirm' : 'Delete & Reverse Balance' }}
        </button>
    </BottomSheet>
</template>
