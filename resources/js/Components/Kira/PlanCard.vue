<script setup lang="ts">
import { Plus } from 'lucide-vue-next';

defineProps<{ title: string; summary?: string; empty?: string }>();

const emit = defineEmits<{ add: [] }>();
</script>

<template>
    <section class="card px-4 py-3">
        <header class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="section-label">{{ title }}</h2>
                <p v-if="summary" class="truncate text-xs tabular-nums text-slate-600">{{ summary }}</p>
            </div>
            <button type="button" class="squircle h-9 w-9 rounded-full bg-ink text-white" :aria-label="`Add to ${title}`" @click="emit('add')">
                <Plus class="h-4 w-4" />
            </button>
        </header>
        <p v-if="empty" class="py-5 text-center text-sm text-slate-600">{{ empty }}</p>
        <div v-else class="mt-1 divide-y divide-slate-100"><slot /></div>
    </section>
</template>
