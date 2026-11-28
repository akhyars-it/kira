<script setup lang="ts">
import type { Account, AccountGroup } from '@/types/kira';
import { GripVertical } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AccountCard from './AccountCard.vue';
import { saveAccountOrder } from './actions';
import { formatRM } from './format';

const props = defineProps<{
    group: AccountGroup;
    /** Every account; this stack shows the ones in its group. */
    accounts: Account[];
    totalSen: number;
    reordering: boolean;
}>();

const emit = defineEmits<{ edit: [accountId: number] }>();

const STRIP = 72;
const FULL = 196;

const members = computed(() => props.accounts.filter((a) => a.account_group === props.group));

const order = ref<number[]>([]);
const resetOrder = () => (order.value = members.value.map((a) => a.id));

watch(() => members.value.map((a) => a.id).join(), resetOrder, { immediate: true });

const ordered = computed(() =>
    order.value
        .map((id) => members.value.find((a) => a.id === id))
        .filter((a): a is Account => Boolean(a)),
);

const drag = ref<{
    id: number;
    startY: number;
    startIndex: number;
    top: number;
    startOrder: string;
} | null>(null);

const height = computed(() => Math.max(0, ordered.value.length - 1) * STRIP + FULL);

const persist = () => saveAccountOrder(props.group, order.value, props.accounts, resetOrder);

const moveTo = (id: number, index: number) => {
    const next = order.value.filter((value) => value !== id);
    next.splice(Math.max(0, Math.min(next.length, index)), 0, id);
    order.value = next;
};

const nudge = (id: number, delta: number) => {
    const before = order.value.join();
    moveTo(id, order.value.indexOf(id) + delta);

    if (before !== order.value.join()) {
        persist();
    }
};

const onDragMove = (event: PointerEvent) => {
    if (drag.value) {
        const distance = event.clientY - drag.value.startY;
        drag.value.top = drag.value.startIndex * STRIP + distance;
        moveTo(drag.value.id, drag.value.startIndex + Math.round(distance / STRIP));
    }
};

const endDrag = () => {
    window.removeEventListener('pointermove', onDragMove);
    window.removeEventListener('pointerup', endDrag);
    window.removeEventListener('pointercancel', endDrag);

    if (drag.value && drag.value.startOrder !== order.value.join()) {
        persist();
    }

    drag.value = null;
};

const startDrag = (id: number, clientY: number) => {
    const startIndex = order.value.indexOf(id);

    drag.value = { id, startY: clientY, startIndex, top: startIndex * STRIP, startOrder: order.value.join() };
    window.addEventListener('pointermove', onDragMove);
    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);
};

const stack = ref<HTMLElement | null>(null);

// Must be non-passive so the page stays still while a card is being dragged.
const holdScroll = (event: TouchEvent) => {
    if (drag.value) {
        event.preventDefault();
    }
};

onMounted(() => stack.value?.addEventListener('touchmove', holdScroll, { passive: false }));

onBeforeUnmount(() => {
    endDrag();
    stack.value?.removeEventListener('touchmove', holdScroll);
});
</script>

<template>
    <section class="space-y-3">
        <header>
            <h2 class="section-label">{{ group === 'spending' ? 'Spending' : 'Savings' }}</h2>
            <p class="text-lg font-extrabold tabular-nums">{{ formatRM(totalSen) }}</p>
            <span
                v-if="group === 'savings'"
                class="inline-block rounded-full bg-tile px-2.5 py-1 text-[11px] font-semibold text-slate-700"
            >
                Excluded from available
            </span>
        </header>

        <div ref="stack" class="relative select-none" :style="{ height: `${height}px` }">
            <div
                v-for="(account, index) in ordered"
                :key="account.id"
                class="absolute inset-x-0 h-[196px] rounded-[24px] shadow-[0_-4px_18px_rgba(9,9,11,0.28)]"
                :class="drag?.id === account.id ? 'scale-[1.03]' : 'transition-[top] duration-300'"
                :style="{
                    top: `${drag?.id === account.id ? drag.top : index * STRIP}px`,
                    zIndex: drag?.id === account.id ? 100 : index + 1,
                }"
            >
                <div
                    :role="reordering ? undefined : 'button'"
                    :tabindex="reordering ? undefined : 0"
                    :aria-label="reordering ? undefined : `Edit ${account.name}`"
                    class="h-full"
                    :class="reordering ? '' : 'cursor-pointer'"
                    @click="reordering || emit('edit', account.id)"
                    @keydown.enter.self="reordering || emit('edit', account.id)"
                >
                    <AccountCard :account="account" :collapsed="index < ordered.length - 1 && drag?.id !== account.id">
                        <template #handle>
                            <button
                                v-if="reordering"
                                type="button"
                                class="card-chip flex h-10 w-10 shrink-0 cursor-grab touch-none items-center justify-center rounded-xl"
                                :aria-label="`Reorder ${account.name}. Drag, or use the arrow keys.`"
                                @click.stop
                                @pointerdown.stop.prevent="startDrag(account.id, $event.clientY)"
                                @keydown.up.stop.prevent="nudge(account.id, -1)"
                                @keydown.down.stop.prevent="nudge(account.id, 1)"
                            >
                                <GripVertical class="h-5 w-5" />
                            </button>
                        </template>
                    </AccountCard>
                </div>
            </div>
        </div>
    </section>
</template>
