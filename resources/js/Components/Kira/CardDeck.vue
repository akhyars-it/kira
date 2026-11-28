<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, Category, MonthStats } from '@/types/kira';
import { GripVertical } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AccountCard from './AccountCard.vue';
import CardBack from './CardBack.vue';

const props = defineProps<{
    /** The cards of this stack, in saved order. */
    accounts: Account[];
    /** Every account, offered as a transfer destination. */
    allAccounts: Account[];
    categories: Category[];
    statsFor: (accountId: number) => MonthStats;
    frontId: number | null;
    reordering: boolean;
}>();

const emit = defineEmits<{
    select: [accountId: number];
    reorder: [ids: number[], revert: () => void];
}>();

const STRIP = 72;
const FULL = 196;
const BACK = 344;
const CYCLE_DISTANCE = 36;
const FLIP_DISTANCE = 40;

const order = ref<number[]>([]);
const resetOrder = () => (order.value = props.accounts.map((account) => account.id));

watch(() => props.accounts.map((account) => account.id).join(), resetOrder, { immediate: true });

const ordered = computed(() =>
    order.value
        .map((id) => props.accounts.find((account) => account.id === id))
        .filter((account): account is Account => Boolean(account)),
);

const frontIndex = computed(() =>
    Math.max(0, ordered.value.findIndex((account) => account.id === props.frontId)),
);

const flippedId = ref<number | null>(null);
const unflip = () => (flippedId.value = null);

useBackLayer(() => flippedId.value !== null, unflip);

watch(
    () => [props.frontId, props.reordering],
    () => {
        if (flippedId.value !== props.frontId || props.reordering) {
            unflip();
        }
    },
);

/** Bring the next (1) or previous (-1) card to the front. */
const cycle = (step: 1 | -1) => {
    const count = ordered.value.length;

    if (count > 1) {
        emit('select', ordered.value[(frontIndex.value + step + count) % count].id);
    }
};

const toggleFlip = () => {
    const front = ordered.value[frontIndex.value];

    if (front) {
        flippedId.value = flippedId.value === front.id ? null : front.id;
        emit('select', front.id);
    }
};

const drag = ref<{
    id: number;
    startY: number;
    startIndex: number;
    top: number;
    startOrder: string;
} | null>(null);

const layout = computed(() => {
    const count = ordered.value.length;

    return ordered.value.map((account, index) => {
        const dragged = drag.value?.id === account.id;
        // The front card sits at the bottom; the next one waits directly behind it.
        const slot = props.reordering
            ? index
            : count - 1 - ((index - frontIndex.value + count) % count);
        const front = !props.reordering && index === frontIndex.value;

        return {
            account,
            front,
            dragged,
            collapsed: slot < count - 1 && !dragged,
            top: dragged ? drag.value!.top : slot * STRIP,
            height: front && flippedId.value === account.id ? BACK : FULL,
            z: dragged ? 100 : slot + 1,
        };
    });
});

const height = computed(() =>
    layout.value.reduce((max, card) => Math.max(max, card.top + card.height), 0),
);

const moveTo = (id: number, index: number) => {
    const next = order.value.filter((value) => value !== id);
    next.splice(Math.max(0, Math.min(next.length, index)), 0, id);
    order.value = next;
};

const nudge = (id: number, delta: number) => {
    const before = order.value.join();
    moveTo(id, order.value.indexOf(id) + delta);

    if (before !== order.value.join()) {
        emit('reorder', order.value, resetOrder);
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
        emit('reorder', order.value, resetOrder);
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

let swipeStart: { x: number; y: number } | null = null;
let swiped = false;

const stopSwipe = () => {
    swipeStart = null;
    window.removeEventListener('pointerup', endSwipe);
    window.removeEventListener('pointercancel', stopSwipe);
};

const endSwipe = (event: PointerEvent) => {
    if (!swipeStart) {
        return;
    }

    const dx = event.clientX - swipeStart.x;
    const dy = event.clientY - swipeStart.y;
    stopSwipe();

    if (Math.abs(dy) > CYCLE_DISTANCE && Math.abs(dy) > Math.abs(dx)) {
        // A flipped card keeps its place while its form is in use.
        if (flippedId.value === null) {
            swiped = true;
            cycle(dy < 0 ? 1 : -1);
        }
    } else if (Math.abs(dx) > FLIP_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
        swiped = true;
        toggleFlip();
    }

    // Only the click that ends this gesture is ignored; later key presses are not.
    window.setTimeout(() => (swiped = false), 0);
};

const startSwipe = (event: PointerEvent) => {
    swiped = false;
    stopSwipe();

    // Dragging inside the form on the back must not turn the card over.
    const onControl = flippedId.value !== null
        && (event.target as Element).closest('input, button, [data-no-swipe]');

    if (props.reordering || onControl || event.button !== 0) {
        return;
    }

    swipeStart = { x: event.clientX, y: event.clientY };
    window.addEventListener('pointerup', endSwipe);
    window.addEventListener('pointercancel', stopSwipe);
};

const onTap = (id: number) => {
    if (swiped || props.reordering) {
        return;
    }

    if (ordered.value[frontIndex.value]?.id === id) {
        toggleFlip();
    } else {
        emit('select', id);
    }
};

// Swiping the stack cycles cards, so the page must not scroll with the same finger.
const touchClass = computed(() => {
    if (props.reordering) {
        return '';
    }

    return flippedId.value === null && ordered.value.length > 1 ? 'touch-none' : 'touch-pan-y';
});

const deck = ref<HTMLElement | null>(null);

// The back is taller than the front, so keep its save button clear of the bottom bar.
watch(flippedId, (id) => {
    if (id !== null) {
        window.setTimeout(
            () =>
                deck.value
                    ?.querySelector(`[data-card="${id}"]`)
                    ?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }),
            320,
        );
    }
});

const holdScroll = (event: TouchEvent) => {
    if (drag.value) {
        event.preventDefault();
    }
};

onMounted(() => deck.value?.addEventListener('touchmove', holdScroll, { passive: false }));

onBeforeUnmount(() => {
    stopSwipe();
    endDrag();
    deck.value?.removeEventListener('touchmove', holdScroll);
});
</script>

<template>
    <div
        ref="deck"
        class="relative select-none transition-[height] duration-300"
        :class="touchClass"
        :style="{ height: `${height}px` }"
        @pointerdown="startSwipe"
        @contextmenu.prevent
        @dragstart.prevent
    >
        <div
            v-for="card in layout"
            :key="card.account.id"
            :data-card="card.account.id"
            class="absolute inset-x-0 scroll-mb-28 scroll-mt-12 rounded-[24px] shadow-[0_-4px_18px_rgba(9,9,11,0.28)]"
            :class="[
                card.dragged ? 'scale-[1.03]' : 'transition-[top,height] duration-300 ease-out',
                card.front || reordering ? '' : 'cursor-pointer',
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
                    :role="reordering ? undefined : 'button'"
                    :tabindex="reordering ? undefined : 0"
                    :aria-label="reordering ? undefined : card.front ? `Flip ${card.account.name} for quick actions` : `Bring ${card.account.name} forward`"
                    @click="onTap(card.account.id)"
                    @keydown.enter.self="onTap(card.account.id)"
                    @keydown.space.self.prevent="onTap(card.account.id)"
                    @keydown.up.self.prevent="cycle(1)"
                    @keydown.down.self.prevent="cycle(-1)"
                    @keydown.left.self.prevent="toggleFlip"
                    @keydown.right.self.prevent="toggleFlip"
                >
                    <AccountCard
                        :account="card.account"
                        :stats="statsFor(card.account.id)"
                        :collapsed="card.collapsed"
                    >
                        <template #handle>
                            <button
                                v-if="reordering"
                                type="button"
                                class="-mr-2 flex h-10 w-10 shrink-0 cursor-grab touch-none items-center justify-center rounded-full bg-white/15 text-white"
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
                        :accounts="allAccounts"
                        :categories="categories"
                        @done="unflip"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
