<script setup lang="ts">
import {
    BellRing,
    ChartColumn,
    DatabaseBackup,
    FileSpreadsheet,
    HardDriveDownload,
    HeartPulse,
    WalletCards,
} from 'lucide-vue-next';
import { showToast } from './toast';

const props = defineProps<{ isNativeAndroid: boolean }>();

const emit = defineEmits<{
    accounts: [];
    analytics: [];
    health: [];
    capture: [];
    csv: [];
    backup: [];
}>();

const exportSqlite = () => {
    // The Android WebView has no download handler, so navigating there would do nothing useful.
    if (props.isNativeAndroid) {
        showToast('SQLite download is not available in the Android app. Use JSON Backup instead.');

        return;
    }

    window.location.assign('/backup/sqlite');
};

const tiles = [
    { label: 'Accounts & Cards', icon: WalletCards, run: () => emit('accounts') },
    { label: 'Analytics & Reports', icon: ChartColumn, run: () => emit('analytics') },
    { label: 'Health Score', icon: HeartPulse, run: () => emit('health') },
    { label: 'Auto-Capture (Android)', icon: BellRing, run: () => emit('capture') },
    { label: 'CSV Import', icon: FileSpreadsheet, run: () => emit('csv') },
    { label: 'JSON Backup & Restore', icon: DatabaseBackup, run: () => emit('backup') },
    { label: 'Export .sqlite', icon: HardDriveDownload, run: exportSqlite },
];
</script>

<template>
    <div class="space-y-4">
        <h1 class="text-xl font-bold tracking-tight">Tools</h1>
        <div class="card grid grid-cols-4 gap-x-2 gap-y-5 px-3 py-5">
            <button
                v-for="tile in tiles"
                :key="tile.label"
                type="button"
                class="flex flex-col items-center gap-2 transition active:scale-95"
                @click="tile.run()"
            >
                <span class="squircle h-14 w-14 rounded-2xl"><component :is="tile.icon" class="h-6 w-6" /></span>
                <span class="text-center text-[11px] font-semibold leading-tight">{{ tile.label }}</span>
            </button>
        </div>
        <p class="text-center text-xs text-slate-600">All data stays in the SQLite database on this device.</p>
    </div>
</template>
