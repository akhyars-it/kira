<script setup lang="ts">
import { ref } from 'vue';
import { captureStatus, openCaptureSettings, refreshCaptureStatus } from '../actions';
import BottomSheet from '../BottomSheet.vue';

const props = defineProps<{ isNativeAndroid: boolean }>();

const emit = defineEmits<{ close: []; paste: [] }>();

const hint = ref('');
const busy = ref(false);

const open = async () => {
    busy.value = true;
    hint.value = await openCaptureSettings();
    busy.value = false;
};

if (props.isNativeAndroid) {
    refreshCaptureStatus();
}
</script>

<template>
    <BottomSheet title="Auto-Capture" @close="emit('close')">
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
            When on, payment alerts from Touch ’n Go, Maybank MAE and CIMB are recorded automatically on this device.
        </p>
        <button v-if="isNativeAndroid" type="button" class="btn-primary mt-4 w-full" :disabled="busy" @click="open">
            Open notification access
        </button>
        <button type="button" class="btn-secondary mt-3 w-full" @click="emit('paste')">
            Paste an alert instead
        </button>
        <p v-if="hint" class="mt-3 text-xs text-slate-600" role="status">{{ hint }}</p>
    </BottomSheet>
</template>
