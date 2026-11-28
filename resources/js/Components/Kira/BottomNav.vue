<script setup lang="ts">
import type { TabId } from '@/types/kira';
import {
    House,
    LayoutGrid,
    Plus,
    ReceiptText,
    CalendarClock,
} from 'lucide-vue-next';

defineProps<{ active: TabId }>();

const emit = defineEmits<{ select: [tab: TabId]; add: [] }>();

const left = [
    { id: 'home', label: 'Home', icon: House },
    { id: 'ledger', label: 'Ledger', icon: ReceiptText },
] as const;

const right = [
    { id: 'plans', label: 'Plans', icon: CalendarClock },
    { id: 'tools', label: 'Tools', icon: LayoutGrid },
] as const;
</script>

<template>
    <nav
        class="kira-bottom-nav pb-safe fixed inset-x-0 bottom-0 z-40 transform-gpu rounded-t-[28px] bg-ink"
        aria-label="Primary"
    >
        <div class="mx-auto grid h-[68px] max-w-lg grid-cols-5">
            <template v-for="(group, index) in [left, right]" :key="index">
                <button
                    v-for="item in group"
                    :key="item.id"
                    type="button"
                    :aria-current="active === item.id ? 'page' : undefined"
                    class="flex flex-col items-center justify-center gap-1 text-[11px] font-semibold"
                    :class="[
                        active === item.id ? 'text-white' : 'text-slate-400',
                        index === 0 ? '' : 'row-start-1',
                        item.id === 'plans' ? 'col-start-4' : '',
                        item.id === 'tools' ? 'col-start-5' : '',
                    ]"
                    @click="emit('select', item.id)"
                >
                    <component :is="item.icon" class="h-5 w-5" />
                    {{ item.label }}
                </button>
            </template>

            <!-- The canvas-coloured ring cuts the inverted notch into the bar. -->
            <div class="relative col-start-3 row-start-1">
                <button
                    type="button"
                    class="absolute -top-7 left-1/2 flex h-14 w-14 -translate-x-1/2 items-center justify-center rounded-full bg-ink text-white ring-[7px] ring-canvas transition active:scale-95"
                    aria-label="Quick actions"
                    @click="emit('add')"
                >
                    <Plus class="h-7 w-7" />
                </button>
            </div>
        </div>
    </nav>
</template>
