<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    value: number;
    max: number;
    label: string;
    /** Turns amber and then red as the bar fills, for spending limits. */
    warn?: boolean;
}>();

const percent = computed(() => {
    if (props.max <= 0) {
        return props.value > 0 ? 100 : 0;
    }

    return Math.max(0, Math.min(100, Math.round((props.value / props.max) * 100)));
});

const color = computed(() => {
    if (!props.warn || percent.value < 80) {
        return 'bg-ink';
    }

    return percent.value >= 100 ? 'bg-danger' : 'bg-amber-500';
});
</script>

<template>
    <div
        class="h-2 overflow-hidden rounded-full bg-tile"
        role="progressbar"
        :aria-label="label"
        :aria-valuenow="percent"
        aria-valuemin="0"
        aria-valuemax="100"
    >
        <div class="h-full rounded-full transition-all" :class="color" :style="{ width: `${percent}%` }" />
    </div>
</template>
