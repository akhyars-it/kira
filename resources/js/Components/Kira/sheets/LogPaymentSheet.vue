<script setup lang="ts">
import type { Commitment } from '@/types/kira';
import { computed } from 'vue';
import { payCommitment, payingCommitmentId } from '../actions';
import BottomSheet from '../BottomSheet.vue';
import { formatRM } from '../format';

const props = defineProps<{ commitments: Commitment[] }>();

const emit = defineEmits<{ close: []; add: [] }>();

const active = computed(() =>
    props.commitments.filter((item) => item.status === 'active'),
);
</script>

<template>
    <BottomSheet title="Log Bill / BNPL" @close="emit('close')">
        <p v-if="!active.length" class="py-4 text-center text-sm text-slate-600">
            No active bills or BNPL plans.
        </p>
        <ul v-else class="divide-y divide-slate-100">
            <li v-for="item in active" :key="item.id" class="flex items-center gap-3 py-3">
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ item.title }}</p>
                    <p class="text-xs tabular-nums text-slate-600">
                        {{ formatRM(item.amount_sen) }} · Due day {{ item.due_day }}
                        <template v-if="item.total_installments">
                            · {{ item.paid_installments }}/{{ item.total_installments }}
                        </template>
                    </p>
                </div>
                <button
                    type="button"
                    class="btn-primary min-h-[40px] px-4 text-xs"
                    :disabled="payingCommitmentId !== null"
                    @click="payCommitment(item)"
                >
                    {{ payingCommitmentId === item.id ? 'Saving…' : item.auto_record ? 'Log' : 'Tick' }}
                </button>
            </li>
        </ul>
        <button type="button" class="btn-secondary mt-3 w-full" @click="emit('add')">
            New bill or BNPL
        </button>
    </BottomSheet>
</template>
