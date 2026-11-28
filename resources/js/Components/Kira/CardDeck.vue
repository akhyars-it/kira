<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, Category, MonthStats } from '@/types/kira';
import { RotateCw } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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

const STRIP = 60;
const FULL = 196;
const BACK = 368;
const MAX_PEEKS = 4;
const SWIPE_DISTANCE = 36;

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

const entering = ref<{ id: number; from: 'left' | 'right' } | null>(null);

/** Bring the next (1) or previous (-1) card to the front, wrapping around. */
const cycle = (step: 1 | -1) => {
    const count = ids.value.length;

    if (count > 1) {
        const id = ids.value[(frontIndex.value + step + count) % count];
        entering.value = { id, from: step === 1 ? 'right' : 'left' };
        emit('select', id);
    }
};

const cards = computed(() => {
    const count = ids.value.length;
    const peeks = Math.min(count - 1, MAX_PEEKS);

    return ids.value.map((id, index) => {
        const depth = (index - frontIndex.value + count) % count;
        const hidden = depth > peeks;
        // The front card sits at the bottom; each card behind it shows its top strip.
        const slot = peeks - Math.min(depth, peeks);
        const front = depth === 0;

        return {
            id,
            account: props.accounts.find((a) => a.id === id) ?? null,
            front,
            hidden,
            top: slot * STRIP,
            height: front && flippedId.value === id ? BACK : FULL,
            scale: 1 - Math.min(depth, peeks) * 0.025,
            z: hidden ? 0 : slot + 1,
        };
    });
});

const height = computed(() =>
    cards.value.reduce((max, card) => Math.max(max, card.top + card.height), 0),
);

const flip = (id: number) => {
    emit('select', id);
    flippedId.value = id;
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

    if (Math.abs(dx) > SWIPE_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
        swiped = true;
        cycle(dx < 0 ? 1 : -1);
        // Only the click that ends this gesture is ignored; later key presses are not.
        window.setTimeout(() => (swiped = false), 0);
    }
};

const startSwipe = (event: PointerEvent) => {
    swiped = false;
    stopSwipe();

    // A flipped card stays put so a half-filled form is never lost to a stray swipe.
    if (flippedId.value !== null || event.button !== 0) {
        return;
    }

    swipeStart = { x: event.clientX, y: event.clientY };
    window.addEventListener('pointerup', endSwipe);
    window.addEventListener('pointercancel', stopSwipe);
};

const onTap = (id: number) => {
    if (swiped) {
        return;
    }

    if (ids.value[frontIndex.value] !== id) {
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

const deck = ref<HTMLElement | null>(null);

// The back is taller than the front, so keep its button clear of the bottom bar.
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

onBeforeUnmount(stopSwipe);
</script>

<template>
    <!-- Vertical movement scrolls the page; sideways movement belongs to the cards. -->
    <div
        ref="deck"
        class="relative touch-pan-y select-none overflow-x-clip transition-[height] duration-300"
        :style="{ height: `${height}px` }"
        @pointerdown="startSwipe"
        @contextmenu.prevent
        @dragstart.prevent
    >
        <div
            v-for="card in cards"
            :key="card.id"
            :data-card="card.id"
            class="absolute inset-x-0 origin-top scroll-mb-28 scroll-mt-12 rounded-[24px] shadow-[0_-4px_18px_rgba(9,9,11,0.28)] transition-[top,height,transform,opacity] duration-300 ease-out"
            :class="[
                card.front ? '' : 'cursor-pointer',
                card.hidden ? 'pointer-events-none opacity-0' : '',
            ]"
            :style="{
                top: `${card.top}px`,
                height: `${card.height}px`,
                zIndex: card.z,
                transform: `scale(${card.scale})`,
                perspective: '1200px',
            }"
            v-bind="{ inert: card.hidden ? true : undefined }"
        >
            <div
                class="h-full w-full"
                :class="card.front && entering?.id === card.id ? `card-from-${entering.from}` : ''"
                style="perspective: 1200px"
            >
                <div
                    class="relative h-full w-full transition-transform duration-500 [transform-style:preserve-3d]"
                    :style="{ transform: flippedId === card.id ? 'rotateY(180deg)' : 'rotateY(0deg)' }"
                >
                    <div
                        class="backface-hidden absolute inset-0"
                        :class="flippedId === card.id ? 'pointer-events-none' : ''"
                        v-bind="{ inert: flippedId === card.id ? true : undefined }"
                        role="button"
                        tabindex="0"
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
                            :collapsed="!card.front"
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
                        <ManageCard
                            v-else
                            :total-sen="totalAllSen"
                            :count="allAccounts.length"
                            :collapsed="!card.front"
                        />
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
</template>
