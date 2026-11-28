<script setup lang="ts">
import type { SheetState } from '@/types/kira';
import { CalendarClock, ClipboardPaste, FileSpreadsheet, PenLine } from 'lucide-vue-next';
import BottomSheet from '../BottomSheet.vue';

const emit = defineEmits<{ close: []; open: [sheet: SheetState] }>();

const actions = [
    { name: 'transaction', label: 'Add Transaction', hint: 'Expense, income, transfer', icon: PenLine },
    { name: 'parse', label: 'Paste / Parse Alert', hint: 'TNG, MAE, DuitNow', icon: ClipboardPaste },
    { name: 'csv', label: 'Import CSV', hint: 'Skips duplicates', icon: FileSpreadsheet },
    { name: 'payment', label: 'Log Bill / BNPL', hint: 'One-tap payment', icon: CalendarClock },
] as const;
</script>

<template>
    <BottomSheet title="Quick Actions" @close="emit('close')">
        <div class="grid grid-cols-2 gap-3">
            <button
                v-for="action in actions"
                :key="action.name"
                type="button"
                class="flex min-h-[128px] flex-col items-start justify-between gap-3 rounded-3xl bg-canvas p-4 text-left transition active:scale-[0.98]"
                @click="emit('open', { name: action.name })"
            >
                <span class="squircle bg-white"><component :is="action.icon" class="h-5 w-5" /></span>
                <span>
                    <span class="block text-sm font-bold leading-snug">{{ action.label }}</span>
                    <span class="mt-0.5 block text-xs text-slate-600">{{ action.hint }}</span>
                </span>
            </button>
        </div>
    </BottomSheet>
</template>
