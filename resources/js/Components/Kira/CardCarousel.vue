<script setup lang="ts">
import type { Account, MonthStats } from '@/types/kira';
import { WalletCards } from 'lucide-vue-next';
import { nextTick, onMounted, ref } from 'vue';
import AccountCard from './AccountCard.vue';

const props = defineProps<{
    accounts: Account[];
    statsFor: (accountId: number) => MonthStats;
    activeId: number | null;
}>();

const emit = defineEmits<{ select: [accountId: number]; manage: [] }>();

const track = ref<HTMLElement | null>(null);

const onScroll = () => {
    const element = track.value;

    if (!element) {
        return;
    }

    const centre = element.scrollLeft + element.clientWidth / 2;
    let closest: { id: number; distance: number } | null = null;

    for (const slide of element.querySelectorAll<HTMLElement>('[data-id]')) {
        const distance = Math.abs(slide.offsetLeft + slide.offsetWidth / 2 - centre);

        if (!closest || distance < closest.distance) {
            closest = { id: Number(slide.dataset.id), distance };
        }
    }

    // The trailing "Manage cards" slide keeps the previous account selected.
    if (closest && closest.id > 0) {
        emit('select', closest.id);
    }
};

const centre = (behavior: ScrollBehavior) => {
    const element = track.value;
    const slide = element?.querySelector<HTMLElement>(`[data-id="${props.activeId}"]`);

    if (element && slide) {
        element.scrollTo({
            left: slide.offsetLeft - (element.clientWidth - slide.offsetWidth) / 2,
            behavior,
        });
    }
};

const choose = (accountId: number) => {
    emit('select', accountId);
    nextTick(() => centre('smooth'));
};

onMounted(() => centre('instant'));
</script>

<template>
    <div
        ref="track"
        class="no-scrollbar relative -mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-[7.5%]"
        @scroll.passive="onScroll"
    >
        <button
            v-for="account in accounts"
            :key="account.id"
            type="button"
            class="w-full shrink-0 snap-center"
            :data-id="account.id"
            :aria-pressed="activeId === account.id"
            @click="choose(account.id)"
        >
            <AccountCard :account="account" :stats="statsFor(account.id)" />
        </button>
        <button
            type="button"
            class="card flex min-h-[196px] w-full shrink-0 snap-center flex-col items-center justify-center gap-3"
            data-id="0"
            @click="emit('manage')"
        >
            <span class="squircle"><WalletCards class="h-5 w-5" /></span>
            <span class="text-sm font-bold">Manage cards</span>
            <span class="text-xs text-slate-600">Add, edit or reconcile accounts</span>
        </button>
    </div>
</template>
