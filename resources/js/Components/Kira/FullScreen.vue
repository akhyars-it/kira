<script setup lang="ts">
import { useBackLayer, useScrollLock } from '@/composables/useAndroidBackStack';
import { ChevronLeft } from 'lucide-vue-next';
import { nextTick, onUnmounted } from 'vue';
import { scrollToTop } from './scroll';

defineProps<{ title: string; cancelLabel?: string }>();

const emit = defineEmits<{ close: [] }>();

useScrollLock();
onUnmounted(() => nextTick(scrollToTop));
useBackLayer(
    () => true,
    () => emit('close'),
);
</script>

<template>
    <section
        role="dialog"
        aria-modal="true"
        :aria-label="title"
        class="fixed inset-0 z-50 flex animate-[sheet-in_220ms_ease-out] flex-col bg-canvas"
    >
        <header class="border-b border-slate-200/70 bg-canvas" style="padding-top: max(0.875rem, var(--safe-top))">
            <div class="mx-auto grid max-w-lg grid-cols-[1fr_auto_1fr] items-center gap-2 px-4 pb-3">
                <button
                    type="button"
                    class="justify-self-start py-2 text-sm font-semibold text-slate-700"
                    :aria-label="cancelLabel ?? 'Back'"
                    @click="emit('close')"
                >
                    <span v-if="cancelLabel">{{ cancelLabel }}</span>
                    <ChevronLeft v-else class="h-6 w-6" />
                </button>
                <h2 class="truncate text-base font-bold">{{ title }}</h2>
                <div class="justify-self-end"><slot name="action" /></div>
            </div>
        </header>
        <div class="flex-1 overflow-y-auto overscroll-contain">
            <div class="mx-auto max-w-lg space-y-4 px-4 py-4">
                <slot />
                <div class="pb-safe"><div class="h-4" /></div>
            </div>
        </div>
        <footer v-if="$slots.footer" class="border-t border-slate-200/70 bg-canvas">
            <div class="mx-auto max-w-lg px-4 pt-3">
                <slot name="footer" />
                <div class="pb-safe"><div class="h-3" /></div>
            </div>
        </footer>
    </section>
</template>
