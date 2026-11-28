<script setup lang="ts">
import { useBackLayer, useScrollLock } from '@/composables/useAndroidBackStack';
import { X } from 'lucide-vue-next';

defineProps<{ title: string }>();

const emit = defineEmits<{ close: [] }>();

useScrollLock();
useBackLayer(
    () => true,
    () => emit('close'),
);
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/40"
        @click.self="emit('close')"
    >
        <section
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            class="flex max-h-[90vh] w-full max-w-lg animate-[sheet-in_220ms_ease-out] flex-col rounded-t-[28px] bg-white"
        >
            <div class="mx-auto mt-2.5 h-1 w-10 rounded-full bg-slate-200" />
            <header class="flex items-center justify-between px-5 pb-3 pt-2">
                <h2 class="text-lg font-bold tracking-tight">{{ title }}</h2>
                <button
                    type="button"
                    class="squircle rounded-full"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <X class="h-4 w-4" />
                </button>
            </header>
            <div class="overflow-y-auto overscroll-contain px-5">
                <slot />
                <div class="pb-safe"><div class="h-5" /></div>
            </div>
        </section>
    </div>
</template>

<style>
@keyframes sheet-in {
    from {
        transform: translateY(24px);
        opacity: 0.6;
    }
}
</style>
