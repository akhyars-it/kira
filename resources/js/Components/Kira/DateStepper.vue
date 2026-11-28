<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';
import { addDays, dateLabel, parseISO, toISO } from './format';

defineProps<{ error?: string }>();

const model = defineModel<string>({ required: true });

const today = toISO(new Date());
const yesterday = toISO(addDays(new Date(), -1));

const label = computed(() => (model.value ? dateLabel(model.value) : 'Pick a date'));

const step = (days: number) => {
    model.value = toISO(addDays(parseISO(model.value || today), days));
};
</script>

<template>
    <section class="card space-y-3 p-4">
        <h3 class="section-label">Details</h3>
        <div class="flex items-center justify-between gap-3">
            <span class="text-sm font-semibold">Date</span>
            <div class="flex items-center gap-2">
                <button type="button" class="icon-btn rounded-full" aria-label="Previous day" @click="step(-1)">
                    <ChevronLeft class="h-4 w-4" />
                </button>
                <!-- The invisible native input sits on top so tapping the date opens the calendar. -->
                <label class="relative min-w-[9.5rem] text-center text-sm font-bold tabular-nums">
                    {{ label }}
                    <input
                        v-model="model"
                        type="date"
                        aria-label="Pick date"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        @click="($event.target as HTMLInputElement).showPicker?.()"
                    />
                </label>
                <button type="button" class="icon-btn rounded-full" aria-label="Next day" @click="step(1)">
                    <ChevronRight class="h-4 w-4" />
                </button>
            </div>
        </div>
        <div class="flex gap-2">
            <button
                v-for="option in [
                    { value: today, label: 'Today' },
                    { value: yesterday, label: 'Yesterday' },
                ]"
                :key="option.label"
                type="button"
                class="rounded-full px-3 py-1.5 text-xs font-semibold"
                :class="model === option.value ? 'bg-ink text-white' : 'bg-[#F4F4F5]'"
                :aria-pressed="model === option.value"
                @click="model = option.value"
            >
                {{ option.label }}
            </button>
        </div>
        <p v-if="error" class="field-error">{{ error }}</p>
    </section>
</template>
