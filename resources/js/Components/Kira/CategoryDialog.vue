<script setup lang="ts">
import { useBackLayer, useScrollLock } from '@/composables/useAndroidBackStack';
import type { Category } from '@/types/kira';
import { Check, LayoutGrid } from 'lucide-vue-next';
import CategoryIcon from './CategoryIcon.vue';

defineProps<{
    categories: Category[];
    selected: number | null;
    /** Label of an extra "no particular category" row, when allowed. */
    anyLabel?: string;
}>();

const emit = defineEmits<{ close: []; select: [categoryId: number | null] }>();

useScrollLock();
useBackLayer(
    () => true,
    () => emit('close'),
);
</script>

<template>
    <div
        class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-6"
        @click.self="emit('close')"
    >
        <section
            role="dialog"
            aria-modal="true"
            aria-label="Select category"
            class="flex max-h-[75vh] w-full max-w-sm flex-col rounded-[24px] bg-white p-3"
        >
            <h2 class="px-3 py-2 text-[11px] font-bold tracking-widest text-slate-600">
                SELECT CATEGORY
            </h2>
            <ul class="overflow-y-auto">
                <li v-if="anyLabel">
                    <button type="button" class="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left" @click="emit('select', null)">
                        <span class="squircle h-9 w-9"><LayoutGrid class="h-4 w-4" /></span>
                        <span class="flex-1 text-sm font-semibold">{{ anyLabel }}</span>
                        <Check v-if="selected === null" class="h-5 w-5" />
                    </button>
                </li>
                <li v-for="category in categories" :key="category.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left"
                        :class="selected === category.id ? 'bg-canvas' : ''"
                        :aria-pressed="selected === category.id"
                        @click="emit('select', category.id)"
                    >
                        <span class="squircle h-9 w-9">
                            <CategoryIcon :icon="category.icon" class="h-4 w-4" />
                        </span>
                        <span class="flex-1 text-sm font-semibold">{{ category.name }}</span>
                        <Check v-if="selected === category.id" class="h-5 w-5" />
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
