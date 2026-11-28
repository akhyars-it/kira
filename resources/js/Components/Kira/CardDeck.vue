<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, Category, MonthStats } from '@/types/kira';
import { RotateCw } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AccountCard from './AccountCard.vue';
import CardBack from './CardBack.vue';
import ManageCard from './ManageCard.vue';
import { MANAGE_CARD_ID } from './selection';

const props = defineProps<{
    /** The cards that can be swiped through; the Manage cards card follows them. */
    accounts: Account[];
    /** Every account, offered as a transfer destination. */
    allAccounts: Account[];
    categories: Category[];
    statsFor: (accountId: number) => MonthStats;
    totalAllSen: number;
    frontId: number | null;
}>();

const emit = defineEmits<{ select: [id: number]; manage: [] }>();

/** Where each card sits by its distance behind the front: shifted right and shrunk. */
const FAN = [
    { x: 0, scale: 1, z: 30 },
    { x: 18, scale: 0.95, z: 20 },
    { x: 34, scale: 0.9, z: 10 },
    { x: 48, scale: 0.85, z: 0 },
];
const COMMIT_DISTANCE = 48;
const LOCK_DISTANCE = 8;
/** Finger travel over which the next card finishes moving up. */
const PROMOTE_DISTANCE = 150;

const ids = computed(() => [...props.accounts.map((a) => a.id), MANAGE_CARD_ID]);

const frontIndex = computed(() => Math.max(0, ids.value.indexOf(props.frontId ?? -1)));

const flippedId = ref<number | null>(null);
const unflip = () => (flippedId.value = null);

useBackLayer(() => flippedId.value !== null, unflip);

watch(
    () => props.frontId,
    (id) => {
        if (flippedId.value !== id) {
            unflip();
        }
    },
);

const idAt = (step: number) => {
    const count = ids.value.length;

    return ids.value[(frontIndex.value + step + count) % count];
};

/** Bring the next (1) or previous (-1) card to the front, wrapping around. */
const cycle = (step: 1 | -1) => {
    if (ids.value.length > 1) {
        emit('select', idAt(step));
    }
};

const deck = ref<HTMLElement | null>(null);
const cardWidth = ref(300);
const measure = () => (cardWidth.value = (deck.value?.clientWidth ?? 345) * 0.87);

/** Horizontal finger travel while a swipe is in progress. */
const dragX = ref(0);
const dragging = ref(false);

const cards = computed(() => {
    const count = ids.value.length;
    // How far the next card has moved towards the front.
    const progress = Math.min(1, Math.max(0, -dragX.value) / PROMOTE_DISTANCE);
    const returning = dragging.value && dragX.value > 0 && count > 1;

    return ids.value.map((id, index) => {
        const offset = (index - frontIndex.value + count) % count;
        const hidden = offset >= FAN.length;
        let { x, scale, z } = FAN[Math.min(offset, FAN.length - 1)];
        let opacity = hidden ? 0 : 1;
        let rotate = 0;

        if (offset === 0) {
            if (dragging.value && dragX.value < 0) {
                x = dragX.value;
                rotate = dragX.value * 0.02;
            }
        } else if (!hidden && progress > 0) {
            // Everything behind moves one place forward as the front card leaves.
            const ahead = FAN[offset - 1];
            x += (ahead.x - x) * progress;
            scale += (ahead.scale - scale) * progress;
        }

        // Dragging right pulls the previous card back in from the left, over the front.
        if (returning && offset === count - 1) {
            x = Math.min(0, -cardWidth.value + dragX.value * 1.6);
            scale = 1;
            z = 40;
            opacity = 1;
        }

        return {
            id,
            account: props.accounts.find((a) => a.id === id) ?? null,
            front: offset === 0,
            reachable: !hidden,
            // Cards waiting behind show only their finish; a card on its way forward shows its face.
            showFace:
                offset === 0 || (progress > 0 && offset === 1) || (returning && offset === count - 1),
            style: {
                zIndex: z,
                opacity,
                transform: `translateX(${x}px) rotate(${rotate}deg) scale(${scale})`,
            },
        };
    });
});

const flip = (id: number) => {
    emit('select', id);
    flippedId.value = id;
};

let origin: { x: number; y: number } | null = null;
let swiped = false;

const release = () => {
    origin = null;
    dragging.value = false;
    dragX.value = 0;
    window.removeEventListener('pointermove', onMove);
    window.removeEventListener('pointerup', onUp);
    window.removeEventListener('pointercancel', release);
};

const onMove = (event: PointerEvent) => {
    if (!origin) {
        return;
    }

    const dx = event.clientX - origin.x;
    const dy = event.clientY - origin.y;

    if (!dragging.value) {
        if (Math.abs(dy) > LOCK_DISTANCE && Math.abs(dy) >= Math.abs(dx)) {
            // The finger is scrolling the page.
            release();

            return;
        }

        if (Math.abs(dx) <= LOCK_DISTANCE) {
            return;
        }

        measure();
        dragging.value = true;
        swiped = true;
    }

    dragX.value = dx;
};

const onUp = (event: PointerEvent) => {
    if (!origin) {
        return;
    }

    const dx = event.clientX - origin.x;
    const dy = event.clientY - origin.y;
    release();

    if (Math.abs(dx) > COMMIT_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
        swiped = true;
        cycle(dx < 0 ? 1 : -1);
    }

    // Only the click that ends this gesture is ignored; later key presses are not.
    window.setTimeout(() => (swiped = false), 0);
};

const onDown = (event: PointerEvent) => {
    swiped = false;
    release();

    // A flipped card stays put so a half-filled form is never lost to a stray swipe.
    if (flippedId.value !== null || event.button !== 0) {
        return;
    }

    origin = { x: event.clientX, y: event.clientY };
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', release);
};

const onTap = (id: number) => {
    if (swiped) {
        return;
    }

    if (idAt(0) !== id) {
        emit('select', id);
    } else if (id === MANAGE_CARD_ID) {
        emit('manage');
    } else {
        flip(id);
    }
};

const nameOf = (id: number) =>
    props.accounts.find((a) => a.id === id)?.name ?? 'Manage cards';

const label = (id: number, front: boolean) => {
    if (!front) {
        return `Bring ${nameOf(id)} forward`;
    }

    return id === MANAGE_CARD_ID ? 'Open Manage cards' : `Flip ${nameOf(id)} for quick actions`;
};

onMounted(measure);
onBeforeUnmount(release);
</script>

<template>
    <div class="space-y-3">
        <!-- Clipped at the screen edges so a dragged card cannot widen the page. -->
        <div class="-mx-4 overflow-x-clip px-4">
            <!-- Vertical movement scrolls the page; sideways movement belongs to the cards. -->
            <div
                ref="deck"
                class="relative h-[208px] touch-pan-y select-none"
                @pointerdown="onDown"
                @contextmenu.prevent
                @dragstart.prevent
            >
                <div
                    v-for="card in cards"
                    :key="card.id"
                    :data-card="card.id"
                    class="absolute bottom-0 left-0 top-0 w-[87%] origin-right rounded-[24px]"
                    :class="[
                        dragging ? '' : 'transition-[transform,opacity] duration-200 ease-out',
                        card.front ? 'shadow-[0_10px_28px_rgba(9,9,11,0.28)]' : 'cursor-pointer shadow-[0_6px_16px_rgba(9,9,11,0.2)]',
                        card.reachable ? '' : 'pointer-events-none',
                        card.showFace ? '' : 'deck-behind',
                    ]"
                    :style="card.style"
                    v-bind="{ inert: card.reachable ? undefined : true }"
                >
                    <div class="h-full w-full [perspective:1000px]">
                        <div
                            class="relative h-full w-full transition-transform duration-500 [transform-style:preserve-3d]"
                            :style="{ transform: flippedId === card.id ? 'rotateY(180deg)' : 'rotateY(0deg)' }"
                        >
                            <div
                                class="backface-hidden absolute inset-0 overflow-hidden rounded-[24px]"
                                :class="flippedId === card.id ? 'pointer-events-none' : ''"
                                v-bind="{ inert: flippedId === card.id ? true : undefined }"
                                role="button"
                                :tabindex="card.reachable ? 0 : -1"
                                :aria-label="label(card.id, card.front)"
                                @click="onTap(card.id)"
                                @keydown.enter.self="onTap(card.id)"
                                @keydown.space.self.prevent="onTap(card.id)"
                                @keydown.left.self.prevent="cycle(-1)"
                                @keydown.right.self.prevent="cycle(1)"
                            >
                                <AccountCard
                                    v-if="card.account"
                                    :account="card.account"
                                    :stats="statsFor(card.id)"
                                >
                                    <template #handle>
                                        <button
                                            v-if="card.front"
                                            type="button"
                                            class="card-chip flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                            :aria-label="`Flip ${card.account.name}`"
                                            @click.stop="flip(card.id)"
                                        >
                                            <RotateCw class="h-4 w-4" />
                                        </button>
                                    </template>
                                </AccountCard>
                                <ManageCard v-else :total-sen="totalAllSen" :count="allAccounts.length" />
                            </div>
                            <div class="backface-hidden absolute inset-0 [transform:rotateY(180deg)]">
                                <CardBack
                                    v-if="card.account && flippedId === card.id"
                                    :account="card.account"
                                    :accounts="allAccounts"
                                    :categories="categories"
                                    @done="unflip"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-center" role="group" aria-label="Cards">
            <button
                v-for="card in cards"
                :key="card.id"
                type="button"
                class="flex h-6 items-center justify-center px-[3px]"
                :aria-label="`Show ${nameOf(card.id)}`"
                :aria-current="card.front ? 'true' : undefined"
                @click="emit('select', card.id)"
            >
                <span
                    v-if="card.id === MANAGE_CARD_ID"
                    class="flex h-4 w-4 items-center justify-center rounded-full border text-[10px] font-bold leading-none"
                    :class="card.front ? 'border-[#09090B] bg-[#09090B] text-white' : 'border-slate-400 text-slate-600'"
                >
                    +
                </span>
                <span
                    v-else
                    class="h-1.5 rounded-full transition-all duration-200"
                    :class="card.front ? 'w-5 bg-[#09090B]' : 'w-1.5 bg-slate-300'"
                />
            </button>
        </div>
    </div>
</template>
