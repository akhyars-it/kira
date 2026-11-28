<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, AccountGroup, Category, MonthStats } from '@/types/kira';
import { computed, ref, watch } from 'vue';
import { saveAccountOrder } from './actions';
import CardDeck from './CardDeck.vue';
import { formatRM } from './format';

const props = defineProps<{
    group: AccountGroup;
    accounts: Account[];
    categories: Category[];
    /** What this stack's header shows: available funds, or everything saved. */
    totalSen: number;
    statsFor: (accountId: number) => MonthStats;
    selectedId: number | null;
}>();

const emit = defineEmits<{ select: [accountId: number] }>();

const members = computed(() =>
    props.accounts.filter((account) => account.account_group === props.group),
);

// Each stack remembers its own front card while the other stack is in use.
const frontId = ref<number | null>(null);

watch(
    () => [props.selectedId, members.value.map((a) => a.id).join()],
    () => {
        const has = (id: number | null) => members.value.some((a) => a.id === id);

        if (has(props.selectedId)) {
            frontId.value = props.selectedId;
        } else if (!has(frontId.value)) {
            frontId.value = members.value[0]?.id ?? null;
        }
    },
    { immediate: true },
);

const select = (accountId: number) => {
    frontId.value = accountId;
    emit('select', accountId);
};

const reordering = ref(false);

useBackLayer(
    () => reordering.value,
    () => (reordering.value = false),
);

const reorder = (ids: number[], revert: () => void) =>
    saveAccountOrder(props.group, ids, props.accounts, revert);
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-end justify-between gap-3">
            <div class="min-w-0">
                <h2 class="section-label">{{ group === 'spending' ? 'Spending' : 'Savings' }}</h2>
                <p class="text-lg font-extrabold tabular-nums">{{ formatRM(totalSen) }}</p>
                <span
                    v-if="group === 'savings'"
                    class="inline-block rounded-full bg-tile px-2.5 py-1 text-[11px] font-semibold text-slate-700"
                >
                    Excluded from available
                </span>
            </div>
            <button
                v-if="members.length > 1"
                type="button"
                class="pill"
                :class="reordering ? 'bg-ink text-white' : ''"
                :aria-pressed="reordering"
                @click="reordering = !reordering"
            >
                {{ reordering ? 'Done' : 'Reorder' }}
            </button>
        </header>

        <CardDeck
            :accounts="members"
            :all-accounts="accounts"
            :categories="categories"
            :stats-for="statsFor"
            :front-id="frontId"
            :reordering="reordering"
            @select="select"
            @reorder="reorder"
        />

        <slot :front="members.find((a) => a.id === frontId) ?? null" />
    </section>
</template>
