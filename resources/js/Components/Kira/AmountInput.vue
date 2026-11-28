<script setup lang="ts">
defineProps<{ label?: string; error?: string }>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <label class="block py-2 text-center">
        <span class="section-label">{{ label ?? 'AMOUNT' }}</span>
        <span class="mt-1 flex items-baseline justify-center gap-2">
            <span class="text-2xl font-bold text-slate-600">RM</span>
            <input
                v-model="model"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                autocomplete="off"
                :size="Math.max(4, model.length)"
                class="min-w-0 max-w-[75%] border-0 bg-transparent p-0 text-5xl font-extrabold tabular-nums tracking-tight placeholder:text-slate-600/60 focus:ring-0"
            />
        </span>
        <span v-if="error" class="field-error block">{{ error }}</span>
    </label>
</template>
