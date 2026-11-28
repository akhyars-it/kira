<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, Category, MonthStats } from '@/types/kira';
import { router } from '@inertiajs/vue3';
import { GripVertical } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AccountCard from './AccountCard.vue';
import CardBack from './CardBack.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    statsFor: (accountId: number) => MonthStats;
    activeId: number | null;
}>();

const emit = defineEmits<{ select: [accountId: number] }>();

const STRIP = 72;
const FULL = 196;
const BACK = 344;
const GAP = 10;
const LONG_PRESS_MS = 450;

const order = ref<number[]>([]);

watch(
    () => props.accounts.map((account) => account.id).join(),
    () => (order.value = props.accounts.map((account) => account.id)),
    { immediate: true },
);

const ordered = computed(() =>
    order.value
        .map((id) => props.accounts.find((account) => account.id === id))
        .filter((account): account is Account => Boolean(account)),
);

const flippedId = ref<number | null>(null);
const unflip = () => (flippedId.value = null);

useBackLayer(() => flippedId.value !== null, unflip);

watch(
    () => props.activeId,
    (id) => {
        if (flippedId.value !== id) {
            unflip();
        }
    },
);

const drag = ref<{
    id: number;
    startY: number;
    startIndex: number;
    startTop: number;
    top: number;
    startOrder: string;
} | null>(null);

const layout = computed(() => {
    const activeIndex = ordered.value.findIndex((a) => a.id === props.activeId);
    const activeHeight = flippedId.value === props.activeId ? BACK : FULL;

    return ordered.value.map((account, index) => {
        // While dragging, every card closes up so positions map directly to slots.
        const spread = !drag.value && activeIndex >= 0 && index > activeIndex;
        const active = !drag.value && index === activeIndex;
        const dragged = drag.value?.id === account.id;

        return {
            account,
            active,
            dragged,
            collapsed: !active && index < ordered.value.length - 1 && !dragged,
            top: dragged ? drag.value!.top : index * STRIP + (spread ? activeHeight - STRIP + GAP : 0),
            height: active ? activeHeight : FULL,
            z: dragged ? 100 : index + 1,
        };
    });
});

const height = computed(() =>
    layout.value.reduce((max, card) => Math.max(max, card.top + card.height), 0),
);

const persist = () => {
    router.post(
        '/accounts/reorder',
        { ids: order.value },
        {
            preserveScroll: true,
            onError: () => (order.value = props.accounts.map((a) => a.id)),
        },
    );
};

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

let pressTimer: number | undefined;
let pressOrigin = { x: 0, y: 0 };
let suppressClick = false;

const cancelPress = () => window.clearTimeout(pressTimer);

const onMove = (event: PointerEvent) => {
    if (!drag.value) {
        return;
    }

    const distance = event.clientY - drag.value.startY;
    drag.value.top = drag.value.startTop + distance;
    // Slots follow the distance travelled: the gap under the open card must not count.
    moveTo(drag.value.id, drag.value.startIndex + Math.round(distance / STRIP));
};

const endDrag = () => {
    window.removeEventListener('pointermove', onMove);
    window.removeEventListener('pointerup', endDrag);
    window.removeEventListener('pointercancel', endDrag);

    if (drag.value && drag.value.startOrder !== order.value.join()) {
        persist();
    }

    drag.value = null;
    // The click that follows a drag must not flip the card.
    window.setTimeout(() => (suppressClick = false), 0);
};

const startDrag = (id: number, clientY: number) => {
    const card = layout.value.find((item) => item.account.id === id);

    if (!card) {
        return;
    }

    unflip();
    suppressClick = true;
    drag.value = {
        id,
        startY: clientY,
        startIndex: order.value.indexOf(id),
        startTop: card.top,
        top: card.top,
        startOrder: order.value.join(),
    };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);
};

const onPressStart = (id: number, event: PointerEvent) => {
    if (flippedId.value === id || event.button !== 0) {
        return;
    }

    pressOrigin = { x: event.clientX, y: event.clientY };
    cancelPress();
    pressTimer = window.setTimeout(() => startDrag(id, pressOrigin.y), LONG_PRESS_MS);
};

const onPressMove = (event: PointerEvent) => {
    // Moving before the long press fires means the user is scrolling.
    if (Math.hypot(event.clientX - pressOrigin.x, event.clientY - pressOrigin.y) > 8) {
        cancelPress();
    }
};

const onTap = (id: number) => {
    if (suppressClick) {
        return;
    }

    if (props.activeId === id) {
        flippedId.value = id;
    } else {
        emit('select', id);
    }
};

const deck = ref<HTMLElement | null>(null);

// Must be non-passive so the page stays still while a card is being dragged.
const holdScroll = (event: TouchEvent) => {
    if (drag.value) {
        event.preventDefault();
    }
};

onMounted(() => deck.value?.addEventListener('touchmove', holdScroll, { passive: false }));

onBeforeUnmount(() => {
    cancelPress();
    endDrag();
    deck.value?.removeEventListener('touchmove', holdScroll);
});
</script>

<template>
    <div
        ref="deck"
        class="relative select-none transition-[height] duration-300"
        :style="{ height: `${height}px` }"
        @contextmenu.prevent
    >
        <div
            v-for="card in layout"
            :key="card.account.id"
            class="absolute inset-x-0 rounded-[24px] shadow-[0_-4px_18px_rgba(9,9,11,0.28)]"
            :class="[
                card.dragged ? 'scale-[1.03]' : 'transition-[top,height] duration-300',
                card.active ? '' : 'cursor-pointer',
            ]"
            :style="{ top: `${card.top}px`, height: `${card.height}px`, zIndex: card.z, perspective: '1200px' }"
        >
            <div
                class="relative h-full w-full transition-transform duration-500 [transform-style:preserve-3d]"
                :style="{ transform: flippedId === card.account.id ? 'rotateY(180deg)' : 'rotateY(0deg)' }"
            >
                <div
                    class="backface-hidden absolute inset-0"
                    :class="flippedId === card.account.id ? 'pointer-events-none' : ''"
                    v-bind="{ inert: flippedId === card.account.id ? true : undefined }"
                    role="button"
                    tabindex="0"
                    :aria-label="card.active ? `Flip ${card.account.name} for quick actions` : `Select ${card.account.name}`"
                    @click="onTap(card.account.id)"
                    @keydown.enter.self="onTap(card.account.id)"
                    @keydown.space.self.prevent="onTap(card.account.id)"
                    @pointerdown="onPressStart(card.account.id, $event)"
                    @pointermove="onPressMove"
                    @pointerup="cancelPress"
                    @pointercancel="cancelPress"
                    @pointerleave="cancelPress"
                >
                    <AccountCard
                        :account="card.account"
                        :stats="statsFor(card.account.id)"
                        :collapsed="card.collapsed"
                    >
                        <template #handle>
                            <button
                                type="button"
                                class="-mr-2 flex h-10 w-8 shrink-0 cursor-grab touch-none items-center justify-center text-slate-300"
                                :aria-label="`Reorder ${card.account.name}. Drag, or use the arrow keys.`"
                                @click.stop
                                @pointerdown.stop.prevent="startDrag(card.account.id, $event.clientY)"
                                @keydown.up.stop.prevent="nudge(card.account.id, -1)"
                                @keydown.down.stop.prevent="nudge(card.account.id, 1)"
                            >
                                <GripVertical class="h-5 w-5" />
                            </button>
                        </template>
                    </AccountCard>
                </div>
                <div class="backface-hidden absolute inset-0 [transform:rotateY(180deg)]">
                    <CardBack
                        v-if="flippedId === card.account.id"
                        :account="card.account"
                        :accounts="accounts"
                        :categories="categories"
                        @done="unflip"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
