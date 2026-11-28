<script setup lang="ts">
import { Plus, WalletCards } from 'lucide-vue-next';
import { formatRM } from './format';

defineProps<{
    totalSen: number;
    count: number;
    collapsed?: boolean;
}>();
</script>

<template>
    <article class="flex h-full min-h-[196px] w-full flex-col justify-between rounded-[24px] border border-white/10 bg-[#09090B] p-4 text-left text-white">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10">
                <WalletCards class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">Manage cards</p>
                <p class="text-xs text-slate-300">{{ count }} account{{ count === 1 ? '' : 's' }}</p>
            </div>
            <p v-if="collapsed" class="shrink-0 text-sm font-bold tabular-nums">{{ formatRM(totalSen) }}</p>
        </div>

        <div :class="collapsed ? 'invisible' : ''">
            <p class="text-xs text-slate-300">Total All Accounts</p>
            <p class="text-2xl font-bold tabular-nums tracking-tight">{{ formatRM(totalSen) }}</p>
        </div>

        <div class="flex flex-col items-center gap-1" :class="collapsed ? 'invisible' : ''">
            <span class="flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#09090B]">
                <Plus class="h-3.5 w-3.5" /> Manage cards
            </span>
            <span class="text-[11px] text-slate-300">Add, reorder &amp; customise your accounts</span>
        </div>
    </article>
</template>
