<script setup lang="ts">
import type { Account, AccountGroup, Category, MonthStats } from '@/types/kira';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import CardStack from '../CardStack.vue';
import FullScreen from '../FullScreen.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    accountMonthStats: Record<string, MonthStats>;
    availableFundsSen: number;
    savingsTotalSen: number;
}>();

const emit = defineEmits<{
    close: [];
    edit: [accountId: number];
    add: [group: AccountGroup];
}>();

const selectedId = ref<number | null>(null);

const statsFor = (accountId: number): MonthStats =>
    props.accountMonthStats[accountId] ?? { income_sen: 0, expense_sen: 0 };

const has = (group: AccountGroup) => props.accounts.some((a) => a.account_group === group);
</script>

<template>
    <FullScreen title="Account (Card)" @close="emit('close')">
        <template v-for="group in (['spending', 'savings'] as const)" :key="group">
            <CardStack
                v-if="has(group)"
                :group="group"
                :accounts="accounts"
                :categories="categories"
                :total-sen="group === 'spending' ? availableFundsSen : savingsTotalSen"
                :stats-for="statsFor"
                :selected-id="selectedId"
                @select="selectedId = $event"
            >
                <template #default="{ front }">
                    <button v-if="front" type="button" class="btn-secondary w-full bg-white shadow-card" @click="emit('edit', front.id)">
                        <Pencil class="h-4 w-4" /> Edit {{ front.name }}
                    </button>
                </template>
            </CardStack>
        </template>

        <button v-if="!has('savings')" type="button" class="btn-secondary w-full bg-white shadow-card" @click="emit('add', 'savings')">
            <Plus class="h-4 w-4" /> Add Savings
        </button>

        <template #footer>
            <button type="button" class="btn-primary w-full" @click="emit('add', 'spending')">
                <Plus class="h-4 w-4" /> Add account
            </button>
        </template>
    </FullScreen>
</template>
