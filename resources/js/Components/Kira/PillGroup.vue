<script setup lang="ts" generic="T extends string | number | null">
defineProps<{
    options: Array<{ value: T; label: string }>;
    label?: string;
    /** Equal-width segments in a track instead of free-standing pills. */
    segmented?: boolean;
    wrap?: boolean;
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <fieldset class="min-w-0">
        <legend v-if="label" class="section-label mb-2">{{ label }}</legend>
        <div
            :class="
                segmented
                    ? 'flex gap-1 rounded-full bg-slate-200/60 p-1'
                    : wrap
                      ? 'flex flex-wrap gap-2'
                      : 'no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1'
            "
        >
            <button
                v-for="option in options"
                :key="String(option.value)"
                type="button"
                :class="[
                    segmented
                        ? 'min-h-[36px] flex-auto whitespace-nowrap rounded-full px-2 text-xs font-bold'
                        : 'pill',
                    model === option.value
                        ? 'bg-ink text-white'
                        : 'text-slate-700',
                ]"
                :aria-pressed="model === option.value"
                @click="model = option.value"
            >
                {{ option.label }}
            </button>
        </div>
    </fieldset>
</template>
