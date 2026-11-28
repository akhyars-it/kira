<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import BottomSheet from '../BottomSheet.vue';
import { todayISO } from '../format';

defineProps<{ isNativeAndroid: boolean }>();

const emit = defineEmits<{ close: [] }>();

const message = ref('');
const manualCopy = ref('');
const busy = ref(false);

const fetchSnapshot = async (): Promise<string> => {
    const response = await fetch('/backup/json', {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        cache: 'no-store',
    });

    if (!response.ok) {
        throw new Error(`Backup failed (${response.status}).`);
    }

    return response.text();
};

const copyText = async (text: string): Promise<boolean> => {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const area = document.createElement('textarea');
        area.value = text;
        document.body.appendChild(area);
        area.select();
        const copied = document.execCommand('copy');
        area.remove();

        return copied;
    }
};

const run = async (task: (snapshot: string) => Promise<void> | void) => {
    busy.value = true;
    message.value = '';
    manualCopy.value = '';

    try {
        await task(await fetchSnapshot());
    } catch (error) {
        message.value = error instanceof Error ? error.message : 'Backup failed.';
    } finally {
        busy.value = false;
    }
};

const copy = () =>
    run(async (snapshot) => {
        if (await copyText(snapshot)) {
            message.value = 'Backup copied. Paste it into a note or message to yourself and keep it safe.';
        } else {
            manualCopy.value = snapshot;
            message.value = 'Copy was blocked. Select all of the text below and copy it.';
        }
    });

const download = () =>
    run((snapshot) => {
        const url = URL.createObjectURL(new Blob([snapshot], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = `kira-backup-${todayISO()}.json`;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        message.value = 'Download started.';
    });

const form = useForm({ snapshot: '' });
const confirming = ref(false);

const onFile = async (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (file) {
        form.snapshot = await file.text();
        confirming.value = false;
    }
};

const restore = () => {
    if (!confirming.value) {
        confirming.value = true;

        return;
    }

    form.post('/restore/json', {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: () => (confirming.value = false),
    });
};
</script>

<template>
    <BottomSheet title="Backup & Restore" @close="emit('close')">
        <p class="text-sm text-slate-600">
            A JSON snapshot holds every account, category, budget, bill and transaction.
        </p>
        <div class="mt-3 grid gap-2" :class="isNativeAndroid ? '' : 'grid-cols-2'">
            <button type="button" class="btn-primary" :disabled="busy" @click="copy">Copy JSON</button>
            <button v-if="!isNativeAndroid" type="button" class="btn-secondary" :disabled="busy" @click="download">
                Download JSON
            </button>
        </div>
        <p v-if="message" class="mt-3 text-xs font-medium text-slate-700" role="status">{{ message }}</p>
        <textarea
            v-if="manualCopy"
            :value="manualCopy"
            readonly
            rows="5"
            aria-label="Backup JSON"
            class="field mt-3 font-mono text-xs"
            @focus="($event.target as HTMLTextAreaElement).select()"
        />

        <form class="mt-6 space-y-3 border-t border-slate-100 pt-5" @submit.prevent="restore">
            <label class="block">
                <span class="field-label">Restore — paste a backup</span>
                <textarea
                    v-model="form.snapshot"
                    rows="5"
                    placeholder='{"app": "kira", ...}'
                    class="field font-mono text-xs"
                    @input="confirming = false"
                />
                <span v-if="form.errors.snapshot" class="field-error block" role="alert">{{ form.errors.snapshot }}</span>
            </label>
            <input
                v-if="!isNativeAndroid"
                type="file"
                accept=".json,application/json"
                aria-label="Backup file"
                class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-tile file:px-4 file:py-2.5 file:text-xs file:font-semibold file:text-ink"
                @change="onFile"
            />
            <p v-if="confirming" class="text-xs font-medium text-danger" role="alert">
                Restoring replaces everything in the app with this backup.
            </p>
            <button type="submit" class="btn-danger w-full" :disabled="form.processing || !form.snapshot.trim()">
                {{ form.processing ? 'Restoring…' : confirming ? 'Replace my data' : 'Restore JSON' }}
            </button>
        </form>
    </BottomSheet>
</template>
