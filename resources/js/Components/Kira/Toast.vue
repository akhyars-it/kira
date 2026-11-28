<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';
import { onMounted, onUnmounted } from 'vue';
import { dismissToast, showToast, toast } from './toast';

let removeListeners: Array<() => void> = [];

const showStatus = (props: Record<string, unknown>) => {
    const status = (props.flash as { status?: string | null } | undefined)
        ?.status;

    if (status) {
        showToast(status);
    }
};

onMounted(() => {
    showStatus(usePage().props);
    removeListeners = [
        router.on('success', (event) => showStatus(event.detail.page.props)),
        router.on('error', (event) =>
            showToast(Object.values(event.detail.errors).join(' '), 'error'),
        ),
    ];
});

onUnmounted(() => {
    dismissToast();
    removeListeners.forEach((remove) => remove());
});
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 top-0 z-[70] px-4"
        style="padding-top: calc(var(--safe-top) + 12px)"
        aria-live="polite"
    >
        <div
            v-if="toast"
            :role="toast.kind === 'error' ? 'alert' : 'status'"
            class="pointer-events-auto mx-auto flex max-w-lg items-start gap-3 rounded-2xl px-4 py-3 text-sm font-medium text-white shadow-lg"
            :class="toast.kind === 'error' ? 'bg-danger' : 'bg-ink'"
        >
            <component
                :is="toast.kind === 'error' ? CircleAlert : CircleCheck"
                class="mt-0.5 h-4 w-4 shrink-0"
            />
            <span class="flex-1">{{ toast.message }}</span>
            <button type="button" aria-label="Dismiss" @click="dismissToast">
                <X class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
