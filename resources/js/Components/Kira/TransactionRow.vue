<script setup lang="ts">
import type { TransactionItem } from '@/types/kira';
import { ArrowLeftRight, HandCoins, SlidersHorizontal } from 'lucide-vue-next';
import { sourceLabels } from './catalog';
import CategoryIcon from './CategoryIcon.vue';
import { shortDate, signedAmount } from './format';

defineProps<{
    transaction: TransactionItem;
    showDate?: boolean;
    /** Makes the account stand out in a feed that mixes accounts. */
    accountBadge?: boolean;
}>();
</script>

<template>
    <button type="button" class="flex w-full items-center gap-3 py-3 text-left">
        <CategoryIcon
            v-if="transaction.category && transaction.type !== 'transfer'"
            :icon="transaction.category.icon"
            :name="transaction.category.name"
        />
        <span v-else class="squircle bg-[#F4F4F5]">
            <HandCoins v-if="transaction.iou_flow" class="h-5 w-5" />
            <ArrowLeftRight v-else-if="transaction.type === 'transfer'" class="h-5 w-5" />
            <SlidersHorizontal v-else class="h-5 w-5" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold">{{ transaction.merchant_or_note }}</span>
            <span class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-600">
                <span class="truncate">
                    <template v-if="showDate">{{ shortDate(transaction.transacted_on) }} · </template>
                    <span :class="accountBadge ? 'rounded-md bg-[#09090B] px-1.5 py-0.5 text-[10px] font-semibold text-white' : ''">
                        {{ transaction.account?.name }}
                    </span>
                    <template v-if="transaction.iou_flow"> · IOU</template>
                    <template v-else-if="transaction.type === 'transfer'">
                        → {{ transaction.to_account?.name ?? 'Removed' }}
                    </template>
                </span>
                <span class="shrink-0 rounded-md bg-tile px-1.5 py-0.5 text-[10px] font-semibold text-slate-700">
                    {{ sourceLabels[transaction.source] }}
                </span>
            </span>
        </span>
        <span
            class="shrink-0 text-sm font-bold tabular-nums"
            :class="transaction.type === 'income' ? 'text-emerald-700' : 'text-ink'"
        >
            {{ signedAmount(transaction) }}
        </span>
    </button>
</template>
