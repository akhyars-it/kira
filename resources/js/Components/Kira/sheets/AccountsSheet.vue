<script setup lang="ts">
import { useBackLayer } from '@/composables/useAndroidBackStack';
import type { Account, AccountGroup } from '@/types/kira';
import { ArrowUpDown, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import FullScreen from '../FullScreen.vue';
import WalletStack from '../WalletStack.vue';

const props = defineProps<{
    accounts: Account[];
    availableFundsSen: number;
    savingsTotalSen: number;
}>();

const emit = defineEmits<{
    close: [];
    edit: [accountId: number];
    add: [group: AccountGroup];
}>();

const reordering = ref(false);

useBackLayer(
    () => reordering.value,
    () => (reordering.value = false),
);

const has = (group: AccountGroup) => props.accounts.some((a) => a.account_group === group);
</script>

<template>
    <FullScreen title="Account (Card)" @close="emit('close')">
        <template #action>
            <button
                type="button"
                class="icon-btn"
                :class="reordering ? 'icon-btn-active' : ''"
                aria-label="Reorder cards"
                :aria-pressed="reordering"
                @click="reordering = !reordering"
            >
                <ArrowUpDown class="h-[18px] w-[18px]" :stroke-width="1.75" />
            </button>
        </template>

        <p v-if="!accounts.length" class="py-4 text-center text-sm text-slate-600">
            Add your first account to start recording.
        </p>
        <p v-else class="text-center text-xs text-slate-600" role="status">
            {{ reordering ? 'Drag a handle to move a card.' : 'Tap a card to edit it.' }}
        </p>

        <template v-for="group in (['spending', 'savings'] as const)" :key="group">
            <WalletStack
                v-if="has(group)"
                :group="group"
                :accounts="accounts"
                :total-sen="group === 'spending' ? availableFundsSen : savingsTotalSen"
                :reordering="reordering"
                @edit="emit('edit', $event)"
            />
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
