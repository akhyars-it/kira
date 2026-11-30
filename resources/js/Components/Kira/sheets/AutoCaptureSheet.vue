<script setup lang="ts">
import type { Account, CaptureLogStatus, ExpensePrefill, NotificationLogItem, TransactionItem } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import {
    captureStatus,
    clearDiagnostics,
    nativeDiagnostics,
    openCaptureSettings,
    refreshCaptureStatus,
} from '../actions';
import BottomSheet from '../BottomSheet.vue';
import { appLabel } from '../catalog';
import { formatRM, timestampLabel } from '../format';
import { approvalPrefill, shortcutForEvent, shortcutForLog } from '../walletAlerts';

const props = defineProps<{
    isNativeAndroid: boolean;
    logs: NotificationLogItem[];
    accounts: Account[];
    transactions: TransactionItem[];
    keywords: string[];
}>();

const emit = defineEmits<{
    close: [];
    paste: [log?: NotificationLogItem];
    wallet: [type: 'expense' | 'transfer', prefill: ExpensePrefill];
    convert: [transactionId: number];
}>();

const keywordForm = useForm({ keywords: props.keywords.join(', ') });

const saveKeywords = () =>
    keywordForm.put('/self-transfer-keywords', {
        preserveScroll: true,
        onSuccess: () => (keywordForm.keywords = props.keywords.join(', ')),
    });

/** A single-sided entry whose other party looks like the owner. */
const convertible = (log: NotificationLogItem) => {
    const entry = log.self_transfer ? props.transactions.find((tx) => tx.id === log.transaction_id) : undefined;

    return entry && (entry.type === 'income' || entry.type === 'expense') ? entry.id : null;
};

const captured = computed(() =>
    props.logs.map((log) => ({
        ...log,
        shortcut: shortcutForLog(log, props.accounts),
        approval: approvalPrefill(log, props.accounts),
        convertId: convertible(log),
    })),
);

const events = computed(() =>
    nativeDiagnostics.value.map((event) => ({
        ...event,
        shortcut: shortcutForEvent(event, props.logs, props.accounts),
    })),
);

const hint = ref('');
const busy = ref(false);

const statuses: Record<CaptureLogStatus, { label: string; tone: string }> = {
    recorded: { label: 'Recorded', tone: 'bg-emerald-100 text-emerald-800' },
    duplicate: { label: 'Duplicate', tone: 'bg-tile text-slate-700' },
    unmatched: { label: 'Unmatched', tone: 'bg-amber-100 text-amber-900' },
    promo_ignored: { label: 'Promo Ignored', tone: 'bg-tile text-slate-700' },
    needs_amount: { label: 'Needs Amount', tone: 'bg-amber-100 text-amber-900' },
    paired_transfer: { label: 'Merged into Transfer', tone: 'bg-sky-100 text-sky-900' },
    replaced_preauth: { label: 'Updated Pre-Auth', tone: 'bg-sky-100 text-sky-900' },
    approval_prompt: { label: 'Approval Prompt', tone: 'bg-amber-100 text-amber-900' },
};

const stageTone = (stage: string) => {
    if (stage.startsWith('bridge_error')) {
        return 'bg-red-100 text-red-800';
    }

    return stage === 'dispatched_to_php' ? 'bg-emerald-100 text-emerald-800' : 'bg-tile text-slate-700';
};

const clearing = ref(false);
const diagnosticsError = ref('');

const clear = async () => {
    clearing.value = true;
    diagnosticsError.value = '';

    try {
        await clearDiagnostics();
    } catch {
        diagnosticsError.value = 'Could not clear the listener log.';
    } finally {
        clearing.value = false;
    }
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

        <section v-if="isNativeAndroid" class="mt-6 border-t border-slate-100 pt-5" aria-labelledby="listener-log">
            <div class="flex items-center justify-between gap-3">
                <h3 id="listener-log" class="section-label">Raw Android Listener Log</h3>
                <div class="flex gap-4">
                    <button type="button" class="py-2 text-xs font-bold" @click="refreshCaptureStatus">Refresh</button>
                    <button
                        type="button"
                        class="py-2 text-xs font-bold text-danger disabled:opacity-40"
                        :disabled="clearing || !nativeDiagnostics.length"
                        @click="clear"
                    >
                        Clear
                    </button>
                </div>
            </div>
            <p v-if="diagnosticsError" class="field-error" role="alert">{{ diagnosticsError }}</p>
            <p v-if="!nativeDiagnostics.length" class="mt-1 text-xs text-slate-600">
                No notifications received yet. The last 25 from any app appear here.
            </p>
            <!-- Scrolls on its own so the captured alerts below stay within reach. -->
            <ul v-else class="mt-1 max-h-72 space-y-2 overflow-y-auto">
                <li v-for="event in events" :key="event.id" class="rounded-2xl bg-canvas p-3">
                    <div class="flex items-start justify-between gap-2">
                        <span class="min-w-0 break-all font-mono text-[11px] font-semibold">{{ event.package_name }}</span>
                        <time class="shrink-0 text-[11px] tabular-nums text-slate-600">{{ event.time }}</time>
                    </div>
                    <span class="mt-1.5 inline-block max-w-full break-words rounded-md px-1.5 py-0.5 text-[10px] font-semibold" :class="stageTone(event.stage)">
                        {{ event.stage }}
                    </span>
                    <p v-if="event.title" class="mt-1.5 break-words text-xs font-semibold">{{ event.title }}</p>
                    <p v-if="event.text" class="mt-0.5 break-words text-xs text-slate-600">{{ event.text }}</p>
                    <p v-if="event.shortcut === 'logged'" class="mt-2 text-xs font-semibold text-emerald-800">Payment logged</p>
                    <div v-else-if="event.shortcut" class="mt-2">
                        <p class="text-[11px] font-semibold text-slate-600">From {{ event.shortcut.accountName }}</p>
                        <div class="mt-1 grid grid-cols-2 gap-2">
                            <button type="button" class="btn-primary px-2" @click="emit('wallet', 'expense', event.shortcut.prefill)">
                                Log Expense
                            </button>
                            <button type="button" class="btn-secondary bg-white px-2" @click="emit('wallet', 'transfer', event.shortcut.prefill)">
                                Log Transfer
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
        </section>

        <section class="mt-6 border-t border-slate-100 pt-5" aria-labelledby="recent-alerts">
            <div class="flex items-center justify-between">
                <h3 id="recent-alerts" class="section-label">Recent Captured Alerts</h3>
                <button type="button" class="py-2 text-xs font-bold" @click="refresh">Refresh</button>
            </div>
            <p v-if="!logs.length" class="mt-1 text-xs text-slate-600">
                Nothing captured yet. The last 30 alerts from banking apps appear here.
            </p>
            <ul v-else class="mt-1 space-y-2">
                <li v-for="log in captured" :key="log.id" class="rounded-2xl bg-canvas p-3">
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
                        v-if="log.approval"
                        type="button"
                        class="btn-primary mt-2 w-full"
                        @click="emit('wallet', 'expense', log.approval)"
                    >
                        Log Approved Payment
                    </button>
                    <div v-if="log.convertId" class="mt-2">
                        <p class="text-[11px] font-semibold text-amber-900">Looks like your own transfer</p>
                        <button type="button" class="btn-secondary mt-1 w-full bg-white" @click="emit('convert', log.convertId)">
                            Convert to Transfer
                        </button>
                    </div>
                    <div v-if="log.shortcut" class="mt-2">
                        <p class="text-[11px] font-semibold text-slate-600">From {{ log.shortcut.accountName }}</p>
                        <div class="mt-1 grid grid-cols-2 gap-2">
                            <button type="button" class="btn-primary px-2" @click="emit('wallet', 'expense', log.shortcut.prefill)">
                                Log Expense
                            </button>
                            <button type="button" class="btn-secondary bg-white px-2" @click="emit('wallet', 'transfer', log.shortcut.prefill)">
                                Log Transfer
                            </button>
                        </div>
                    </div>
                    <button
                        v-else-if="log.status === 'unmatched'"
                        type="button"
                        class="btn-secondary mt-2 w-full bg-white"
                        @click="emit('paste', log)"
                    >
                        Paste into Parser
                    </button>
                </li>
            </ul>
        </section>

        <form class="mt-6 border-t border-slate-100 pt-5" @submit.prevent="saveKeywords">
            <label class="block">
                <span class="section-label">Self-Transfer Keywords</span>
                <textarea v-model="keywordForm.keywords" rows="2" class="field mt-2 text-sm" />
                <span v-if="keywordForm.errors.keywords" class="field-error block" role="alert">{{ keywordForm.errors.keywords }}</span>
            </label>
            <p class="mt-1 text-xs text-slate-600">
                Separate with commas. A payment to or from one of these is suggested as a transfer.
            </p>
            <button type="submit" class="btn-secondary mt-3 w-full" :disabled="keywordForm.processing">Save keywords</button>
        </form>
    </BottomSheet>
</template>
