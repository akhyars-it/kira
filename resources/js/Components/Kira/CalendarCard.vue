<script setup lang="ts">
import type { TransactionItem } from '@/types/kira';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';
import { dateLabel, formatRM, monthLabel, parseISO, shiftMonth, todayISO } from './format';
import { totalOf } from './analytics';

const props = defineProps<{
    month: string;
    /** Transactions that pass every filter except the month and the day. */
    transactions: TransactionItem[];
    selected: string | null;
}>();

const emit = defineEmits<{ month: [month: string]; select: [day: string | null] }>();

const weekdays = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
const today = todayISO();

const inMonth = computed(() =>
    props.transactions.filter((tx) => tx.transacted_on.startsWith(props.month)),
);

const activeDays = computed(() => new Set(inMonth.value.map((tx) => tx.transacted_on.slice(0, 10))));

const cells = computed(() => {
    const first = parseISO(`${props.month}-01`);
    const length = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const blanks = (first.getDay() + 6) % 7;

    return [
        ...Array<null>(blanks).fill(null),
        ...Array.from({ length }, (_, index) => `${props.month}-${String(index + 1).padStart(2, '0')}`),
    ];
});
</script>

<template>
    <section class="card p-4">
        <header class="flex items-center justify-between">
            <button type="button" class="squircle h-9 w-9" aria-label="Previous month" @click="emit('month', shiftMonth(month, -1))">
                <ChevronLeft class="h-4 w-4" />
            </button>
            <h2 class="text-sm font-bold">{{ monthLabel(month) }}</h2>
            <button type="button" class="squircle h-9 w-9" aria-label="Next month" @click="emit('month', shiftMonth(month, 1))">
                <ChevronRight class="h-4 w-4" />
            </button>
        </header>

        <div class="mt-3 flex justify-center gap-2 text-xs font-bold tabular-nums">
            <span class="rounded-full bg-tile px-3 py-1.5">Spent {{ formatRM(totalOf(inMonth, 'expense')) }}</span>
            <span class="rounded-full bg-emerald-100 px-3 py-1.5 text-emerald-800">In {{ formatRM(totalOf(inMonth, 'income')) }}</span>
        </div>

        <div class="mt-3 grid grid-cols-7 gap-y-1 text-center">
            <span v-for="day in weekdays" :key="day" class="py-1 text-[11px] font-bold text-slate-600">{{ day }}</span>
            <template v-for="(date, index) in cells" :key="date ?? `blank-${index}`">
                <span v-if="!date" />
                <button
                    v-else
                    type="button"
                    class="mx-auto flex h-10 w-10 flex-col items-center justify-center rounded-full text-sm font-semibold"
                    :class="[
                        selected === date ? 'bg-ink text-white ring-2 ring-ink ring-offset-2' : '',
                        date === today && selected !== date ? 'border border-ink' : '',
                    ]"
                    :aria-label="`${dateLabel(date)}${activeDays.has(date) ? ', has transactions' : ''}`"
                    :aria-pressed="selected === date"
                    @click="emit('select', selected === date ? null : date)"
                >
                    {{ Number(date.slice(8)) }}
                    <span class="h-1 w-1 rounded-full" :class="activeDays.has(date) ? (selected === date ? 'bg-white' : 'bg-ink') : ''" />
                </button>
            </template>
        </div>
    </section>
</template>
