<script setup lang="ts">
import type { CaptureLogStatus, NotificationLogItem } from '@/types/kira';
import { router } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { captureStatus, openCaptureSettings, refreshCaptureStatus } from '../actions';
import BottomSheet from '../BottomSheet.vue';
import { appLabel } from '../catalog';
import { formatRM, timestampLabel } from '../format';

const props = defineProps<{ isNativeAndroid: boolean; logs: NotificationLogItem[] }>();

const emit = defineEmits<{ close: []; paste: [log?: NotificationLogItem] }>();

const hint = ref('');
const busy = ref(false);

const statuses: Record<CaptureLogStatus, { label: string; tone: string }> = {
    recorded: { label: 'Recorded', tone: 'bg-emerald-100 text-emerald-800' },
    duplicate: { label: 'Duplicate', tone: 'bg-tile text-slate-700' },
    unmatched: { label: 'Unmatched', tone: 'bg-amber-100 text-amber-900' },
    promo_ignored: { label: 'Promo Ignored', tone: 'bg-tile text-slate-700' },
};

const open = async () => {
    busy.value = true;
    hint.value = await openCaptureSettings();
    busy.value = false;
};

const refresh = () => router.reload();

// Alerts are captured in the background, so the page may be behind.
onMounted(refresh);

if (props.isNativeAndroid) {
    refreshCaptureStatus();
}
</script>

<template>
    <BottomSheet title="Auto-Capture Settings" @close="emit('close')">
        <div class="rounded-2xl bg-canvas p-4">
            <p class="field-label">Status</p>
            <p class="text-sm font-bold">
                <template v-if="!isNativeAndroid">Available in the Android app only</template>
                <template v-else-if="captureStatus === 'enabled'">On — notification access granted</template>
                <template v-else-if="captureStatus === 'disabled'">Off — notification access not granted</template>
                <template v-else-if="captureStatus === 'checking'">Checking…</template>
                <template v-else>Could not read the status</template>
            </p>
        </div>
        <p class="mt-4 text-sm text-slate-600">
            When on, payment alerts from Malaysian bank and e-wallet apps are recorded automatically on this device.
        </p>
        <button v-if="isNativeAndroid" type="button" class="btn-primary mt-4 w-full" :disabled="busy" @click="open">
            Open notification access
        </button>
        <button type="button" class="btn-secondary mt-3 w-full" @click="emit('paste')">
            Paste an alert instead
        </button>
        <p v-if="hint" class="mt-3 text-xs text-slate-600" role="status">{{ hint }}</p>

        <section class="mt-6 border-t border-slate-100 pt-5" aria-labelledby="recent-alerts">
            <div class="flex items-center justify-between">
                <h3 id="recent-alerts" class="section-label">Recent Captured Alerts</h3>
                <button type="button" class="py-2 text-xs font-bold" @click="refresh">Refresh</button>
            </div>
            <p v-if="!logs.length" class="mt-1 text-xs text-slate-600">
                Nothing captured yet. The last 30 alerts from banking apps appear here.
            </p>
            <ul v-else class="mt-1 space-y-2">
                <li v-for="log in logs" :key="log.id" class="rounded-2xl bg-canvas p-3">
                    <div class="flex items-center gap-2">
                        <span class="truncate rounded-md bg-[#09090B] px-1.5 py-0.5 text-[10px] font-semibold text-white" :title="log.package_name ?? undefined">
                            {{ appLabel(log.package_name) }}
                        </span>
                        <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold" :class="statuses[log.status].tone">
                            {{ statuses[log.status].label }}
                        </span>
                        <time class="ml-auto shrink-0 text-[11px] tabular-nums text-slate-600" :datetime="log.created_at">
                            {{ timestampLabel(log.created_at) }}
                        </time>
                    </div>
                    <p class="mt-2 break-words text-xs">{{ log.raw_text }}</p>
                    <p v-if="log.matched_account && log.amount_sen !== null" class="mt-1 text-[11px] font-semibold text-slate-600">
                        {{ formatRM(log.amount_sen) }} · {{ log.matched_account }}
                    </p>
                    <button
                        v-if="log.status === 'unmatched'"
                        type="button"
                        class="btn-secondary mt-2 w-full bg-white"
                        @click="emit('paste', log)"
                    >
                        Paste into Parser
                    </button>
                </li>
            </ul>
        </section>
    </BottomSheet>
</template>
