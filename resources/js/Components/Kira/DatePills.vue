<script setup lang="ts">
import { computed } from 'vue';
import { addDays, shortDate, toISO } from './format';

defineProps<{ error?: string }>();

const model = defineModel<string>({ required: true });

const today = toISO(new Date());
const yesterday = toISO(addDays(new Date(), -1));

const isCustom = computed(
    () => model.value !== today && model.value !== yesterday,
);
</script>

<template>
    <fieldset class="min-w-0">
        <legend class="section-label mb-2">DATE</legend>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="option in [
                    { value: today, label: 'Today' },
                    { value: yesterday, label: 'Yesterday' },
                ]"
                :key="option.label"
                type="button"
                class="pill"
                :class="model === option.value ? 'bg-ink text-white' : ''"
                :aria-pressed="model === option.value"
                @click="model = option.value"
            >
                {{ option.label }}
            </button>
            <!-- The invisible native input sits on top so tapping the pill opens the date picker. -->
            <label class="pill relative" :class="isCustom ? 'bg-ink text-white' : ''">
                {{ isCustom && model ? shortDate(model) : 'Pick date' }}
                <input
                    v-model="model"
                    type="date"
                    aria-label="Pick date"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                    @click="($event.target as HTMLInputElement).showPicker?.()"
                />
            </label>
        </div>
        <p v-if="error" class="field-error">{{ error }}</p>
    </fieldset>
</template>
