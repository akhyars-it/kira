<script setup lang="ts">
import type { Account } from '@/types/kira';
import { Plus } from 'lucide-vue-next';
import AccountCard from '../AccountCard.vue';
import FullScreen from '../FullScreen.vue';

defineProps<{ accounts: Account[] }>();

const emit = defineEmits<{ close: []; edit: [accountId: number | null] }>();
</script>

<template>
    <FullScreen title="Accounts & Cards" @close="emit('close')">
        <p v-if="!accounts.length" class="py-4 text-center text-sm text-slate-600">
            Add your first account to start recording.
        </p>
        <!-- Wallet-style stack: each card overlaps the one above, leaving its name and balance visible. -->
        <div class="flex flex-col">
            <button
                v-for="(account, index) in accounts"
                :key="account.id"
                type="button"
                class="relative h-[196px] rounded-[24px] shadow-[0_-6px_16px_rgba(0,0,0,0.25)] transition active:-translate-y-1"
                :class="index > 0 ? '-mt-[124px]' : ''"
                :aria-label="`Edit ${account.name}`"
                @click="emit('edit', account.id)"
            >
                <AccountCard :account="account" :collapsed="index < accounts.length - 1" />
            </button>
        </div>
        <template #footer>
            <button type="button" class="btn-primary w-full" @click="emit('edit', null)">
                <Plus class="h-4 w-4" /> Add account
            </button>
        </template>
    </FullScreen>
</template>
